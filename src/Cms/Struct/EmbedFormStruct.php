<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Cms\Struct;

use Shopware\Core\Framework\Struct\Struct;

/**
 * slot.data of an embedded ActiveCampaign form: the script URL and the container class. The
 * storefront loads the script only after the visitor's cookie consent.
 */
final class EmbedFormStruct extends Struct
{
    public function __construct(
        protected bool $available = false,
        protected int $formId = 0,
        protected string $formName = '',
        protected string $formType = 'inline',
        protected string $scriptUrl = '',
        protected string $visibility = 'all',
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function getFormId(): int
    {
        return $this->formId;
    }

    public function getFormName(): string
    {
        return $this->formName;
    }

    public function getFormType(): string
    {
        return $this->formType;
    }

    public function getScriptUrl(): string
    {
        return $this->scriptUrl;
    }

    public function getContainerClass(): string
    {
        return '_form_' . $this->formId;
    }

    public function getVisibility(): string
    {
        return $this->visibility;
    }

    public function getApiAlias(): string
    {
        return 'mvx_active_campaign_embed_form';
    }
}
