<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Cms\Resolver;

use Mvx\ActiveCampaign\Cms\Struct\EmbedFormStruct;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Form\Definition\FormElement;
use Mvx\ActiveCampaign\Form\Definition\FormVisibility;
use Mvx\ActiveCampaign\Form\Embed\EmbedUrlBuilder;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Cms\Aggregate\CmsSlot\CmsSlotEntity;
use Shopware\Core\Content\Cms\DataResolver\CriteriaCollection;
use Shopware\Core\Content\Cms\DataResolver\Element\AbstractCmsElementResolver;
use Shopware\Core\Content\Cms\DataResolver\Element\ElementDataCollection;
use Shopware\Core\Content\Cms\DataResolver\ResolverContext\ResolverContext;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Embedded ActiveCampaign form: the script URL from the element's form id and host. Same connection
 * check as the native elements.
 */
final class EmbedFormCmsElementResolver extends AbstractCmsElementResolver
{
    public const FORM_TYPES = ['inline', 'floating-bar', 'floating-box', 'modal'];

    public function __construct(
        private readonly ConnectionModuleGate $gate,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private readonly LoggerInterface $logger,
    ) {
    }

    public function getType(): string
    {
        return FormElement::EMBED;
    }

    public function collect(CmsSlotEntity $slot, ResolverContext $resolverContext): ?CriteriaCollection
    {
        return null;
    }

    public function enrich(CmsSlotEntity $slot, ResolverContext $resolverContext, ElementDataCollection $result): void
    {
        $slot->setData(new EmbedFormStruct());
        $config = $slot->getFieldConfig();
        $connectionId = $config->get('connectionId')?->getValue();
        $formId = $config->get('formId')?->getValue();
        $host = $config->get('embedHost')?->getValue();
        if (!\is_string($connectionId) || !is_numeric($formId) || !\is_string($host)) {
            return;
        }

        $context = $resolverContext->getSalesChannelContext();
        $connection = $this->gate->connectionFor(Module::CmsForms, $context->getSalesChannelId(), $context->getContext());
        $scriptUrl = EmbedUrlBuilder::scriptUrl($host, (int) $formId);
        if ($connection === null || $connection->getId() !== strtolower($connectionId) || $scriptUrl === null) {
            $this->logger->debug('ActiveCampaign embed element not rendered: module off, another connection or an invalid host', ['slotId' => $slot->getId()]);

            return;
        }

        $formName = $config->get('formName')?->getValue();
        $formType = $config->get('formType')?->getValue();
        $visibility = $config->get('visibility')?->getValue();

        $slot->setData(new EmbedFormStruct(
            true,
            (int) $formId,
            \is_string($formName) ? $formName : '',
            \is_string($formType) && \in_array($formType, self::FORM_TYPES, true) ? $formType : 'inline',
            $scriptUrl,
            (FormVisibility::tryFrom(\is_string($visibility) ? $visibility : '') ?? FormVisibility::All)->value,
        ));
    }
}
