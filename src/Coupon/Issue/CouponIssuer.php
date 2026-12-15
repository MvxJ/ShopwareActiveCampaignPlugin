<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Issue;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Resource\Contact\ContactPayload;
use Mvx\ActiveCampaign\Coupon\Assignment\AssignmentStore;
use Mvx\ActiveCampaign\Coupon\Assignment\CouponAssignment;
use Mvx\ActiveCampaign\Coupon\Assignment\CouponSource;
use Mvx\ActiveCampaign\Coupon\Campaign\CampaignStatus;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaign;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Coupon\Pool\PoolRefiller;
use Mvx\ActiveCampaign\Coupon\Pool\PromotionInspector;
use Mvx\ActiveCampaign\Coupon\Pool\RefillPoolMessage;
use Mvx\ActiveCampaign\Privacy\Erasure\EmailHasher;
use Mvx\ActiveCampaign\Sync\Engine\PermanentSyncException;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Gives a person a code of a campaign and writes it into the campaign's ActiveCampaign field.
 *
 * Idempotent: a person with an active code keeps it (the field is written again); a new code is
 * only given when the old one cannot be used any more (ReissueRule). Without a free code the pool
 * is refilled inline with a small batch; when that fails a PoolExhaustedException asks for a
 * retry and the field is not written. A failed field write keeps the reservation, so a retry
 * writes the same code. Must run in the queue (it calls ActiveCampaign).
 */
final readonly class CouponIssuer
{
    public function __construct(
        private CouponCampaignStore $campaigns,
        private AssignmentStore $assignments,
        private PromotionInspector $promotions,
        private PoolRefiller $refiller,
        private EmailHasher $hasher,
        private SyncDispatcher $dispatcher,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param (\Closure(): int)|null $contactId the ActiveCampaign contact id when the subject has none
     *                                          (default: contact/sync with the e-mail address)
     *
     * @throws PoolExhaustedException retry later
     * @throws PermanentSyncException the campaign cannot give codes (inactive, broken, no field)
     */
    public function issue(ActiveCampaignClient $client, CouponCampaign $campaign, CouponSubject $subject, CouponSource $source, ?\Closure $contactId = null, bool $dryRun = false): IssueResult
    {
        $now = $this->clock->now();
        $this->assertUsable($campaign, $now);
        $fieldId = (int) $campaign->fieldId;

        $emailHash = $this->hasher->hash($subject->email);
        $assignment = $this->assignments->findActive($campaign->id, $emailHash);
        if ($assignment !== null && ($reason = ReissueRule::reason($assignment, $campaign->promotionId, $now)) !== null) {
            if ($dryRun) {
                return new IssueResult('', '', false, $subject->remoteContactId, true);
            }
            $this->assignments->void($assignment->id, $now);
            $this->logger->info('Coupon code replaced: {reason}', ['campaign' => $campaign->key, 'connectionId' => $campaign->connectionId, 'reason' => $reason]);
            $assignment = null;
        }
        if ($dryRun) {
            return new IssueResult($assignment->code ?? '', $assignment->id ?? '', $assignment !== null, $subject->remoteContactId, true);
        }

        $reused = $assignment !== null;
        $assignment ??= $this->reserve($campaign, $emailHash, $subject, $source, $now, $reused);

        $remoteContactId = $subject->remoteContactId
            ?? ($contactId !== null ? $contactId() : $client->contacts()->sync(new ContactPayload($subject->email))->id);
        $client->fieldValues()->set($remoteContactId, $fieldId, $assignment->code);
        $this->assignments->markSent($assignment->id, (string) $remoteContactId, $this->clock->now());

        return new IssueResult($assignment->code, $assignment->id, $reused, $remoteContactId);
    }

    /**
     * @throws PermanentSyncException
     */
    public function assertUsable(CouponCampaign $campaign, \DateTimeImmutable $now): void
    {
        if (!$campaign->active) {
            throw new PermanentSyncException('coupon_campaign_inactive', \sprintf('Coupon campaign "%s" is switched off.', $campaign->key));
        }
        if ($campaign->fieldId === null) {
            throw new PermanentSyncException('coupon_field_missing', \sprintf('Coupon campaign "%s" has no ActiveCampaign field.', $campaign->key));
        }
        $problem = $this->promotions->inspect($campaign->promotionId)->problem($now);
        if ($problem !== null) {
            if ($this->campaigns->setStatus($campaign->id, CampaignStatus::Broken, $problem, $now)) {
                $this->logger->error('Coupon campaign {campaign} is broken: {reason}', ['campaign' => $campaign->key, 'connectionId' => $campaign->connectionId, 'reason' => $problem]);
            }

            throw new PermanentSyncException('coupon_campaign_broken', \sprintf('Coupon campaign "%s" cannot give codes: %s.', $campaign->key, $problem));
        }
    }

    private function reserve(CouponCampaign $campaign, string $emailHash, CouponSubject $subject, CouponSource $source, \DateTimeImmutable $now, bool &$reused): CouponAssignment
    {
        $expiresAt = $campaign->codeTtlDays === null ? null : $now->add(new \DateInterval('P' . $campaign->codeTtlDays . 'D'));
        $remoteId = $subject->remoteContactId === null ? null : (string) $subject->remoteContactId;
        $reserve = fn () => $this->assignments->reserve($campaign, $emailHash, $remoteId, $subject->customerId, $source, $expiresAt, $now);

        $outcome = $reserve();
        if ($outcome->assignment === null) {
            $this->refiller->refill($campaign, $now, min($campaign->refillBatch, PoolRefiller::INLINE_BATCH));
            $outcome = $reserve();
        }
        if ($outcome->assignment === null) {
            if ($this->campaigns->setStatus($campaign->id, CampaignStatus::Exhausted, null, $now)) {
                $this->logger->error('Coupon campaign {campaign} is exhausted', ['campaign' => $campaign->key, 'connectionId' => $campaign->connectionId]);
            }

            throw PoolExhaustedException::of($campaign->key);
        }
        $reused = $outcome->existing;

        if (!$outcome->existing && $campaign->promotionId !== null && $this->assignments->freeCodes($campaign->promotionId) < $campaign->lowWatermark) {
            $this->dispatcher->dispatch(new RefillPoolMessage($campaign->connectionId, $campaign->id));
        }

        return $outcome->assignment;
    }
}
