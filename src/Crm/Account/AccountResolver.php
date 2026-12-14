<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Account;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Psr\Clock\ClockInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Lock\LockFactory;

/**
 * ActiveCampaign account of a company (AccountKey), created at most once per connection:
 * the known account (activecampaign_crm_account), else under a lock on (connection, key) a fresh
 * look-up, an account with exactly that name (GET accounts?search=, case-insensitive), else a new
 * account. Several customers of one company and their deals share the account.
 *
 * @todo sandbox the matching semantics of GET accounts?search=
 */
final readonly class AccountResolver
{
    public const TABLE = 'activecampaign_crm_account';

    public function __construct(
        private Connection $connection,
        private LockFactory $lockFactory,
        private ClockInterface $clock,
    ) {
    }

    public function resolve(ActiveCampaignClient $client, string $connectionId, string $name, ?string $vatId): int
    {
        $key = AccountKey::of($name, $vatId);
        $known = $this->find($connectionId, $key);
        if ($known !== null) {
            return $known;
        }

        $lock = $this->lockFactory->createLock('mvx_ac_crm_account.' . sha1($connectionId . '|' . $key), 60.0);
        $lock->acquire(true);
        try {
            $known = $this->find($connectionId, $key);
            if ($known !== null) {
                return $known;
            }
            $created = false;
            $id = $this->findRemote($client, $name);
            if ($id === null) {
                $account = $client->crmAccounts()->create(['name' => mb_substr(trim($name), 0, 255)]);
                $id = is_numeric($account['id'] ?? null) ? (int) $account['id'] : throw new \UnexpectedValueException('ActiveCampaign returned an account without id.');
                $created = true;
            }
            $this->connection->executeStatement(
                'INSERT INTO `' . self::TABLE . '` (`connection_id`, `account_key`, `remote_id`, `name`, `created_by_plugin`, `updated_at`) VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE `remote_id` = VALUES(`remote_id`), `name` = VALUES(`name`), `updated_at` = VALUES(`updated_at`)',
                [Uuid::fromHexToBytes($connectionId), $key, (string) $id, mb_substr(trim($name), 0, 255), (int) $created, $this->now()],
            );

            return $id;
        } finally {
            $lock->release();
        }
    }

    /**
     * Forgets an account that no longer exists in ActiveCampaign (404), so the next write creates it again.
     */
    public function forget(string $connectionId, int $remoteId): void
    {
        $this->connection->executeStatement(
            'DELETE FROM `' . self::TABLE . '` WHERE `connection_id` = ? AND `remote_id` = ?',
            [Uuid::fromHexToBytes($connectionId), (string) $remoteId],
        );
    }

    private function find(string $connectionId, string $key): ?int
    {
        $id = $this->connection->fetchOne(
            'SELECT `remote_id` FROM `' . self::TABLE . '` WHERE `connection_id` = ? AND `account_key` = ?',
            [Uuid::fromHexToBytes($connectionId), $key],
        );

        return is_numeric($id) ? (int) $id : null;
    }

    private function findRemote(ActiveCampaignClient $client, string $name): ?int
    {
        $wanted = AccountKey::normalizeName($name);
        $page = $client->crmAccounts()->list((new ListQuery(100))->withExtra(['search' => trim($name)]));
        foreach ($page->items as $account) {
            if (\is_array($account) && \is_string($account['name'] ?? null) && AccountKey::normalizeName($account['name']) === $wanted && is_numeric($account['id'] ?? null)) {
                return (int) $account['id'];
            }
        }

        return null;
    }

    private function now(): string
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone('UTC'))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
