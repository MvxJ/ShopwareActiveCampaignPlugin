<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Reconcile;

use Mvx\ActiveCampaign\Api\Resource\Contact\Contact;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomCustomer;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationItem;

/**
 * Matches ActiveCampaign contacts and e-commerce customers with Shopware customers and newsletter
 * recipients by normalised e-mail address. Pure: the Shopware records are looked up by ShopRecords.
 *
 *  - matched: the address exists in Shopware; the next sync updates the contact;
 *  - ac_only: only in ActiveCampaign; reported, never changed or deleted;
 *  - conflict: see conflicts() (ActiveCampaign opt-out against a Shopware subscription).
 */
final class ContactReconciler
{
    public const REASON_UNSUBSCRIBED = 'ac_unsubscribed';

    /**
     * @param iterable<Contact>                                       $contacts
     * @param array<string, list<array{id: string, guest: bool}>>      $customers  e-mail => customers
     * @param array<string, list<array{id: string, subscribed: bool}>> $recipients e-mail => newsletter recipients
     *
     * @return list<MigrationItem>
     */
    public static function contacts(iterable $contacts, array $customers, array $recipients): array
    {
        $items = [];
        foreach ($contacts as $contact) {
            $email = ShopRecords::normalise($contact->email);
            if ($email === '') {
                continue;
            }
            $ownCustomers = $customers[$email] ?? [];
            $ownRecipients = $recipients[$email] ?? [];
            $registered = array_values(array_filter($ownCustomers, static fn (array $customer): bool => !$customer['guest']));
            $entityId = $registered[0]['id'] ?? $ownCustomers[0]['id'] ?? $ownRecipients[0]['id'] ?? null;
            $items[] = new MigrationItem(
                MigrationItem::KIND_CONTACT,
                $entityId === null ? MigrationItem::AC_ONLY : MigrationItem::MATCHED,
                (string) $contact->id,
                $email,
                $entityId,
                null,
                (string) $contact->id,
                ['customers' => \count($ownCustomers), 'recipients' => \count($ownRecipients)],
            );
        }

        return $items;
    }

    /**
     * Addresses that are unsubscribed in ActiveCampaign (on a mapped list) but subscribed in
     * Shopware: the plugin keeps the opt-out (RemoteOptOutGuard), the merchant should check them.
     *
     * @param iterable<Contact>                                       $unsubscribed
     * @param array<string, list<array{id: string, subscribed: bool}>> $recipients e-mail => newsletter recipients
     *
     * @return list<string> normalised addresses
     */
    public static function conflicts(iterable $unsubscribed, array $recipients): array
    {
        $emails = [];
        foreach ($unsubscribed as $contact) {
            $email = ShopRecords::normalise($contact->email);
            foreach ($recipients[$email] ?? [] as $recipient) {
                if ($recipient['subscribed']) {
                    $emails[$email] = true;
                }
            }
        }

        return array_keys($emails);
    }

    /**
     * E-commerce customers of the previous integration: matched with the Shopware customers (also
     * guest records) of the address; several records of one address share the e-commerce customer.
     *
     * @param iterable<EcomCustomer>                              $ecomCustomers
     * @param array<string, list<array{id: string, guest: bool}>> $customers e-mail => customers
     *
     * @return list<MigrationItem>
     */
    public static function ecomCustomers(iterable $ecomCustomers, array $customers): array
    {
        $items = [];
        foreach ($ecomCustomers as $ecomCustomer) {
            $email = ShopRecords::normalise($ecomCustomer->email);
            $ids = array_values(array_map(static fn (array $customer): string => $customer['id'], $customers[$email] ?? []));
            $items[] = new MigrationItem(
                MigrationItem::KIND_CUSTOMER,
                $ids === [] ? MigrationItem::AC_ONLY : MigrationItem::MATCHED,
                (string) $ecomCustomer->id,
                $email === '' ? null : $email,
                $ids[0] ?? null,
                null,
                (string) $ecomCustomer->id,
                ['customerIds' => $ids, 'legacyExternalId' => $ecomCustomer->externalId],
            );
        }

        return $items;
    }
}
