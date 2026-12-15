<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Definition;

use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteField;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Turns the (translated) config of a native form slot into a FormConfig. Unknown or hidden custom
 * fields are dropped; the e-mail field is always first and required.
 */
final class FormConfigParser
{
    public const MAX_TAGS = 10;
    private const STANDARD_TARGETS = ['email' => FormFieldType::Email, 'firstName' => FormFieldType::Text, 'lastName' => FormFieldType::Text, 'phone' => FormFieldType::Tel];

    private function __construct()
    {
    }

    /**
     * @param array<mixed>            $config       slot config: name => {source, value}
     * @param array<int, RemoteField> $remoteFields cached custom fields of the connection
     */
    public static function parse(string $slotId, string $elementType, array $config, array $remoteFields): ?FormConfig
    {
        $connectionId = self::string($config, 'connectionId');
        if ($connectionId === '' || !Uuid::isValid($connectionId)) {
            return null;
        }

        $listId = self::positiveInt($config, 'listId');
        $consent = self::value($config, 'consent');
        $visibility = FormVisibility::tryFrom(self::string($config, 'visibility')) ?? FormVisibility::All;

        return new FormConfig(
            $slotId,
            $elementType,
            strtolower($connectionId),
            self::fields(self::value($config, 'fields'), $remoteFields),
            $listId,
            self::tags(self::value($config, 'tags')),
            self::positiveInt($config, 'automationId'),
            $listId !== null || $consent === null || filter_var($consent, \FILTER_VALIDATE_BOOL),
            self::string($config, 'consentText'),
            self::string($config, 'title'),
            self::string($config, 'buttonText'),
            self::string($config, 'successMessage'),
            $visibility,
            self::uuid(self::string($config, 'couponCampaignId')),
            \in_array(self::string($config, 'channelConsent'), ['sms', 'sms_whatsapp'], true) ? self::string($config, 'channelConsent') : 'off',
            self::text(self::value($config, 'smsConsentText'), 1000),
            self::text(self::value($config, 'whatsappConsentText'), 1000),
        );
    }

    private static function uuid(string $value): ?string
    {
        return Uuid::isValid($value) ? strtolower($value) : null;
    }

    /**
     * @param array<mixed> $config
     */
    public static function connectionId(array $config): ?string
    {
        $connectionId = self::string($config, 'connectionId');

        return Uuid::isValid($connectionId) ? strtolower($connectionId) : null;
    }

    /**
     * @param array<int, RemoteField> $remoteFields
     *
     * @return list<FormFieldDefinition>
     */
    private static function fields(mixed $rows, array $remoteFields): array
    {
        $fields = [];
        foreach (\is_array($rows) ? $rows : [] as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $field = self::field($row, $remoteFields);
            if ($field !== null && !isset($fields[$field->target])) {
                $fields[$field->target] = $field;
            }
        }

        $email = $fields['email'] ?? null;
        unset($fields['email']);
        $email = new FormFieldDefinition('email', FormFieldType::Email, $email->label ?? '', $email->placeholder ?? '', true, $email->width ?? 'full');

        return [$email, ...array_values($fields)];
    }

    /**
     * @param array<mixed>            $row
     * @param array<int, RemoteField> $remoteFields
     */
    private static function field(array $row, array $remoteFields): ?FormFieldDefinition
    {
        $target = \is_string($row['target'] ?? null) ? trim($row['target']) : '';
        $options = [];
        if (isset(self::STANDARD_TARGETS[$target])) {
            $type = self::STANDARD_TARGETS[$target];
        } elseif (preg_match('/^field:(\d+)$/', $target, $match) === 1 && isset($remoteFields[(int) $match[1]])) {
            $remote = $remoteFields[(int) $match[1]];
            $type = FormFieldType::fromRemote($remote->type);
            $options = $remote->options;
            if ($type === null || ($type->hasOptions() && $options === [])) {
                return null;
            }
        } else {
            return null;
        }

        $width = \is_string($row['width'] ?? null) && \in_array($row['width'], FormFieldDefinition::WIDTHS, true) ? $row['width'] : 'full';

        return new FormFieldDefinition(
            $target,
            $type,
            self::text($row['label'] ?? null, 255),
            self::text($row['placeholder'] ?? null, 255),
            filter_var($row['required'] ?? false, \FILTER_VALIDATE_BOOL),
            $width,
            $options,
        );
    }

    /**
     * @return list<string>
     */
    private static function tags(mixed $value): array
    {
        $tags = [];
        foreach (\is_array($value) ? $value : [] as $tag) {
            $tag = self::text($tag, 255);
            if ($tag !== '') {
                $tags[mb_strtolower($tag)] ??= $tag;
            }
        }

        return \array_slice(array_values($tags), 0, self::MAX_TAGS);
    }

    /**
     * @param array<mixed> $config
     */
    private static function value(array $config, string $name): mixed
    {
        $entry = $config[$name] ?? null;

        return \is_array($entry) && \array_key_exists('value', $entry) ? $entry['value'] : null;
    }

    /**
     * @param array<mixed> $config
     */
    private static function string(array $config, string $name): string
    {
        return self::text(self::value($config, $name), 5000);
    }

    /**
     * @param array<mixed> $config
     */
    private static function positiveInt(array $config, string $name): ?int
    {
        $value = self::value($config, $name);
        if (\is_int($value) || (\is_string($value) && ctype_digit($value))) {
            return (int) $value > 0 ? (int) $value : null;
        }

        return null;
    }

    private static function text(mixed $value, int $max): string
    {
        return \is_string($value) ? mb_substr(trim($value), 0, $max) : '';
    }
}
