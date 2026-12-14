<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Secret;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * The only code that reads and writes the encrypted secret columns of activecampaign_connection.
 * Next to the ciphertext it stores a hint (the last four characters) for the masked display.
 */
final readonly class ConnectionSecretStore
{
    private const HINT_LENGTH = 4;

    public function __construct(
        private Connection $connection,
        private SecretCipher $cipher,
    ) {
    }

    public function store(string $connectionId, SecretField $field, #[\SensitiveParameter] ?string $plaintext): void
    {
        $ciphertext = $plaintext === null ? null : $this->cipher->encrypt($plaintext, self::additionalData($connectionId, $field));
        $hint = $plaintext === null ? null : self::hint($plaintext);

        $this->connection->executeStatement(
            \sprintf('UPDATE `activecampaign_connection` SET `%s` = :ciphertext, `%s` = :hint WHERE `id` = :id', $field->ciphertextColumn(), $field->hintColumn()),
            ['ciphertext' => $ciphertext, 'hint' => $hint, 'id' => Uuid::fromHexToBytes($connectionId)],
        );
    }

    /**
     * @throws SecretUnreadableException
     */
    public function read(string $connectionId, SecretField $field): ?string
    {
        $ciphertext = $this->connection->fetchOne(
            \sprintf('SELECT `%s` FROM `activecampaign_connection` WHERE `id` = :id', $field->ciphertextColumn()),
            ['id' => Uuid::fromHexToBytes($connectionId)],
        );

        if (!\is_string($ciphertext) || $ciphertext === '') {
            return null;
        }

        return $this->cipher->decrypt($ciphertext, self::additionalData($connectionId, $field));
    }

    public static function hint(#[\SensitiveParameter] string $plaintext): string
    {
        return mb_substr($plaintext, -self::HINT_LENGTH);
    }

    private static function additionalData(string $connectionId, SecretField $field): string
    {
        return strtolower($connectionId) . ':' . $field->value;
    }
}
