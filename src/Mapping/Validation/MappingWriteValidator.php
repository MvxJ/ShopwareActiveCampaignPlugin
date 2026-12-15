<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Validation;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Config\TagName;
use Mvx\ActiveCampaign\Mapping\Field\Entity\FieldMappingDefinition;
use Mvx\ActiveCampaign\Mapping\Field\MappingDirection;
use Mvx\ActiveCampaign\Mapping\Field\Source\SourceCatalog;
use Mvx\ActiveCampaign\Mapping\Field\SourceType;
use Mvx\ActiveCampaign\Mapping\Field\TargetObject;
use Mvx\ActiveCampaign\Mapping\Field\Transform\InboundValueConverter;
use Mvx\ActiveCampaign\Mapping\Field\Transform\TransformationType;
use Mvx\ActiveCampaign\Mapping\MailingList\Entity\ListMappingDefinition;
use Mvx\ActiveCampaign\Mapping\MailingList\ListAudience;
use Mvx\ActiveCampaign\Mapping\Tag\Entity\TagRuleDefinition;
use Mvx\ActiveCampaign\Mapping\Tag\TagAction;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\WriteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Validation\WriteConstraintViolationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Validates enum-like values and JSON shapes of mapping writes (DAL / Admin API), and that the sales
 * channel of a list mapping is assigned to the mapping's connection.
 */
