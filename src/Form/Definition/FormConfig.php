<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Definition;

/**
 * Server-side configuration of a native form element, read from the CMS slot. Lists, tags, the
 * coupon campaign and the automation always come from here, never from the submitted request.
 */
final readonly class FormConfig
{
    /**
     * @param list<FormFieldDefinition> $fields email first
     * @param list<string>              $tags   tag names
     */
    public function __construct(
        public string $slotId,
        public string $elementType,
        public string $connectionId,
        public array $fields,
        public ?int $listId,
        public array $tags,
        public ?int $automationId,
        public bool $consentRequired,
        public string $consentText,
        public string $title,
        public string $buttonText,
        public string $successMessage,
        public FormVisibility $visibility,
        public ?string $couponCampaignId = null,
    ) {
    }

    public function field(string $target): ?FormFieldDefinition
    {
        foreach ($this->fields as $field) {
            if ($field->target === $target) {
                return $field;
            }
        }

        return null;
    }
}
