<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Moves existing roles from the settings keys `mvx_active_campaign` and
 * `mvx_active_campaign_connection` to the marketing key `activecampaign`, and gives viewers the
 * read privilege of the event log. Safe to run again: roles already migrated stay unchanged.
 */
final class Migration1798588800MigrateAclKeys extends MigrationStep
{
    /**
     * @var array<string, string>
     */
    public const KEY_MAP = [
        'mvx_active_campaign.viewer' => 'activecampaign.viewer',
        'mvx_active_campaign_connection.viewer' => 'activecampaign.viewer',
        'mvx_active_campaign_connection.editor' => 'activecampaign.editor',
        'mvx_active_campaign_connection.creator' => 'activecampaign.creator',
        'mvx_active_campaign_connection.deleter' => 'activecampaign.deleter',
    ];

    /**
     * Entity privileges new in the viewer role.
     *
     * @var list<string>
     */
    public const VIEWER_ADDITIONS = ['activecampaign_log:read'];

    public function getCreationTimestamp(): int
    {
        return 1798588800;
    }

    public function update(Connection $connection): void
    {
        $roles = $connection->fetchAllKeyValue('SELECT `id`, `privileges` FROM `acl_role` WHERE `privileges` LIKE :pattern', ['pattern' => '%mvx_active_campaign%']);

        foreach ($roles as $id => $json) {
            $privileges = json_decode(self::toString($json), true);
            if (!\is_array($privileges)) {
                continue;
            }

            $migrated = self::migrate(array_values(array_filter($privileges, 'is_string')));
            if ($migrated === $privileges) {
                continue;
            }

            $connection->update('acl_role', ['privileges' => json_encode($migrated, \JSON_THROW_ON_ERROR)], ['id' => $id]);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * @param list<string> $privileges
     *
     * @return list<string>
     */
    public static function migrate(array $privileges): array
    {
        $result = [];
        foreach ($privileges as $privilege) {
            $result[] = self::KEY_MAP[$privilege] ?? $privilege;
        }

        if (\in_array('activecampaign.viewer', $result, true)) {
            $result = [...$result, ...self::VIEWER_ADDITIONS];
        }

        return array_values(array_unique($result));
    }

    private static function toString(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
