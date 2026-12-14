<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Schema;

use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Shopware\Core\Framework\Context;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Runs the schema provisioning of a connection with the retry rules of operations; a provisioning that
 * gives up is shown as error in the administration. Nothing happens for an unusable connection, a
 * module that is off or a plan without custom objects.
 */
#[AsMessageHandler]
final readonly class ProvisionCustomObjectSchemaHandler
{
    public function __construct(
        private ConnectionResolver $resolver,
        private CustomObjectSchemaSync $sync,
        private SchemaProvisioner $provisioner,
        private OperationRetrier $retrier,
    ) {
    }

    public function __invoke(ProvisionCustomObjectSchemaMessage $message): void
    {
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection)) {
            return;
        }
        $types = $this->sync->enabledTypes($connection, $message->typeKeys);
        $changed = false;
        $this->retrier->run(
            $message,
            function () use ($message, $types, &$changed): void {
                foreach ($types as $type) {
                    $changed = $this->sync->provision($message->connectionId, $type) || $changed;
                }
            },
            function (\Throwable $error) use ($message, $types): void {
                foreach ($types as $type) {
                    $this->provisioner->markFailed($message->connectionId, $type, $error->getMessage());
                }
            },
        );
        if ($changed) {
            $this->sync->backfill();
        }
    }
}
