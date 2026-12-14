<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Type;

use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * The custom object types, keyed by their key.
 */
final readonly class CustomObjectTypeRegistry
{
    /** @var array<string, CustomObjectTypeInterface> */
    private array $types;

    /**
     * @param iterable<CustomObjectTypeInterface> $types
     */
    public function __construct(
        #[AutowireIterator(CustomObjectTypeInterface::TAG)]
        iterable $types,
    ) {
        $byKey = [];
        foreach ($types as $type) {
            $byKey[$type->key()] = $type;
        }
        ksort($byKey);
        $this->types = $byKey;
    }

    /**
     * @return array<string, CustomObjectTypeInterface>
     */
    public function all(): array
    {
        return $this->types;
    }

    public function get(string $key): ?CustomObjectTypeInterface
    {
        return $this->types[$key] ?? null;
    }

    public function forEntity(SyncEntity $entity): ?CustomObjectTypeInterface
    {
        foreach ($this->types as $type) {
            if ($type->syncEntity() === $entity) {
                return $type;
            }
        }

        return null;
    }
}
