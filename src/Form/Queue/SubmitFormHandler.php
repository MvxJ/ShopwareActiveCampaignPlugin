<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Queue;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Api\Resource\Contact\ContactPayload;
use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentFieldProvider;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentSettingsProvider;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentStatus;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentUpdater;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ConsentChannel;
use Mvx\ActiveCampaign\Contact\Preference\PreferenceSource;
use Mvx\ActiveCampaign\Contact\Tag\Remote\TagResolver;
use Mvx\ActiveCampaign\Coupon\Assignment\CouponSource;
use Mvx\ActiveCampaign\Coupon\Campaign\CouponCampaignStore;
use Mvx\ActiveCampaign\Coupon\CouponModule;
use Mvx\ActiveCampaign\Coupon\Issue\CouponIssuer;
use Mvx\ActiveCampaign\Coupon\Issue\CouponSubject;
use Mvx\ActiveCampaign\Form\Submission\SubmissionRecord;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStatus;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStore;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Shopware\Core\Framework\Context;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Sends a queued form submission in repeatable steps: contact sync (non-empty values only, so
 * existing ActiveCampaign data is never blanked), list subscription, tags (created on demand, not
 * owned by the record sync), the coupon code of the form's coupon campaign (written into the
 * contact's field) and the automation. Finished steps are stored in the payload, so a
 * retry continues where the last attempt failed.
 *
 * The phone is sent in E.164 (stored at submit; an unconvertible number is left out). Ticked
 * SMS/WhatsApp boxes are first recorded as consents of the address (source form), then sent with the
 * contact (SW_*_CONSENT fields) and tagged.
 */
