<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Entity;

/**
 * Data minimisation of a connection (column personal_data): which personal values are sent to
 * ActiveCampaign besides the e-mail address. A missing key means "on", so existing connections keep
 * their behaviour.
 *
 *  - names: first and last name of contacts;
 *  - phone: phone number of contacts;
 *  - identifyVisitors: site tracking links the visits of logged-in customers to their contact.
 */
final readonly class PersonalDataOptions
{
    public const KEYS = ['names', 'phone', 'identifyVisitors'];

    public function __construct(
        public bool $names = true,
        public bool $phone = true,
        public bool $identifyVisitors = true,
    ) {
    }

    /**
     * @param array<mixed>|null $data
     */
    public static function fromArray(?array $data): self
    {
        $data ??= [];
        $flag = static fn (string $key): bool => !\array_key_exists($key, $data) || filter_var($data[$key], \FILTER_VALIDATE_BOOL);

        return new self($flag('names'), $flag('phone'), $flag('identifyVisitors'));
    }

    /**
     * @return array{names: bool, phone: bool, identifyVisitors: bool}
     */
    public function toArray(): array
    {
        return ['names' => $this->names, 'phone' => $this->phone, 'identifyVisitors' => $this->identifyVisitors];
    }
}
