<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Inbound;

use Mvx\ActiveCampaign\Mapping\MailingList\ListAudience;
use Mvx\ActiveCampaign\Mapping\MailingList\ListMappingResolver;
use Shopware\Core\Content\Newsletter\Aggregate\NewsletterRecipient\NewsletterRecipientCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;

/**
 * Newsletter consent from list events. A list is a consent list of a recipient when a newsletter
 * mapping matches it (else the connection's default list), or a customer mapping that requires
 * consent matches; list "0" or no list means every list. Other ("free") lists never change the
 * Shopware consent; their remote status is only recorded (see the remote opt-out guard of
 * Contact\Consent\ListStatusPlanner).
 */
final readonly class NewsletterStatusApplier
{
    public const OPT_IN = 'optIn';
    public const OPT_OUT = 'optOut';

    /**
     * @param EntityRepository<NewsletterRecipientCollection> $newsletterRecipientRepository
     */
    public function __construct(
        private ListMappingResolver $lists,
        private EntityRepository $newsletterRecipientRepository,
    ) {
    }

    /**
     * Recipients of the contact for whom the list is a consent list.
     *
     * @return list<array{id: string, salesChannelId: string, languageId: ?string, status: ?string, customerGroupId: ?string}>
     */
    public function consentRecipients(string $connectionId, InboundContact $contact, ?string $listId): array
    {
        return array_values(array_filter(
            $contact->recipients,
            fn (array $recipient): bool => $this->isConsentList($connectionId, $listId, $recipient['salesChannelId'], $recipient['languageId'], $recipient['customerGroupId']),
        ));
    }

    /**
     * Builds the status updates (only recipients whose status changes).
     *
     * @param list<array{id: string, salesChannelId: string, languageId: ?string, status: ?string, customerGroupId: ?string}> $recipients
     * @param list<string>                                                                                                $fromStatuses
     *
     * @return list<array<string, mixed>>
     */
    public static function updates(array $recipients, string $status, array $fromStatuses, \DateTimeImmutable $at): array
    {
        $updates = [];
        foreach ($recipients as $recipient) {
            if ($recipient['status'] === $status || !\in_array($recipient['status'], $fromStatuses, true)) {
                continue;
            }
            $update = ['id' => $recipient['id'], 'status' => $status];
            if ($status === self::OPT_IN) {
                $update['confirmedAt'] = $at;
            }
            $updates[] = $update;
        }

        return $updates;
    }

    /**
     * @param list<array<string, mixed>> $updates
     */
    public function write(array $updates, Context $context): void
    {
        if ($updates !== []) {
            $this->newsletterRecipientRepository->update($updates, $context);
        }
    }

    private function isConsentList(string $connectionId, ?string $listId, string $salesChannelId, ?string $languageId, ?string $customerGroupId): bool
    {
        if ($listId === null || $listId === '0') {
            return true;
        }

        $consentLists = [];
        foreach ($this->lists->rulesFor($connectionId, ListAudience::Newsletter, $salesChannelId, $languageId, $customerGroupId) as $rule) {
            $consentLists[$rule->listId] = true;
        }
        $default = $this->lists->defaultListId($connectionId);
        if ($consentLists === [] && $default !== null) {
            $consentLists[$default] = true;
        }
        if ($customerGroupId !== null) {
            foreach ($this->lists->rulesFor($connectionId, ListAudience::Customer, $salesChannelId, $languageId, $customerGroupId) as $rule) {
                if ($rule->requiresConsent) {
                    $consentLists[$rule->listId] = true;
                }
            }
        }

        return isset($consentLists[$listId]);
    }
}