#[AsMessageHandler]
final readonly class SubmitFormHandler
{
    public function __construct(
        private SubmissionStore $store,
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private TagResolver $tags,
        private OperationRetrier $retrier,
        private ClockInterface $clock,
        private CouponIssuer $coupons,
        private CouponCampaignStore $campaigns,
        private CouponModule $couponModule,
        private ?ChannelConsentUpdater $channelConsents = null,
        private ?ChannelConsentSettingsProvider $channelSettings = null,
        private ?ChannelConsentFieldProvider $channelFields = null,
    ) {
    }

    public function __invoke(SubmitFormMessage $message): void
    {
        $record = $this->store->find($message->submissionId);
        if ($record === null || $record->status !== SubmissionStatus::Queued || $record->email === null) {
            return;
        }

        $connection = $this->resolver->get($record->connectionId, Context::createCLIContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection)) {
            $this->store->finish($record->id, SubmissionStatus::Failed, 'connection_unavailable', $this->clock->now());

            return;
        }

        $client = $this->clients->forConnection($record->connectionId);
        $this->retrier->run(
            $message,
            fn () => $this->send($client, $record),
            fn (\Throwable $error) => $this->store->finish($record->id, SubmissionStatus::Failed, $error->getMessage(), $this->clock->now()),
            fn (int $delay, \Throwable $error) => $this->store->scheduleRetry($record->id, $this->clock->now()->modify('+' . $delay . ' seconds'), $error->getMessage(), $this->clock->now()),
        );
    }

    private function send(ActiveCampaignClient $client, SubmissionRecord $record): void
    {
        $payload = $record->payload;
        $done = $record->done();
        $contactId = $record->contactId();
        $step = function (string $name, callable $action) use (&$payload, &$done, $record): void {
            if (\in_array($name, $done, true)) {
                return;
            }
            $action();
            $done[] = $name;
            $payload['done'] = $done;
            $this->store->savePayload($record->id, $payload, $this->clock->now());
        };

        $channels = $this->channels($record);
        $consentPhone = \is_string($payload['phone'] ?? null) ? $payload['phone'] : '';
        if ($channels !== []) {
            $step('channel_consent', fn () => $this->channelConsents?->grant(
                $record->salesChannelId,
                (string) $record->email,
                null,
                array_map(static fn (string $value): ConsentChannel => ConsentChannel::from($value), array_keys($channels)),
                $consentPhone,
                PreferenceSource::Form->value,
                $channels,
                null,
                Context::createCLIContext(),
            ));
        }

        $step('contact', function () use ($client, $record, &$payload, &$contactId, $channels): void {
            $phone = \array_key_exists('phone', $record->payload) ? (\is_string($record->payload['phone']) ? $record->payload['phone'] : '') : null;
            $contactId = $client->contacts()->sync(self::contactPayload((string) $record->email, $record->fields(), $phone, $this->channelFieldValues($record->connectionId, $channels)))->id;
            $payload['contactId'] = $contactId;
        });
        if ($contactId === null) {
            throw new \RuntimeException('The contact id of the submission is missing.');
        }

        $listId = $record->listId();
        if ($listId !== null) {
            $step('list', static fn () => $client->contacts()->subscribeToList($contactId, $listId, ListStatus::Active));
        }

        $tags = $record->tags();
        if ($channels !== [] && ($this->channelSettings?->active($record->connectionId)->tags ?? false)) {
            foreach (array_keys($channels) as $channel) {
                $tags[] = ConsentChannel::from($channel)->tag();
            }
        }
        foreach ($tags as $tag) {
            $step('tag:' . mb_strtolower($tag), function () use ($client, $record, $contactId, $tag): void {
                $tagId = $this->tags->idFor($client->tags(), $record->connectionId, $tag);
                try {
                    $client->contacts()->addTag($contactId, $tagId);
                } catch (ValidationException) {
                    // the contact already has the tag
                }
            });
        }

        // the code is in the contact's field before the automation starts, so its first e-mail can use it
        $couponCampaignId = $record->couponCampaignId();
        if ($couponCampaignId !== null) {
            $step('coupon', fn () => $this->coupon($client, $record, $couponCampaignId, $contactId));
        }

        $automationId = $record->automationId();
        if ($automationId !== null) {
            $step('automation', static fn () => $client->contactAutomations()->add($contactId, $automationId));
        }

        $this->store->finish($record->id, SubmissionStatus::Sent, null, $this->clock->now());
    }

    private function coupon(ActiveCampaignClient $client, SubmissionRecord $record, string $campaignId, int $contactId): void
    {
        $campaign = $this->campaigns->find($campaignId);
        if ($campaign === null || $campaign->connectionId !== $record->connectionId
            || !$this->couponModule->isOn($this->resolver->get($record->connectionId, Context::createCLIContext()))) {
            // the campaign was deleted or the module switched off after the form was set up
            return;
        }
        $this->coupons->issue($client, $campaign, new CouponSubject((string) $record->email, $contactId), CouponSource::Form);
    }

    /**
     * Ticked SMS/WhatsApp boxes of a submission with their texts, only while the feature is active.
     *
     * @return array<string, string> consent text by channel value
     */
    private function channels(SubmissionRecord $record): array
    {
        $texts = $record->payload['channelConsents'] ?? null;
        if (!\is_array($texts) || $texts === [] || !\is_string($record->payload['phone'] ?? null) || $this->channelSettings?->active($record->connectionId) === null) {
            return [];
        }
        $channels = [];
        foreach ($texts as $channel => $text) {
            if (ConsentChannel::tryFrom((string) $channel) !== null && \is_string($text)) {
                $channels[(string) $channel] = $text;
            }
        }

        return $channels;
    }

    /**
     * @param array<string, string> $channels
     *
     * @return array<int, string>
     */
    private function channelFieldValues(string $connectionId, array $channels): array
    {
        if ($channels === [] || $this->channelFields === null) {
            return [];
        }
        $ids = $this->channelFields->known($connectionId);
        $today = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d');
        $values = [];
        foreach (array_keys($channels) as $value) {
            $channel = ConsentChannel::from($value);
            if (isset($ids[$channel->flagField()])) {
                $values[$ids[$channel->flagField()]] = ChannelConsentStatus::Granted->value;
            }
            if (isset($ids[$channel->dateField()])) {
                $values[$ids[$channel->dateField()]] = $today;
            }
        }

        return $values;
    }

    /**
     * @param array<string, string|list<string>> $fields
     * @param ?string                            $phone       the phone in E.164 ("" = not convertible, left out), null = the raw field (older submissions)
     * @param array<int, string>                 $extraFields further field values (SMS/WhatsApp consent)
     */
    public static function contactPayload(string $email, array $fields, ?string $phone = null, array $extraFields = []): ContactPayload
    {
        $standard = static fn (string $name): ?string => \is_string($fields[$name] ?? null) && trim($fields[$name]) !== '' ? trim($fields[$name]) : null;
        $fieldValues = [];
        foreach ($fields as $target => $value) {
            if (preg_match('/^field:(\d+)$/', $target, $match) !== 1) {
                continue;
            }
            // multi-value fields use ActiveCampaign's ||a||b|| notation
            $value = \is_array($value) ? ($value === [] ? '' : '||' . implode('||', $value) . '||') : trim($value);
            if ($value !== '') {
                $fieldValues[(int) $match[1]] = $value;
            }
        }

        $fieldValues = $extraFields + $fieldValues;
        ksort($fieldValues);

        return new ContactPayload($email, $standard('firstName'), $standard('lastName'), $phone === null ? $standard('phone') : ($phone === '' ? null : $phone), $fieldValues);
    }
}
