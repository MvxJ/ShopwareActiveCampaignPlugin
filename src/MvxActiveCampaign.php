<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign;

use Mvx\ActiveCampaign\Lifecycle\Uninstall\UninstallCleanerFactory;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class MvxActiveCampaign extends Plugin
{
    /**
     * Shopware does not load the bundle configuration of plugins by itself: this loads
     * Resources/config/packages/*.php (messenger transports and routing) and packages/<env>/*.php.
     */
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $this->buildDefaultConfig($container);
    }

    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($this->container === null) {
            throw new \LogicException('The service container is not available during uninstall.');
        }

        if ($uninstallContext->keepUserData()) {
            // the webhook endpoint disappears either way; a reinstall registers the webhooks again
            UninstallCleanerFactory::remote($this->container)->clean($uninstallContext);

            return;
        }

        UninstallCleanerFactory::create($this->container)->clean($uninstallContext);
    }

    public function executeComposerCommands(): bool
    {
        return false;
    }
}