final readonly class MappingWriteValidator implements EventSubscriberInterface
{
    /**
     * Storage name => [enum class, property path] per entity.
     *
     * @var array<string, array<string, array{class-string<\BackedEnum>, string}>>
     */
    private const ENUMS = [
        FieldMappingDefinition::ENTITY_NAME => [
            'target_object' => [TargetObject::class, '/targetObject'],
            'source_type' => [SourceType::class, '/sourceType'],
            'direction' => [MappingDirection::class, '/direction'],
            'target_field_type' => [FieldType::class, '/targetFieldType'],
        ],
        ListMappingDefinition::ENTITY_NAME => [
            'audience' => [ListAudience::class, '/audience'],
        ],
        TagRuleDefinition::ENTITY_NAME => [
            'action' => [TagAction::class, '/action'],
        ],
    ];

    public const CONTACT_STANDARD_FIELDS = ['email', 'firstName', 'lastName', 'phone'];

    public function __construct(private Connection $connection)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [PreWriteValidationEvent::class => 'validate'];
    }

    public function validate(PreWriteValidationEvent $event): void
    {
        foreach (self::ENUMS as $entityName => $enums) {
            foreach ($event->getCommandsForEntity($entityName) as $command) {
                if ($command instanceof DeleteCommand) {
                    continue;
                }

                $payload = $command->getPayload();
                $violations = self::validatePayload($entityName, $payload);

                if ($entityName === ListMappingDefinition::ENTITY_NAME) {
                    $this->validateSalesChannel($command, $payload, $violations);
                }

                if ($violations->count() > 0) {
                    $event->getExceptions()->add(new WriteConstraintViolationException($violations, $command->getPath()));
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $payload storage names
     */
    public static function validatePayload(string $entityName, array $payload): ConstraintViolationList
    {
        $violations = new ConstraintViolationList();

        foreach (self::ENUMS[$entityName] ?? [] as $column => [$enum, $path]) {
            $value = $payload[$column] ?? null;
            if ($value !== null && (!\is_string($value) || $enum::tryFrom($value) === null)) {
                $violations->add(self::violation('Unknown value.', $path, $value));
            }
        }

        if ($entityName === FieldMappingDefinition::ENTITY_NAME && \is_string($payload['transformations'] ?? null)) {
            $decoded = json_decode($payload['transformations'], true);
            if (!\is_array($decoded) || !Transformations::isValid($decoded)) {
                $violations->add(self::violation(
                    'Transformations must be a list of objects with a "type" and optional "options".',
                    '/transformations',
                    null,
                ));
            } else {
                foreach (Transformations::decode($payload['transformations']) as $index => $transformation) {
                    $type = TransformationType::tryFrom($transformation['type']);
                    $error = $type === null ? 'Unknown transformation.' : $type->validate($transformation['options'] ?? []);
                    if ($error !== null) {
                        $violations->add(self::violation($error, '/transformations/' . $index, $transformation['type']));
                    }
                }
            }
        }

        if ($entityName === ListMappingDefinition::ENTITY_NAME) {
            self::validateListPreferenceOptions($payload, $violations);
        }

        if ($entityName === FieldMappingDefinition::ENTITY_NAME) {
            self::validateSourceAndTarget($payload, $violations);
            self::validateInbound($payload, $violations);
        }

        if ($entityName === TagRuleDefinition::ENTITY_NAME && \array_key_exists('tag_name', $payload)) {
            $error = TagName::error($payload['tag_name']);
            if ($error !== null) {
                $violations->add(self::violation($error, '/tagName', $payload['tag_name']));
            }
        }

        return $violations;
    }

    /**
     * "Offer at signup" only for lists the customer can manage; labels {languageId: {label?,
     * description?}} with short texts.
     *
     * @param array<string, mixed> $payload
     */
    private static function validateListPreferenceOptions(array $payload, ConstraintViolationList $violations): void
    {
        if (!empty($payload['offer_at_signup']) && \array_key_exists('customer_manageable', $payload) && empty($payload['customer_manageable'])) {
            $violations->add(self::violation('"Offer at signup" needs "customer can manage".', '/offerAtSignup', $payload['offer_at_signup']));
        }
        if (!\is_string($payload['labels'] ?? null)) {
            return;
        }
        $labels = json_decode($payload['labels'], true);
        $valid = \is_array($labels);
        foreach (\is_array($labels) ? $labels : [] as $languageId => $entry) {
            $valid = $valid && preg_match('/^[0-9a-f]{32}$/', (string) $languageId) === 1 && \is_array($entry);
            foreach (\is_array($entry) ? $entry : [] as $key => $text) {
                $max = match ($key) {
                    'label' => 255,
                    'description' => 1000,
                    default => 0,
                };
                $valid = $valid && \is_string($text) && mb_strlen($text) <= $max;
            }
        }
        if (!$valid) {
            $violations->add(self::violation('Labels must be {languageId: {label, description}} with a label of at most 255 and a description of at most 1000 characters.', '/labels', null));
        }
    }

    /**
     * Source path matching the source type (when both are written) and the target field of a
     * contact mapping: a standard key or `field:<ActiveCampaign field id>`.
     *
     * @param array<string, mixed> $payload
     */
    private static function validateSourceAndTarget(array $payload, ConstraintViolationList $violations): void
    {
        $sourceType = SourceType::tryFrom(\is_string($payload['source_type'] ?? null) ? $payload['source_type'] : '');
        $sourcePath = $payload['source_path'] ?? null;
        if ($sourceType !== null && \is_string($sourcePath) && !SourceCatalog::isValidPath($sourceType, $sourcePath)) {
            $violations->add(self::violation('Unknown source path for the source type.', '/sourcePath', $sourcePath));
        }

        $targetField = $payload['target_field'] ?? null;
        if (($payload['target_object'] ?? null) === TargetObject::Contact->value && \is_string($targetField)
            && !\in_array($targetField, self::CONTACT_STANDARD_FIELDS, true) && preg_match('/^field:[1-9]\\d*$/', $targetField) !== 1) {
            $violations->add(self::violation('A contact target is a standard field or "field:<id>".', '/targetField', $targetField));
        }

        // CRM: the standard deal and account fields belong to the CRM builders; mappings write custom fields, outbound only
        if (\in_array($payload['target_object'] ?? null, [TargetObject::Account->value, TargetObject::Deal->value], true)) {
            if (\is_string($targetField) && preg_match('/^field:[1-9]\\d*$/', $targetField) !== 1) {
                $violations->add(self::violation('An account or deal target is "field:<id>".', '/targetField', $targetField));
            }
            if (\array_key_exists('direction', $payload) && $payload['direction'] !== MappingDirection::Out->value) {
                $violations->add(self::violation('Account and deal mappings are outbound only.', '/direction', $payload['direction']));
            }
            if (\is_string($sourcePath) && str_starts_with($sourcePath, 'order.') && $payload['target_object'] !== TargetObject::Deal->value) {
                $violations->add(self::violation('Order sources are available for deal targets only.', '/sourcePath', $sourcePath));
            }
        } elseif (\is_string($sourcePath) && str_starts_with($sourcePath, 'order.')) {
            $violations->add(self::violation('Order sources are available for deal targets only.', '/sourcePath', $sourcePath));
        }
    }

    /**
     * Mappings with the direction in or both (webhooks) must write a writable customer source of a
     * contact with reversible transformations. Checked when the direction is written (an update of
     * other columns of such a mapping is checked by the administration only).
     *
     * @param array<string, mixed> $payload
     */
    private static function validateInbound(array $payload, ConstraintViolationList $violations): void
    {
        $direction = MappingDirection::tryFrom(\is_string($payload['direction'] ?? null) ? $payload['direction'] : '');
        if ($direction === null || !$direction->includesIn()) {
            return;
        }
        if (($payload['target_object'] ?? TargetObject::Contact->value) !== TargetObject::Contact->value || ($payload['target_field'] ?? null) === 'email') {
            $violations->add(self::violation('Only contact fields other than the e-mail address can be read from ActiveCampaign.', '/direction', $direction->value));
        }
        $sourceType = SourceType::tryFrom(\is_string($payload['source_type'] ?? null) ? $payload['source_type'] : '');
        $sourcePath = \is_string($payload['source_path'] ?? null) ? $payload['source_path'] : null;
        if ($sourceType !== null && $sourcePath !== null && !SourceCatalog::isInboundWritable($sourceType, $sourcePath)) {
            $violations->add(self::violation('This Shopware value cannot be written from ActiveCampaign.', '/direction', $direction->value));
        }
        if (\is_string($payload['transformations'] ?? null)) {
            $error = InboundValueConverter::reversibilityError(Transformations::decode($payload['transformations']));
            if ($error !== null) {
                $violations->add(self::violation($error, '/transformations', null));
            }
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function validateSalesChannel(WriteCommand $command, array $payload, ConstraintViolationList $violations): void
    {
        $salesChannelId = $payload['sales_channel_id'] ?? null;
        if (!\is_string($salesChannelId)) {
            return;
        }

        $connectionId = $payload['connection_id'] ?? $this->connection->fetchOne(
            'SELECT `connection_id` FROM `' . ListMappingDefinition::ENTITY_NAME . '` WHERE `id` = :id',
            ['id' => $command->getPrimaryKey()['id'] ?? null],
        );
        if (!\is_string($connectionId)) {
            return;
        }

        $assigned = $this->connection->fetchOne(
            'SELECT 1 FROM `activecampaign_connection_sales_channel` WHERE `connection_id` = :connectionId AND `sales_channel_id` = :salesChannelId',
            ['connectionId' => $connectionId, 'salesChannelId' => $salesChannelId],
        );
        if ($assigned === false) {
            $violations->add(self::violation('The sales channel is not assigned to the connection.', '/salesChannelId', null));
        }
    }

    private static function violation(string $message, string $path, mixed $value): ConstraintViolation
    {
        return new ConstraintViolation($message, $message, [], null, $path, $value);
    }
}
