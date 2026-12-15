<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Delivery;

use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Api\Resource\Contact\ContactPayload;
use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Contact\Tag\Remote\TagResolver;
use Mvx\ActiveCampaign\ProductAlert\Alert\AlertStatus;
use Mvx\ActiveCampaign\ProductAlert\Alert\ProductAlertStore;
use Mvx\ActiveCampaign\ProductAlert\ProductAlertModule;
use Mvx\ActiveCampaign\ProductAlert\Settings\AlertSettingsProvider;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Shopware\Core\Framework\Context;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * An active alert in ActiveCampaign: the contact (e-mail only, existing data is kept), the
 * subscription to the notification list (the purpose of the consent, not a marketing list) and the
 * tag of the alert type. Every step is idempotent, so a retry repeats them.
 */
#[AsMessageHandler]
final readonly class RegisterAlertHandler
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private ProductAlertModule $module,
        private AlertSettingsProvider $settings,
        private ProductAlertStore $alerts,
        private TagResolver $tags,
        private OperationRetrier $retrier,
    ) {
    }

    public function __invoke(RegisterAlertMessage $message): void
    {
        $alert = $this->alerts->find($message->alertId);
        if ($alert === null || $alert->status !== AlertStatus::Active) {
            return;
        }
        $connection = $this->resolver->get($alert->connectionId, Context::createCLIContext());
        if (!$this->module->isOn($connection, $alert->salesChannelId)) {
            return;
        }
        $listId = $this->settings->forConnection($alert->connectionId)->listId;

        $this->retrier->run($message, function () use ($alert, $listId): void {
            $client = $this->clients->forConnection($alert->connectionId);
            $contactId = $client->contacts()->sync(new ContactPayload($alert->email))->id;
            if ($listId !== null) {
                $client->contacts()->subscribeToList($contactId, $listId, ListStatus::Active);
            }
            $tagId = $this->tags->idFor($client->tags(), $alert->connectionId, $alert->type->tag());
            try {
                $client->contacts()->addTag($contactId, $tagId);
            } catch (ValidationException) {
                // the contact already has the tag
            }
        });
    }
}
