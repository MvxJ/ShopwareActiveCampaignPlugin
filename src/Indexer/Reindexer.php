<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Indexer;

use Shopware\Core\Framework\DataAbstractionLayer\Indexing\MessageQueue\IterateEntityIndexerMessage;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Starts a full reindex of record types on the queue (Shopware's IterateEntityIndexerMessage, the
 * same as `bin/console dal:refresh:index --only=<indexer> --use-queue`). Unchanged records are not
 * sent again; changed ones go to the bulk lane.
 */
final readonly class Reindexer
{
    /** @var array<string, string> type => indexer name */
    public const TYPES = [
        'contact' => ActiveCampaignContactIndexer::NAME,
        'order' => ActiveCampaignOrderIndexer::NAME,
        'product' => ActiveCampaignProductIndexer::NAME,
        'custom-object' => ActiveCampaignCustomObjectIndexer::NAME,
    ];

    public function __construct(
        private MessageBusInterface $bus,
    ) {
    }

    /**
     * @param list<string> $types keys of TYPES; empty means all
     * @param list<string> $skip  indexer options to skip, e.g. ActiveCampaignContactIndexer::OPTION_ECOM_CUSTOMER
     *
     * @return list<string> names of the indexers started
     */
    public function reindex(array $types = [], array $skip = []): array
    {
        $unknown = array_diff($types, array_keys(self::TYPES));
        if ($unknown !== []) {
            throw new \InvalidArgumentException(\sprintf('Unknown record types: %s.', implode(', ', $unknown)));
        }

        $names = array_values(array_intersect_key(self::TYPES, array_flip($types === [] ? array_keys(self::TYPES) : $types)));
        foreach ($names as $name) {
            $this->bus->dispatch(new IterateEntityIndexerMessage($name, null, $skip));
        }

        return $names;
    }
}
