<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\MailingList;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Mapping\MailingList\Entity\ListMappingDefinition;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * ActiveCampaign lists a contact belongs on, from the list mappings of its connection (see
 * ListMappingMatcher). Rules are loaded once per connection and request / message; written or
 * deleted mappings clear the memory.
 */
final class ListMappingResolver implements EventSubscriberInterface, ResetInterface
{
    /** @var array<string, array{rules: list<ListMappingRule>, defaultListId: ?string}> */
    private array $byConnection = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly ListMappingMatcher $matcher,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ListMappingDefinition::ENTITY_NAME . '.written' => 'reset',
            ListMappingDefinition::ENTITY_NAME . '.deleted' => 'reset',
            'activecampaign_connection.written' => 'reset',
        ];
    }

    /**
     * @return list<string> ActiveCampaign list ids
     */
    public function listIdsFor(
        string $connectionId,
        ListAudience $audience,
        string $salesChannelId,
        ?string $languageId,
        ?string $customerGroupId,
    ): array {
        $loaded = $this->load($connectionId);

        return $this->matcher->match($loaded['rules'], $audience, $salesChannelId, $languageId, $customerGroupId, $loaded['defaultListId']);
    }

    /**
     * Matching rules of the audience without the default list fallback (see defaultListId()).
     *
     * @return list<ListMappingRule>
     */
    public function rulesFor(
        string $connectionId,
        ListAudience $audience,
        string $salesChannelId,
        ?string $languageId,
        ?string $customerGroupId,
    ): array {
        return $this->matcher->matchingRules($this->load($connectionId)['rules'], $audience, $salesChannelId, $languageId, $customerGroupId);
    }

    public function defaultListId(string $connectionId): ?string
    {
        return $this->load($connectionId)['defaultListId'];
    }

    public function reset(): void
    {
        $this->byConnection = [];
    }

    /**
     * @return array{rules: list<ListMappingRule>, defaultListId: ?string}
     */
    private function load(string $connectionId): array
    {
        if (isset($this->byConnection[$connectionId])) {
            return $this->byConnection[$connectionId];
        }

        $id = Uuid::fromHexToBytes($connectionId);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `list_id`, `audience`, LOWER(HEX(`sales_channel_id`)) AS `sales_channel_id`,
                    LOWER(HEX(`language_id`)) AS `language_id`, LOWER(HEX(`customer_group_id`)) AS `customer_group_id`, `requires_consent`
             FROM `' . ListMappingDefinition::ENTITY_NAME . '`
             WHERE `connection_id` = :connectionId AND `active` = 1
             ORDER BY `created_at`, `id`',
            ['connectionId' => $id],
        );

        $rules = [];
        foreach ($rows as $row) {
            $audience = ListAudience::tryFrom(self::string($row['audience']));
            if ($audience === null) {
                continue;
            }

            $rules[] = new ListMappingRule(
                self::string($row['list_id']),
                $audience,
                self::nullableId($row['sales_channel_id']),
                self::nullableId($row['language_id']),
                self::nullableId($row['customer_group_id']),
                (bool) $row['requires_consent'],
            );
        }

        $default = $this->connection->fetchOne(
            'SELECT `default_list_id` FROM `activecampaign_connection` WHERE `id` = :id',
            ['id' => $id],
        );

        return $this->byConnection[$connectionId] = [
            'rules' => $rules,
            'defaultListId' => \is_string($default) && $default !== '' ? $default : null,
        ];
    }

    private static function nullableId(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
