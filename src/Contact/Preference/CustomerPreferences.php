<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Preference;

/**
 * Preferences of a logged-in customer as shown on the account page and returned by the Store API.
 * List status: subscribed, unsubscribed or pending_confirmation (subscribed, waiting for the
 * newsletter double opt-in); syncing = the planned status has not reached ActiveCampaign yet.
 */
final readonly class CustomerPreferences
{
    public const STATUS_SUBSCRIBED = 'subscribed';
    public const STATUS_UNSUBSCRIBED = 'unsubscribed';
    public const STATUS_PENDING = 'pending_confirmation';

    /**
     * @param list<array{listId: string, label: string, description: ?string, status: string, syncing: bool}> $lists
     */
    public function __construct(
        public array $lists,
        public ?string $newsletterStatus,
        public bool $doubleOptIn,
    ) {
    }

    public static function empty(): self
    {
        return new self([], null, false);
    }

    /**
     * @return array{lists: list<array{listId: string, label: string, description: ?string, status: string, syncing: bool}>, newsletter: array{status: ?string}, doubleOptIn: bool}
     */
    public function toArray(): array
    {
        return ['lists' => $this->lists, 'newsletter' => ['status' => $this->newsletterStatus], 'doubleOptIn' => $this->doubleOptIn];
    }
}
