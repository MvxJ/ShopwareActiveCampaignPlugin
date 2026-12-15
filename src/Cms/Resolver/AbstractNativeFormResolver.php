<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Cms\Resolver;

use Mvx\ActiveCampaign\Cms\Struct\NativeFormStruct;
use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Contact\ChannelConsent\ChannelConsentSettingsProvider;
use Mvx\ActiveCampaign\Form\Definition\FormConfigParser;
use Mvx\ActiveCampaign\Form\Definition\SlotFormConfigLoader;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Cms\Aggregate\CmsSlot\CmsSlotEntity;
use Shopware\Core\Content\Cms\DataResolver\CriteriaCollection;
use Shopware\Core\Content\Cms\DataResolver\Element\AbstractCmsElementResolver;
use Shopware\Core\Content\Cms\DataResolver\Element\ElementDataCollection;
use Shopware\Core\Content\Cms\DataResolver\ResolverContext\EntityResolverContext;
use Shopware\Core\Content\Cms\DataResolver\ResolverContext\ResolverContext;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Native form elements: field definitions from the slot config and the cached ActiveCampaign field
 * metadata. Nothing is rendered when the module is off or the element's connection is not the
 * connection of the current sales channel (a layout may be used in channels of other accounts).
 */
abstract class AbstractNativeFormResolver extends AbstractCmsElementResolver
{
    public function __construct(
        private readonly ConnectionModuleGate $gate,
        private readonly RemoteFieldStore $remoteFields,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private readonly LoggerInterface $logger,
        private readonly ?ChannelConsentSettingsProvider $channelConsents = null,
    ) {
    }

    public function collect(CmsSlotEntity $slot, ResolverContext $resolverContext): ?CriteriaCollection
    {
        return null;
    }

    public function enrich(CmsSlotEntity $slot, ResolverContext $resolverContext, ElementDataCollection $result): void
    {
        $slot->setData(new NativeFormStruct());
        $config = $slot->getTranslation('config');
        $config = \is_array($config) ? $config : ($slot->getConfig() ?? []);
        $connectionId = FormConfigParser::connectionId($config);
        if ($connectionId === null) {
            return;
        }

        $context = $resolverContext->getSalesChannelContext();
        $connection = $this->gate->connectionFor(Module::CmsForms, $context->getSalesChannelId(), $context->getContext());
        if ($connection === null || $connection->getId() !== $connectionId) {
            $this->logger->debug('ActiveCampaign form element not rendered: module off or another connection', ['slotId' => $slot->getId()]);

            return;
        }

        $formConfig = FormConfigParser::parse($slot->getId(), $this->getType(), $config, $this->remoteFields->all($connection->getId()));
        if ($formConfig === null) {
            return;
        }

        $entity = $entityId = null;
        if ($resolverContext instanceof EntityResolverContext && \in_array($resolverContext->getDefinition()->getEntityName(), SlotFormConfigLoader::OVERRIDE_ENTITIES, true)) {
            $entity = $resolverContext->getDefinition()->getEntityName();
            $entityId = $resolverContext->getEntity()->getUniqueIdentifier();
        }

        $slot->setData(NativeFormStruct::fromConfig($formConfig, $entity, $entityId, $this->channelConsents?->formChannels($formConfig) ?? []));
    }
}
