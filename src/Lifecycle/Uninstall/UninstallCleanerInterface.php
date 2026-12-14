<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Lifecycle\Uninstall;

use Shopware\Core\Framework\Plugin\Context\UninstallContext;

/**
 * One step of the full uninstall (without "keep user data").
 *
 * Priority: higher runs first. Cleaners that talk to remote systems use a priority of
 * at least {@see self::REMOTE_PRIORITY} and run while credentials and local data still exist;
 * their failures are logged and do not stop the uninstall. Local cleaners use a priority of
 * 0 or lower and their failures abort the uninstall.
 */
interface UninstallCleanerInterface
{
    public const REMOTE_PRIORITY = 100;

    public function clean(UninstallContext $context): void;

    public function getPriority(): int;
}
