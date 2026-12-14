<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Entity;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Mapping\Field\MappingDirection;
use Mvx\ActiveCampaign\Mapping\Field\SourceType;
use Mvx\ActiveCampaign\Mapping\Field\TargetObject;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

final class FieldMappingEntity extends Entity
{
    use EntityIdTrait;

    protected string $connectionId = '';

    protected string $targetObject = '';

    protected string $targetField = '';

    protected ?string $targetFieldLabel = null;

    protected ?string $targetFieldType = null;

    protected string $sourceType = '';

    protected ?string $sourcePath = null;

    /** @var list<array{type: string, options?: array<string, mixed>}>|null */
    protected ?array $transformations = null;

    protected string $direction = 'out';

    protected bool $active = true;

    protected int $position = 0;

    protected bool $isDefault = false;

    protected ?ConnectionEntity $connection = null;

    public function getConnectionId(): string
    {
        return $this->connectionId;
    }

    public function getTargetObject(): TargetObject
    {
        return TargetObject::from($this->targetObject);
    }

    public function getTargetField(): string
    {
        return $this->targetField;
    }

    public function getTargetFieldLabel(): ?string
    {
        return $this->targetFieldLabel;
    }

    public function getTargetFieldType(): ?FieldType
    {
        return $this->targetFieldType === null ? null : FieldType::tryFrom($this->targetFieldType);
    }

    public function getSourceType(): SourceType
    {
        return SourceType::from($this->sourceType);
    }

    public function getSourcePath(): ?string
    {
        return $this->sourcePath;
    }

    /**
     * @return list<array{type: string, options?: array<string, mixed>}>
     */
    public function getTransformations(): array
    {
        return $this->transformations ?? [];
    }

    public function getDirection(): MappingDirection
    {
        return MappingDirection::from($this->direction);
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function isDefault(): bool
    {
        return $this->isDefault;
    }

    public function getConnection(): ?ConnectionEntity
    {
        return $this->connection;
    }
}
