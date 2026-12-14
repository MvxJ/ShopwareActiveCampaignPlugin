<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Definition;

use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldStore;
use Shopware\Core\Content\Category\CategoryCollection;
use Shopware\Core\Content\Cms\Aggregate\CmsSlot\CmsSlotCollection;
use Shopware\Core\Content\LandingPage\LandingPageCollection;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Loads the configuration of a native form element from the database (live version, language of
 * the sales channel context). The slot config of a category, landing page or product overrides the
 * layout's config like in the storefront; the request only says which entity's override to apply.
 */
final readonly class SlotFormConfigLoader
{
    public const OVERRIDE_ENTITIES = ['category', 'landing_page', 'product'];

    /**
     * @param EntityRepository<CmsSlotCollection>               $cmsSlotRepository
     * @param EntityRepository<CategoryCollection>              $categoryRepository
     * @param EntityRepository<LandingPageCollection>           $landingPageRepository
     * @param EntityRepository<ProductCollection>               $productRepository
     */
    public function __construct(
        private EntityRepository $cmsSlotRepository,
        private EntityRepository $categoryRepository,
        private EntityRepository $landingPageRepository,
        private EntityRepository $productRepository,
        private RemoteFieldStore $remoteFields,
    ) {
    }

    public function load(string $slotId, SalesChannelContext $context, ?string $overrideEntity = null, ?string $overrideId = null): ?FormConfig
    {
        if (!Uuid::isValid($slotId)) {
            return null;
        }

        $slot = $this->cmsSlotRepository->search(new Criteria([$slotId]), $context->getContext())->getEntities()->first();
        if ($slot === null || !\in_array($slot->getType(), FormElement::NATIVE_TYPES, true)) {
            return null;
        }

        $config = $slot->getTranslation('config');
        $config = \is_array($config) ? $config : ($slot->getConfig() ?? []);
        $override = $this->override($slotId, $context, $overrideEntity, $overrideId);
        if ($override !== []) {
            $config = array_replace($config, $override);
        }

        $connectionId = FormConfigParser::connectionId($config);
        $remoteFields = $connectionId === null ? [] : $this->remoteFields->all($connectionId);

        return FormConfigParser::parse($slotId, $slot->getType(), $config, $remoteFields);
    }

    /**
     * @return array<mixed>
     */
    private function override(string $slotId, SalesChannelContext $context, ?string $entity, ?string $id): array
    {
        if ($entity === null || $id === null || !\in_array($entity, self::OVERRIDE_ENTITIES, true) || !Uuid::isValid($id)) {
            return [];
        }

        $repository = match ($entity) {
            'category' => $this->categoryRepository,
            'landing_page' => $this->landingPageRepository,
            default => $this->productRepository,
        };
        $record = $repository->search(new Criteria([$id]), $context->getContext())->getEntities()->first();
        if (!$record instanceof Entity) {
            return [];
        }

        $slotConfig = $record->getTranslation('slotConfig');
        $slotConfig = \is_array($slotConfig) ? $slotConfig : $record->get('slotConfig');
        $override = \is_array($slotConfig) ? ($slotConfig[$slotId] ?? null) : null;

        return \is_array($override) ? $override : [];
    }
}
