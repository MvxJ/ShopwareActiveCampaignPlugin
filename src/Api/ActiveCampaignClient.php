<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api;

use Mvx\ActiveCampaign\Api\GraphQl\EcomGraphQlClient;
use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Resource\Account\AccountClient;
use Mvx\ActiveCampaign\Api\Resource\BulkImport\BulkImportClient;
use Mvx\ActiveCampaign\Api\Resource\Contact\ContactClient;
use Mvx\ActiveCampaign\Api\Resource\ContactAutomation\ContactAutomationClient;
use Mvx\ActiveCampaign\Api\Resource\Crud\CrudResource;
use Mvx\ActiveCampaign\Api\Resource\Crud\CrudResourceType;
use Mvx\ActiveCampaign\Api\Resource\CustomObject\CustomObjectClient;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomConnectionClient;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomCustomerClient;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomOrderClient;
use Mvx\ActiveCampaign\Api\Resource\Field\FieldClient;
use Mvx\ActiveCampaign\Api\Resource\FieldValue\FieldValueClient;
use Mvx\ActiveCampaign\Api\Resource\MailingList\MailingListClient;
use Mvx\ActiveCampaign\Api\Resource\Tag\TagClient;
use Mvx\ActiveCampaign\Api\Resource\Tracking\TrackingSetupClient;
use Mvx\ActiveCampaign\Api\Resource\User\UserClient;
use Mvx\ActiveCampaign\Api\Resource\Webhook\WebhookClient;

/**
 * Entry point for one ActiveCampaign account. Create it with ActiveCampaignClientFactory.
 */
final readonly class ActiveCampaignClient
{
    public function __construct(
        private RestClient $rest,
    ) {
    }

    public function contacts(): ContactClient
    {
        return new ContactClient($this->rest);
    }

    public function contactAutomations(): ContactAutomationClient
    {
        return new ContactAutomationClient($this->rest);
    }

    public function lists(): MailingListClient
    {
        return new MailingListClient($this->rest);
    }

    public function tags(): TagClient
    {
        return new TagClient($this->rest);
    }

    public function fields(): FieldClient
    {
        return new FieldClient($this->rest);
    }

    public function fieldValues(): FieldValueClient
    {
        return new FieldValueClient($this->rest);
    }

    public function ecomConnections(): EcomConnectionClient
    {
        return new EcomConnectionClient($this->rest);
    }

    public function ecomCustomers(): EcomCustomerClient
    {
        return new EcomCustomerClient($this->rest);
    }

    public function ecomOrders(): EcomOrderClient
    {
        return new EcomOrderClient($this->rest);
    }

    public function bulkImport(): BulkImportClient
    {
        return new BulkImportClient($this->rest);
    }

    public function webhooks(): WebhookClient
    {
        return new WebhookClient($this->rest);
    }

    public function customObjects(): CustomObjectClient
    {
        return new CustomObjectClient($this->rest);
    }

    public function users(): UserClient
    {
        return new UserClient($this->rest);
    }

    /**
     * The ActiveCampaign account itself; CRM accounts are crmAccounts().
     */
    public function account(): AccountClient
    {
        return new AccountClient($this->rest);
    }

    public function resource(CrudResourceType $type): CrudResource
    {
        return new CrudResource($this->rest, $type);
    }

    public function deals(): CrudResource
    {
        return $this->resource(CrudResourceType::Deals);
    }

    public function pipelines(): CrudResource
    {
        return $this->resource(CrudResourceType::Pipelines);
    }

    public function stages(): CrudResource
    {
        return $this->resource(CrudResourceType::Stages);
    }

    public function crmAccounts(): CrudResource
    {
        return $this->resource(CrudResourceType::Accounts);
    }

    public function notes(): CrudResource
    {
        return $this->resource(CrudResourceType::Notes);
    }

    public function tasks(): CrudResource
    {
        return $this->resource(CrudResourceType::Tasks);
    }

    public function accountContacts(): CrudResource
    {
        return $this->resource(CrudResourceType::AccountContacts);
    }

    public function taskTypes(): CrudResource
    {
        return $this->resource(CrudResourceType::TaskTypes);
    }

    public function dealFields(): CrudResource
    {
        return $this->resource(CrudResourceType::DealFields);
    }

    public function accountFields(): CrudResource
    {
        return $this->resource(CrudResourceType::AccountFields);
    }

    public function automations(): CrudResource
    {
        return $this->resource(CrudResourceType::Automations);
    }

    public function forms(): CrudResource
    {
        return $this->resource(CrudResourceType::Forms);
    }

    public function campaigns(): CrudResource
    {
        return $this->resource(CrudResourceType::Campaigns);
    }

    public function segments(): CrudResource
    {
        return $this->resource(CrudResourceType::Segments);
    }

    public function scores(): CrudResource
    {
        return $this->resource(CrudResourceType::Scores);
    }

    public function goals(): CrudResource
    {
        return $this->resource(CrudResourceType::Goals);
    }

    public function conversions(): CrudResource
    {
        return $this->resource(CrudResourceType::Conversions);
    }

    public function tracking(): TrackingSetupClient
    {
        return new TrackingSetupClient($this->rest);
    }

    public function graphQl(): EcomGraphQlClient
    {
        return new EcomGraphQlClient($this->rest);
    }

    /**
     * Raw REST access for endpoints without a typed client.
     */
    public function rest(): RestClient
    {
        return $this->rest;
    }
}
