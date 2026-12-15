<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Submit;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Connection\Entity\DoubleOptInMode;
use Mvx\ActiveCampaign\Form\Confirm\ConfirmUrlBuilder;
use Mvx\ActiveCampaign\Form\Definition\FormConfig;
use Mvx\ActiveCampaign\Form\Event\FormDoubleOptInEvent;
use Mvx\ActiveCampaign\Form\Queue\SubmitFormMessage;
use Mvx\ActiveCampaign\Form\Submission\ConfirmToken;
use Mvx\ActiveCampaign\Form\Submission\NewSubmission;
use Mvx\ActiveCampaign\Form\Submission\SubmissionSource;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStatus;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStore;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Stores a validated submit. With double opt-in (connection mode "shopware" and a list or a
 * required consent) the row waits for the confirmation and the flow event sends the mail; nothing
 * reaches ActiveCampaign before. Otherwise the row is queued at once. No ActiveCampaign call in the
 * request.
 */
final readonly class FormSubmitter
{
    public const DEFAULT_CONSENT_SNIPPET = 'mvx-active-campaign.form.consentDefault';

    public function __construct(
        private SubmissionStore $store,
        private SyncDispatcher $dispatcher,
        private EventDispatcherInterface $events,
        private ConfirmUrlBuilder $urls,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
        #[Autowire(param: 'kernel.secret')]
        private string $secret,
    ) {
    }

    /**
     * @param array<string, string|list<string>> $values validated values by target (email included)
     */
    public function submit(FormConfig $config, ConnectionEntity $connection, array $values, bool $consent, SalesChannelContext $context, ?string $ip, ?string $storefrontUrl): SubmissionStatus
    {
        $email = \is_string($values['email'] ?? null) ? $values['email'] : '';
        $needsConfirmation = $connection->getDoubleOptInMode() !== DoubleOptInMode::None
            && ($config->listId !== null || $config->consentRequired);
        if ($needsConfirmation) {
            $this->urls->assertStorefrontUrl($storefrontUrl, $context);
        }

        $token = $needsConfirmation ? ConfirmToken::generate() : null;
        $status = $needsConfirmation ? SubmissionStatus::PendingConfirmation : SubmissionStatus::Queued;
        $consentText = null;
        if ($config->consentRequired) {
            $consentText = $config->consentText !== '' ? $config->consentText : $this->translator->trans(self::DEFAULT_CONSENT_SNIPPET);
        }

        $id = $this->store->insert(new NewSubmission(
            $connection->getId(),
            $context->getSalesChannelId(),
            $config->slotId,
            $context->getLanguageId(),
            SubmissionSource::Cms,
            $email,
            [
                'fields' => $values,
                'listId' => $config->listId,
                'tags' => $config->tags,
                'automationId' => $config->automationId,
                'couponCampaignId' => $config->couponCampaignId,
                'done' => [],
            ],
            $consent,
            $consentText,
            $status,
            $token === null ? null : ConfirmToken::hash($token),
            $this->ipHash($ip),
        ), $this->clock->now());

        if ($token === null) {
            $this->dispatcher->dispatch(new SubmitFormMessage($connection->getId(), $id));

            return $status;
        }

        $name = trim(implode(' ', array_filter([$values['firstName'] ?? null, $values['lastName'] ?? null], \is_string(...))));
        $this->events->dispatch(new FormDoubleOptInEvent(
            $context->getContext(),
            $context->getSalesChannelId(),
            $email,
            $this->urls->build($id, $token, $context, $storefrontUrl),
            $config->title,
            $name,
        ), FormDoubleOptInEvent::EVENT_NAME);

        return $status;
    }

    public function ipHash(?string $ip): ?string
    {
        return $ip === null || $ip === '' ? null : hash_hmac('sha256', $ip, $this->secret);
    }
}
