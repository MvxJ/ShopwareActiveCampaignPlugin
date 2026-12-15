<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Pool;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Reads the state of a promotion (plain SQL, no DAL: constant work in the issuer).
 */
final readonly class PromotionInspector
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function inspect(?string $promotionId): PromotionState
    {
        if ($promotionId === null || !Uuid::isValid($promotionId)) {
            return new PromotionState(false);
        }
        $row = $this->connection->fetchAssociative(
            'SELECT p.`active`, p.`use_codes`, p.`use_individual_codes`, p.`individual_code_pattern`, p.`valid_from`, p.`valid_until`,
                    (SELECT t.`name` FROM `promotion_translation` t WHERE t.`promotion_id` = p.`id` AND t.`name` IS NOT NULL
                     ORDER BY t.`language_id` = :language DESC LIMIT 1) AS `name`
             FROM `promotion` p WHERE p.`id` = :id',
            ['id' => Uuid::fromHexToBytes($promotionId), 'language' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)],
        );
        if ($row === false) {
            return new PromotionState(false);
        }
        $date = static fn (mixed $value): ?\DateTimeImmutable => \is_string($value) ? new \DateTimeImmutable($value, new \DateTimeZone('UTC')) : null;

        return new PromotionState(
            true,
            (bool) $row['active'],
            (bool) $row['use_codes'],
            (bool) $row['use_individual_codes'],
            \is_string($row['individual_code_pattern']) && $row['individual_code_pattern'] !== '' ? $row['individual_code_pattern'] : null,
            $date($row['valid_from']),
            $date($row['valid_until']),
            \is_string($row['name']) ? $row['name'] : null,
        );
    }
}
