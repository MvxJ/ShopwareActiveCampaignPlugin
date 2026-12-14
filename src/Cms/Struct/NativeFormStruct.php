<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Cms\Struct;

use Mvx\ActiveCampaign\Form\Definition\FormConfig;
use Mvx\ActiveCampaign\Form\Definition\FormFieldDefinition;
use Shopware\Core\Framework\Struct\Struct;

/**
 * slot.data of a native form element: field definitions with options and texts, no visitor data,
 * so pages stay cacheable. Headless clients get the same data from /store-api/cms.
 */
final class NativeFormStruct extends Struct
{
    /**
     * @param list<array<string, mixed>> $fields
     */
    public function __construct(
        protected bool $available = false,
        protected string $slotId = '',
        protected array $fields = [],
        protected ?int $listId = null,
        protected bool $consentRequired = false,
        protected string $consentText = '',
        protected string $title = '',
        protected string $buttonText = '',
        protected string $successMessage = '',
        protected string $visibility = 'all',
        protected ?string $entity = null,
        protected ?string $entityId = null,
    ) {
    }

    public static function fromConfig(FormConfig $config, ?string $entity, ?string $entityId): self
    {
        return new self(
            true,
            $config->slotId,
            array_map(static fn (FormFieldDefinition $field): array => $field->toArray(), $config->fields),
            $config->listId,
            $config->consentRequired,
            $config->consentText,
            $config->title,
            $config->buttonText,
            $config->successMessage,
            $config->visibility->value,
            $entity,
            $entityId,
        );
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function getSlotId(): string
    {
        return $this->slotId;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    public function getListId(): ?int
    {
        return $this->listId;
    }

    public function isConsentRequired(): bool
    {
        return $this->consentRequired;
    }

    public function getConsentText(): string
    {
        return $this->consentText;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getButtonText(): string
    {
        return $this->buttonText;
    }

    public function getSuccessMessage(): string
    {
        return $this->successMessage;
    }

    public function getVisibility(): string
    {
        return $this->visibility;
    }

    public function getEntity(): ?string
    {
        return $this->entity;
    }

    public function getEntityId(): ?string
    {
        return $this->entityId;
    }

    public function getApiAlias(): string
    {
        return 'mvx_active_campaign_native_form';
    }
}
