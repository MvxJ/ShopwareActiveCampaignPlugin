<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Tag;

/**
 * Tags a contact payload asks for: $add must be on the contact, $keep keeps its current state
 * (rule result unknown: neither added nor removed). Every other tag the plugin applied is removed.
 * Names keep their case; both lists are unique by lower case and sorted.
 */
final readonly class TagPlan
{
    /**
     * @param list<string> $add
     * @param list<string> $keep
     */
    public function __construct(
        public array $add = [],
        public array $keep = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->add === [] && $this->keep === [];
    }

    /**
     * @return array{add: list<string>, keep: list<string>}
     */
    public function toArray(): array
    {
        return ['add' => $this->add, 'keep' => $this->keep];
    }

    public static function fromArray(mixed $data): self
    {
        $data = \is_array($data) ? $data : [];

        return new self(self::names($data['add'] ?? null), self::names($data['keep'] ?? null));
    }

    public static function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /**
     * @return list<string>
     */
    private static function names(mixed $names): array
    {
        $list = [];
        foreach (\is_array($names) ? $names : [] as $name) {
            if (\is_string($name) && trim($name) !== '') {
                $list[self::key($name)] = trim($name);
            }
        }
        ksort($list, \SORT_STRING);

        return array_values($list);
    }
}
