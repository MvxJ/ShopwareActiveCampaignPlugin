<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Subscribe;

use Mvx\ActiveCampaign\Migration\Migration1799193600AddProductAlerts;
use Shopware\Core\Content\Flow\Dispatching\Action\FlowMailVariables;
use Shopware\Core\Content\Flow\Dispatching\Aware\ScalarValuesAware;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\EventData\EventDataCollection;
use Shopware\Core\Framework\Event\EventData\MailRecipientStruct;
use Shopware\Core\Framework\Event\EventData\ScalarValueType;
use Shopware\Core\Framework\Event\FlowEventAware;
use Shopware\Core\Framework\Event\MailAware;
use Shopware\Core\Framework\Event\SalesChannelAware;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Flow event of a product alert that needs the person's confirmation. The default flow (migration)
 * sends the mail template mvx_active_campaign_product_alert_double_opt_in with the variables url,
 * productName, alertType and email.
 */
final class ProductAlertDoubleOptInEvent extends Event implements SalesChannelAware, MailAware, ScalarValuesAware, FlowEventAware
{
    public const EVENT_NAME = Migration1799193600AddProductAlerts::EVENT_NAME;

    private ?MailRecipientStruct $mailRecipientStruct = null;

    public function __construct(
        private readonly Context $context,
        private readonly string $salesChannelId,
        private readonly string $email,
        private readonly string $url,
        private readonly string $productName,
        private readonly string $alertType,
    ) {
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())
            ->add(FlowMailVariables::URL, new ScalarValueType(ScalarValueType::TYPE_STRING), [EventDataCollection::HIDDEN_FROM_WEBHOOK => true])
            ->add('productName', new ScalarValueType(ScalarValueType::TYPE_STRING))
            ->add('alertType', new ScalarValueType(ScalarValueType::TYPE_STRING))
            ->add('email', new ScalarValueType(ScalarValueType::TYPE_STRING));
    }

    public function getValues(): array
    {
        return [FlowMailVariables::URL => $this->url, 'productName' => $this->productName, 'alertType' => $this->alertType, 'email' => $this->email];
    }

    public function getName(): string
    {
        return self::EVENT_NAME;
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getSalesChannelId(): string
    {
        return $this->salesChannelId;
    }

    public function getMailStruct(): MailRecipientStruct
    {
        return $this->mailRecipientStruct ??= new MailRecipientStruct([$this->email => $this->email]);
    }

    public function getUrl(): string
    {
        return $this->url;
    }
}
