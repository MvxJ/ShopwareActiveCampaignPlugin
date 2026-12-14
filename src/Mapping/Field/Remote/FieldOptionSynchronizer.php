<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Remote;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Symfony\Component\Clock\ClockInterface;

/**
 * Adds the options of a Shopware select field that an ActiveCampaign field does not have yet
 * (matched by value). Options are never deleted or renamed in ActiveCampaign: values already
 * stored on contacts must stay valid.
 */
final readonly class FieldOptionSynchronizer
{
    public function __construct(
        private ConnectionClientProvider $clientProvider,
        private RemoteFieldStore $store,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, string> $wanted   value => label
     * @param array<string, string> $existing value => label
     *
     * @return array<string, string> the options to add
     */
    public static function missing(array $wanted, array $existing): array
    {
        $known = array_flip(array_map('strval', array_keys($existing)));

        return array_filter(
            $wanted,
            static fn (int|string $value): bool => (string) $value !== '' && !isset($known[(string) $value]),
            \ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * @param array<string, string> $options value => label
     *
     * @return array<string, string> the options added
     */
    public function sync(string $connectionId, RemoteField $field, array $options): array
    {
        if (!FieldRequest::hasOptions($field->type ?? FieldType::Text)) {
            throw new \InvalidArgumentException('The ActiveCampaign field has no options.');
        }

        $missing = self::missing($options, $field->options);
        if ($missing === []) {
            return [];
        }

        $this->clientProvider->forConnection($connectionId)->fields()->addOptions($field->id, $missing);
        $this->store->save(
            $connectionId,
            new RemoteField($field->id, $field->title, $field->type, $field->perstag, $field->options + $missing, $field->listIds),
            $this->clock->now(),
        );

        return $missing;
    }
}
