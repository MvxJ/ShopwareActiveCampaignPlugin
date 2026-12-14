<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Fixtures\Webhook;

/**
 * Form-encoded webhook bodies (one file per event type) as ActiveCampaign documents them. They are
 * not captured from a live account (@todo sandbox): the key of contact[fields], the tag key of tag
 * events, bounce[type] and the date format are assumptions.
 */
final class WebhookFixtures
{
    public static function body(string $type, string $contactId = '501', string $email = 'anna@example.com', string $fieldId = '7'): string
    {
        $body = (string) file_get_contents(__DIR__ . '/' . $type . '.txt');

        return strtr($body, ['__CONTACT__' => $contactId, '__EMAIL__' => rawurlencode($email), '__FIELD__' => $fieldId]);
    }

    /**
     * @return array<mixed> the body as Symfony parses it
     */
    public static function data(string $type, string $contactId = '501', string $email = 'anna@example.com', string $fieldId = '7'): array
    {
        parse_str(self::body($type, $contactId, $email, $fieldId), $data);

        return $data;
    }

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return ['subscribe', 'unsubscribe', 'update', 'bounce', 'contact_tag_added', 'contact_tag_removed', 'deal_update'];
    }

    private function __construct()
    {
    }
}
