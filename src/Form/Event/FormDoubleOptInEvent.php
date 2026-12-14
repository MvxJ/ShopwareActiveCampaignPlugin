<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Event;

use Mvx\ActiveCampaign\Migration\Migration1798156800AddFormDoubleOptInMail;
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
 * Flow event of a CMS form submit that needs the visitor's confirmation. The default flow (migration)
 * sends the mail template mvx_active_campaign_form_double_opt_in with the variables url, formTitle
 * and email.
 */
final class FormDoubleOptInEvent extends Event implements SalesChannelAware, MailAware, ScalarValuesAware, FlowEventAware
{
    public const EVENT_NAME = Migration1798156800AddFormDoubleOptInMail::EVENT_NAME;

    private ?MailRecipientStruct $mailRecipientStruct = null;

    public function __construct(
        private readonly Context $context,
        private readonly string $salesChannelId,
        private readonly string $email,
        private readonly string $url,
        private readonly string $formTitle,
        private readonly string $recipientName = '',
    ) {
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())
            ->add(FlowMailVariables::URL, new ScalarValueType(ScalarValueType::TYPE_STRING), [EventDataCollection::HIDDEN_FROM_WEBHOOK => true])
            ->add('formTitle', new ScalarValueType(ScalarValueType::TYPE_STRING))
            ->add('email', new ScalarValueType(ScalarValueType::TYPE_STRING));
    }

    public function getValues(): array
    {
        return [FlowMailVariables::URL => $this->url, 'formTitle' => $this->formTitle, 'email' => $this->email];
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
        return $this->mailRecipientStruct ??= new MailRecipientStruct([$this->email => $this->recipientName !== '' ? $this->recipientName : $this->email]);
    }

    public function getUrl(): string
    {
        return $this->url;
    }
}
