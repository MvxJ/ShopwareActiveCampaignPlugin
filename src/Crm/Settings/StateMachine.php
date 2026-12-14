<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Settings;

/**
 * Order state machines a stage rule can test.
 */
enum StateMachine: string
{
    case Order = 'order';
    case Payment = 'payment';
    case Delivery = 'delivery';

    public function technicalName(): string
    {
        return match ($this) {
            self::Order => 'order.state',
            self::Payment => 'order_transaction.state',
            self::Delivery => 'order_delivery.state',
        };
    }
}
