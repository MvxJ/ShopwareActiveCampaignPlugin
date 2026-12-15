<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Subscribe;

use Mvx\ActiveCampaign\Form\Submission\ConfirmToken;
use Mvx\ActiveCampaign\ProductAlert\Alert\AlertStatus;
use Mvx\ActiveCampaign\ProductAlert\Alert\ProductAlertStore;
use Mvx\ActiveCampaign\ProductAlert\Delivery\RegisterAlertMessage;
use Mvx\ActiveCampaign\ProductAlert\Detection\ProductAlertCheckMessage;
use Mvx\ActiveCampaign\ProductAlert\Settings\AlertSettingsProvider;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Symfony\Component\Clock\ClockInterface;

/**
 * Double opt-in of an alert: a valid token within seven days activates it once (new lifetime from
 * now) and queues its registration. A second click is answered like the first.
 */
final readonly class AlertConfirmer
{
    public function __construct(
        private ProductAlertStore $alerts,
        private AlertSettingsProvider $settings,
        private SyncDispatcher $dispatcher,
        private ClockInterface $clock,
    ) {
    }

    public function confirm(string $id, string $token): bool
    {
        $alert = $this->alerts->find(strtolower($id));
        if ($alert === null) {
            return false;
        }
        if (!ConfirmToken::matches($token, $alert->confirmHash)) {
            return false;
        }
        if ($alert->status !== AlertStatus::Pending) {
            return \in_array($alert->status, [AlertStatus::Active, AlertStatus::Notified], true);
        }
        $now = $this->clock->now();
        if ($alert->createdAt < $now->modify('-' . ConfirmToken::VALID_DAYS . ' days')) {
            return false;
        }

        $ttl = $this->settings->forConnection($alert->connectionId)->ttlDays;
        if ($this->alerts->confirm($alert->id, $now, $now->modify('+' . $ttl . ' days'))) {
            $this->dispatcher->dispatch(new RegisterAlertMessage($alert->connectionId, $alert->id));
            $this->dispatcher->dispatch(new ProductAlertCheckMessage([$alert->productId]));
        }

        return true;
    }
}
