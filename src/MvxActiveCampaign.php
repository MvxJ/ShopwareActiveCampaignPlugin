<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign;

use Mvx\ActiveCampaign\Lifecycle\Uninstall\UninstallCleanerFactory;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

final class MvxActiveCampaign extends Plugin
{
    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($uninstallContext->keepUserData()) {
            return;
        }

        if ($this->container === null) {
            throw new \LogicException('The service container is not available during uninstall.');
        }

        UninstallCleanerFactory::create($this->container)->clean($uninstallContext);
    }

    public function executeComposerCommands(): bool
    {
        return false;
    }
}
