<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Field;

use Mvx\ActiveCampaign\Contact\Source\ContactRecord;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Runs every ContactFieldContributorInterface over a batch of records.
 */
final readonly class ContactFieldValues
{
    /**
     * @param iterable<ContactFieldContributorInterface> $contributors
     */
    public function __construct(
        #[AutowireIterator(ContactFieldContributorInterface::TAG)]
        private iterable $contributors = [],
    ) {
    }

    /**
     * @param array<string, ContactRecord> $records
     *
     * @return array<string, array<int, string>> sorted by field id, keyed by entity id
     */
    public function collect(array $records, string $connectionId, Context $context): array
    {
        if ($records === []) {
            return [];
        }

        $values = [];
        foreach ($this->contributors as $contributor) {
            foreach ($contributor->contribute($records, $connectionId, $context) as $entityId => $fields) {
                if (!isset($records[$entityId])) {
                    continue;
                }
                foreach ($fields as $fieldId => $value) {
                    $values[$entityId][(int) $fieldId] = $value;
                }
            }
        }
        foreach ($values as &$fields) {
            ksort($fields);
        }

        return $values;
    }
}
