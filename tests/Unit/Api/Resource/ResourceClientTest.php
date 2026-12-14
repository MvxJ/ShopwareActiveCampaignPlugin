<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Api\Resource;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\ClientErrorException;
use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Api\Exception\ServerErrorException;
use Mvx\ActiveCampaign\Api\Resource\Account\AccountClient;
use Mvx\ActiveCampaign\Api\Resource\Account\AccountInfo;
use Mvx\ActiveCampaign\Api\Resource\BulkImport\BulkContact;
use Mvx\ActiveCampaign\Api\Resource\BulkImport\BulkImportClient;
use Mvx\ActiveCampaign\Api\Resource\BulkImport\BulkImportInfo;
use Mvx\ActiveCampaign\Api\Resource\BulkImport\BulkImportResult;
use Mvx\ActiveCampaign\Api\Resource\Contact\Contact;
use Mvx\ActiveCampaign\Api\Resource\Contact\ContactClient;
use Mvx\ActiveCampaign\Api\Resource\Contact\ContactPayload;
use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Api\Resource\CustomObject\CustomObjectClient;
use Mvx\ActiveCampaign\Api\Resource\CustomObject\CustomObjectSchema;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomConnection;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomConnectionClient;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomConnectionPayload;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomCustomer;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomCustomerClient;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomCustomerPayload;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomOrder;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomOrderClient;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomOrderPayload;
use Mvx\ActiveCampaign\Api\Resource\Ecom\EcomOrderProduct;
use Mvx\ActiveCampaign\Api\Resource\Field\Field;
use Mvx\ActiveCampaign\Api\Resource\Field\FieldClient;
use Mvx\ActiveCampaign\Api\Resource\Field\FieldDefinition;
use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Api\Resource\FieldValue\FieldValue;
use Mvx\ActiveCampaign\Api\Resource\FieldValue\FieldValueClient;
use Mvx\ActiveCampaign\Api\Resource\MailingList\MailingList;
use Mvx\ActiveCampaign\Api\Resource\MailingList\MailingListClient;
use Mvx\ActiveCampaign\Api\Resource\Tag\Tag;
use Mvx\ActiveCampaign\Api\Resource\Tag\TagClient;
use Mvx\ActiveCampaign\Api\Resource\User\User;
use Mvx\ActiveCampaign\Api\Resource\User\UserClient;
use Mvx\ActiveCampaign\Api\Resource\Webhook\Webhook;
use Mvx\ActiveCampaign\Api\Resource\Webhook\WebhookClient;
use Mvx\ActiveCampaign\Api\Resource\Webhook\WebhookPayload;
use Mvx\ActiveCampaign\Tests\Unit\Api\ApiTestEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every operation of every typed resource client: success mapping, 4xx, 429 and 5xx.
 */
#[CoversClass(ActiveCampaignClient::class)]
#[CoversClass(AccountClient::class)]
#[CoversClass(AccountInfo::class)]
#[CoversClass(BulkImportClient::class)]
#[CoversClass(BulkImportInfo::class)]
#[CoversClass(BulkContact::class)]
#[CoversClass(ContactClient::class)]
#[CoversClass(Contact::class)]
#[CoversClass(ContactPayload::class)]
#[CoversClass(CustomObjectClient::class)]
#[CoversClass(CustomObjectSchema::class)]
#[CoversClass(EcomConnectionClient::class)]
#[CoversClass(EcomConnection::class)]
#[CoversClass(EcomCustomerClient::class)]
#[CoversClass(EcomCustomer::class)]
#[CoversClass(EcomOrderClient::class)]
#[CoversClass(EcomOrder::class)]
#[CoversClass(EcomOrderPayload::class)]
#[CoversClass(FieldClient::class)]
#[CoversClass(Field::class)]
#[CoversClass(FieldDefinition::class)]
#[CoversClass(FieldValueClient::class)]
#[CoversClass(FieldValue::class)]
#[CoversClass(MailingListClient::class)]
#[CoversClass(MailingList::class)]
#[CoversClass(TagClient::class)]
#[CoversClass(Tag::class)]
#[CoversClass(UserClient::class)]
#[CoversClass(User::class)]
#[CoversClass(WebhookClient::class)]
#[CoversClass(Webhook::class)]
final class ResourceClientTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(ActiveCampaignClient): mixed, array<mixed>, string, string, \Closure(mixed, ?array<mixed>): void}>
     */
    public static function operations(): iterable
    {
        $contact = ApiTestEnvironment::fixture('contact');
        $payload = new ContactPayload('john.doe@example.com', 'John', fieldValues: [3 => 'gold']);

        yield 'contacts.sync' => [
            static fn (ActiveCampaignClient $c) => $c->contacts()->sync($payload),
            $contact, 'POST', '/api/3/contact/sync',
            static function (mixed $result, ?array $body): void {
                static::assertInstanceOf(Contact::class, $result);
                static::assertSame(42, $result->id);
                static::assertSame('john.doe@example.com', $result->email);
                static::assertSame(['contact' => ['email' => 'john.doe@example.com', 'firstName' => 'John', 'fieldValues' => [['field' => '3', 'value' => 'gold']]]], $body);
            },
        ];
        yield 'contacts.create' => [static fn (ActiveCampaignClient $c) => $c->contacts()->create($payload), $contact, 'POST', '/api/3/contacts', self::isContact(...)];
        yield 'contacts.get' => [static fn (ActiveCampaignClient $c) => $c->contacts()->get(42), $contact, 'GET', '/api/3/contacts/42', self::isContact(...)];
        yield 'contacts.findByEmail' => [
            static fn (ActiveCampaignClient $c) => $c->contacts()->findByEmail('john.doe@example.com'),
            ['contacts' => [$contact['contact']], 'meta' => ['total' => '1']], 'GET', '/api/3/contacts?email=john.doe@example.com&limit=1', self::isContact(...),
        ];
        yield 'contacts.update' => [
            static fn (ActiveCampaignClient $c) => $c->contacts()->update(42, new ContactPayload('john.doe@example.com', lastName: 'Smith')),
            $contact, 'PUT', '/api/3/contacts/42',
            static function (mixed $result, ?array $body): void {
                static::assertInstanceOf(Contact::class, $result);
                // null properties are not sent, so the update does not clear them
                static::assertSame(['contact' => ['email' => 'john.doe@example.com', 'lastName' => 'Smith']], $body);
            },
        ];
        yield 'contacts.delete' => [static fn (ActiveCampaignClient $c) => $c->contacts()->delete(42), [], 'DELETE', '/api/3/contacts/42', self::returnsNothing(...)];
        yield 'contacts.list' => [
            static fn (ActiveCampaignClient $c) => $c->contacts()->list()->items[1]->id,
            ApiTestEnvironment::fixture('contacts_page'), 'GET', '/api/3/contacts?limit=100&offset=0',
            static fn (mixed $result) => static::assertSame(2, $result),
        ];
        yield 'contacts.subscribeToList' => [
            static fn (ActiveCampaignClient $c) => $c->contacts()->subscribeToList(42, 3, ListStatus::Unsubscribed),
            ['contactList' => ['id' => '9', 'list' => '3', 'contact' => '42', 'status' => '2']], 'POST', '/api/3/contactLists',
            static function (mixed $result, ?array $body): void {
                static::assertSame(9, $result);
                static::assertSame(['contactList' => ['list' => 3, 'contact' => 42, 'status' => 2]], $body);
            },
        ];
        yield 'contacts.addTag' => [
            static fn (ActiveCampaignClient $c) => $c->contacts()->addTag(42, 5),
            ['contactTag' => ['id' => '11', 'contact' => '42', 'tag' => '5']], 'POST', '/api/3/contactTags',
            static fn (mixed $result) => static::assertSame(11, $result),
        ];
        yield 'contacts.removeTag' => [static fn (ActiveCampaignClient $c) => $c->contacts()->removeTag(11), [], 'DELETE', '/api/3/contactTags/11', self::returnsNothing(...)];
        yield 'contacts.tagsOf' => [
            static fn (ActiveCampaignClient $c) => $c->contacts()->tagsOf(42),
            ['contactTags' => [['id' => '11', 'contact' => '42', 'tag' => '5']]], 'GET', '/api/3/contacts/42/contactTags',
            static fn (mixed $result) => static::assertSame([11 => 5], $result),
        ];

        $list = ['list' => ['id' => '3', 'name' => 'Newsletter', 'stringid' => 'newsletter']];
        $isList = static fn (mixed $result) => static::assertSame('newsletter', $result instanceof MailingList ? $result->stringId : null);
        yield 'lists.get' => [static fn (ActiveCampaignClient $c) => $c->lists()->get(3), $list, 'GET', '/api/3/lists/3', $isList];
        yield 'lists.create' => [static fn (ActiveCampaignClient $c) => $c->lists()->create('Newsletter', 'newsletter', 'https://shop.example', 'You subscribed in our shop'), $list, 'POST', '/api/3/lists', $isList];
        yield 'lists.delete' => [static fn (ActiveCampaignClient $c) => $c->lists()->delete(3), [], 'DELETE', '/api/3/lists/3', self::returnsNothing(...)];
        yield 'lists.list' => [
            static fn (ActiveCampaignClient $c) => iterator_to_array($c->lists()->iterate(), false)[0]->name,
            ['lists' => [$list['list']], 'meta' => ['total' => '1']], 'GET', '/api/3/lists?limit=100&offset=0',
            static fn (mixed $result) => static::assertSame('Newsletter', $result),
        ];

        $tag = ['tag' => ['id' => '5', 'tag' => 'VIP', 'tagType' => 'contact', 'description' => null]];
        $isTag = static fn (mixed $result) => static::assertSame('VIP', $result instanceof Tag ? $result->name : null);
        yield 'tags.get' => [static fn (ActiveCampaignClient $c) => $c->tags()->get(5), $tag, 'GET', '/api/3/tags/5', $isTag];
        yield 'tags.findByName' => [
            static fn (ActiveCampaignClient $c) => $c->tags()->findByName('vip'),
            ['tags' => [['id' => '4', 'tag' => 'VIP customers'], $tag['tag']]], 'GET', '/api/3/tags?search=vip&limit=100', $isTag,
        ];
        yield 'tags.create' => [static fn (ActiveCampaignClient $c) => $c->tags()->create('VIP'), $tag, 'POST', '/api/3/tags', $isTag];
        yield 'tags.list' => [
            static fn (ActiveCampaignClient $c) => $c->tags()->list()->total,
            ['tags' => [$tag['tag']], 'meta' => ['total' => '1']], 'GET', '/api/3/tags?limit=100&offset=0',
            static fn (mixed $result) => static::assertSame(1, $result),
        ];

        $field = ['field' => ['id' => '3', 'title' => 'Loyalty', 'type' => 'dropdown', 'perstag' => 'LOYALTY']];
        $isField = static fn (mixed $result) => static::assertSame(FieldType::Dropdown, $result instanceof Field ? $result->type : null);
        yield 'fields.all' => [
            static fn (ActiveCampaignClient $c) => $c->fields()->all()[0]->personalizationTag,
            ['fields' => [$field['field']], 'meta' => ['total' => '1']], 'GET', '/api/3/fields?limit=100&offset=0',
            static fn (mixed $result) => static::assertSame('LOYALTY', $result),
        ];
        yield 'fields.get' => [static fn (ActiveCampaignClient $c) => $c->fields()->get(3), $field, 'GET', '/api/3/fields/3', $isField];
        yield 'fields.create' => [
            static fn (ActiveCampaignClient $c) => $c->fields()->create(new FieldDefinition('Loyalty', FieldType::Dropdown, 'LOYALTY')),
            $field, 'POST', '/api/3/fields',
            static function (mixed $result, ?array $body) use ($isField): void {
                $isField($result);
                static::assertSame(['field' => ['title' => 'Loyalty', 'type' => 'dropdown', 'isrequired' => 0, 'visible' => 1, 'perstag' => 'LOYALTY']], $body);
            },
        ];
        yield 'fields.addOptions' => [
            static fn (ActiveCampaignClient $c) => $c->fields()->addOptions(3, ['gold' => 'Gold']),
            ['fieldOptions' => []], 'POST', '/api/3/fieldOption/bulk',
            static fn (mixed $result, ?array $body) => static::assertSame(['fieldOptions' => [['field' => '3', 'label' => 'Gold', 'value' => 'gold']]], $body),
        ];
        yield 'fields.relateToList' => [
            static fn (ActiveCampaignClient $c) => $c->fields()->relateToList(3),
            ['fieldRel' => ['id' => '1']], 'POST', '/api/3/fieldRels',
            static fn (mixed $result, ?array $body) => static::assertSame(['fieldRel' => ['field' => 3, 'relid' => 0]], $body),
        ];

        $fieldValue = ['fieldValue' => ['id' => '8', 'contact' => '42', 'field' => '3', 'value' => 'gold']];
        $isFieldValue = static fn (mixed $result) => static::assertSame('gold', $result instanceof FieldValue ? $result->value : null);
        yield 'fieldValues.set' => [static fn (ActiveCampaignClient $c) => $c->fieldValues()->set(42, 3, 'gold'), $fieldValue, 'POST', '/api/3/fieldValues', $isFieldValue];
        yield 'fieldValues.update' => [static fn (ActiveCampaignClient $c) => $c->fieldValues()->update(8, 42, 3, 'gold'), $fieldValue, 'PUT', '/api/3/fieldValues/8', $isFieldValue];
        yield 'fieldValues.ofContact' => [
            static fn (ActiveCampaignClient $c) => $c->fieldValues()->ofContact(42)[0]->fieldId,
            ['fieldValues' => [$fieldValue['fieldValue']]], 'GET', '/api/3/contacts/42/fieldValues',
            static fn (mixed $result) => static::assertSame(3, $result),
        ];

        $connection = ['connection' => ['id' => '2', 'service' => 'shopware', 'externalid' => 'shop-1', 'name' => 'Shop', 'status' => '1', 'syncStatus' => '0']];
        $connectionPayload = new EcomConnectionPayload('shopware', 'shop-1', 'Shop', 'https://shop.example/logo.png', 'https://shop.example');
        $isConnection = static fn (mixed $result) => static::assertSame('shop-1', $result instanceof EcomConnection ? $result->externalId : null);
        yield 'ecomConnections.create' => [static fn (ActiveCampaignClient $c) => $c->ecomConnections()->create($connectionPayload), $connection, 'POST', '/api/3/connections', $isConnection];
        yield 'ecomConnections.get' => [static fn (ActiveCampaignClient $c) => $c->ecomConnections()->get(2), $connection, 'GET', '/api/3/connections/2', $isConnection];
        yield 'ecomConnections.update' => [static fn (ActiveCampaignClient $c) => $c->ecomConnections()->update(2, $connectionPayload), $connection, 'PUT', '/api/3/connections/2', $isConnection];
        yield 'ecomConnections.findByExternalId' => [
            static fn (ActiveCampaignClient $c) => $c->ecomConnections()->findByExternalId('shopware', 'shop-1'),
            ['connections' => [$connection['connection']], 'meta' => ['total' => '1']],
            'GET', '/api/3/connections?limit=1&offset=0&filters[service]=shopware&filters[externalid]=shop-1', $isConnection,
        ];

        $customer = ['ecomCustomer' => ['id' => '6', 'connectionid' => '2', 'externalid' => 'c-1', 'email' => 'john.doe@example.com', 'acceptsMarketing' => '1']];
        $isCustomer = static fn (mixed $result) => static::assertTrue($result instanceof EcomCustomer && $result->acceptsMarketing);
        yield 'ecomCustomers.create' => [static fn (ActiveCampaignClient $c) => $c->ecomCustomers()->create(new EcomCustomerPayload(2, 'c-1', 'john.doe@example.com', true)), $customer, 'POST', '/api/3/ecomCustomers', $isCustomer];
        yield 'ecomCustomers.update' => [static fn (ActiveCampaignClient $c) => $c->ecomCustomers()->update(6, new EcomCustomerPayload(2, 'c-1', 'john.doe@example.com', true)), $customer, 'PUT', '/api/3/ecomCustomers/6', $isCustomer];
        yield 'ecomCustomers.findByExternalId' => [
            static fn (ActiveCampaignClient $c) => $c->ecomCustomers()->findByExternalId(2, 'c-1'),
            ['ecomCustomers' => [$customer['ecomCustomer']], 'meta' => ['total' => '1']],
            'GET', '/api/3/ecomCustomers?limit=1&offset=0&filters[connectionid]=2&filters[externalid]=c-1', $isCustomer,
        ];

        $order = ['ecomOrder' => ['id' => '77', 'externalid' => 'o-1', 'connectionid' => '2', 'customerid' => '6', 'email' => 'john.doe@example.com', 'totalPrice' => 1999, 'currency' => 'EUR']];
        $orderPayload = new EcomOrderPayload(2, 6, 'john.doe@example.com', 1999, 'EUR', new \DateTimeImmutable('2026-12-14T10:00:00+00:00'), [new EcomOrderProduct('p-1', 'Shirt', 1999, 1, 'SKU-1')], externalId: 'o-1');
        $isOrder = static fn (mixed $result) => static::assertSame(1999, $result instanceof EcomOrder ? $result->totalPrice : null);
        yield 'ecomOrders.create' => [
            static fn (ActiveCampaignClient $c) => $c->ecomOrders()->create($orderPayload),
            $order, 'POST', '/api/3/ecomOrders',
            static function (mixed $result, ?array $body) use ($isOrder): void {
                $isOrder($result);
                static::assertSame([
                    'externalid' => 'o-1',
                    'source' => 1,
                    'email' => 'john.doe@example.com',
                    'orderProducts' => [['externalid' => 'p-1', 'name' => 'Shirt', 'price' => 1999, 'quantity' => 1, 'sku' => 'SKU-1']],
                    'externalCreatedDate' => '2026-12-14T10:00:00+00:00',
                    'totalPrice' => 1999,
                    'currency' => 'EUR',
                    'connectionid' => 2,
                    'customerid' => 6,
                ], $body['ecomOrder'] ?? null);
            },
        ];
        yield 'ecomOrders.get' => [static fn (ActiveCampaignClient $c) => $c->ecomOrders()->get(77), $order, 'GET', '/api/3/ecomOrders/77', $isOrder];
        yield 'ecomOrders.update' => [static fn (ActiveCampaignClient $c) => $c->ecomOrders()->update(77, $orderPayload), $order, 'PUT', '/api/3/ecomOrders/77', $isOrder];
        yield 'ecomOrders.findByExternalId' => [
            static fn (ActiveCampaignClient $c) => $c->ecomOrders()->findByExternalId(2, 'o-1'),
            ['ecomOrders' => [$order['ecomOrder']], 'meta' => ['total' => '1']],
            'GET', '/api/3/ecomOrders?limit=1&offset=0&filters[connectionid]=2&filters[externalid]=o-1', $isOrder,
        ];

        yield 'bulkImport.import' => [
            static fn (ActiveCampaignClient $c) => $c->bulkImport()->import([new BulkContact('a@example.com', 'A', tags: ['VIP'], subscribe: [3]), new BulkContact('b@example.com')]),
            ApiTestEnvironment::fixture('bulk_import'), 'POST', '/api/3/import/bulk_import',
            static function (mixed $result, ?array $body): void {
                static::assertInstanceOf(BulkImportResult::class, $result);
                static::assertSame(2, $result->queuedContacts);
                static::assertSame(['contacts' => [
                    ['email' => 'a@example.com', 'first_name' => 'A', 'tags' => ['VIP'], 'subscribe' => [['listid' => 3]]],
                    ['email' => 'b@example.com'],
                ]], $body);
            },
        ];
        yield 'bulkImport.info' => [
            static fn (ActiveCampaignClient $c) => $c->bulkImport()->info('batch-1'),
            ['status' => 'completed', 'success' => ['a@example.com']], 'GET', '/api/3/import/info?batchId=batch-1',
            static fn (mixed $result) => static::assertSame('completed', $result instanceof BulkImportInfo ? $result->status : null),
        ];

        $webhook = ['webhook' => ['id' => '4', 'name' => 'Shop', 'url' => 'https://shop.example/hook', 'events' => ['subscribe'], 'sources' => ['public', 'admin'], 'listid' => '0']];
        $webhookPayload = new WebhookPayload('Shop', 'https://shop.example/hook', ['subscribe'], ['public', 'admin']);
        $isWebhook = static fn (mixed $result) => static::assertSame(['public', 'admin'], $result instanceof Webhook ? $result->sources : null);
        yield 'webhooks.create' => [static fn (ActiveCampaignClient $c) => $c->webhooks()->create($webhookPayload), $webhook, 'POST', '/api/3/webhooks', $isWebhook];
        yield 'webhooks.get' => [static fn (ActiveCampaignClient $c) => $c->webhooks()->get(4), $webhook, 'GET', '/api/3/webhooks/4', $isWebhook];
        yield 'webhooks.update' => [static fn (ActiveCampaignClient $c) => $c->webhooks()->update(4, $webhookPayload), $webhook, 'PUT', '/api/3/webhooks/4', $isWebhook];
        yield 'webhooks.delete' => [static fn (ActiveCampaignClient $c) => $c->webhooks()->delete(4), [], 'DELETE', '/api/3/webhooks/4', self::returnsNothing(...)];
        yield 'webhooks.list' => [
            static fn (ActiveCampaignClient $c) => $c->webhooks()->list()->items[0]->id,
            ['webhooks' => [$webhook['webhook']], 'meta' => ['total' => '1']], 'GET', '/api/3/webhooks?limit=100&offset=0',
            static fn (mixed $result) => static::assertSame(4, $result),
        ];
        yield 'webhooks.events' => [
            static fn (ActiveCampaignClient $c) => $c->webhooks()->events(),
            ['webhookEvents' => ['subscribe', 'unsubscribe']], 'GET', '/api/3/webhook/events',
            static fn (mixed $result) => static::assertSame(['subscribe', 'unsubscribe'], $result),
        ];

        $schema = ['id' => 'a1b2', 'slug' => 'subscription', 'labels' => ['singular' => 'Subscription', 'plural' => 'Subscriptions']];
        yield 'customObjects.listSchemas' => [
            static fn (ActiveCampaignClient $c) => $c->customObjects()->listSchemas()->items[0]->pluralLabel,
            ['schemas' => [$schema], 'meta' => ['total' => 1]], 'GET', '/api/3/customObjects/schemas?limit=100&offset=0',
            static fn (mixed $result) => static::assertSame('Subscriptions', $result),
        ];
        yield 'customObjects.getSchema' => [
            static fn (ActiveCampaignClient $c) => $c->customObjects()->getSchema('a1b2'),
            ['schema' => $schema], 'GET', '/api/3/customObjects/schemas/a1b2?showFields=all',
            static fn (mixed $result) => static::assertSame('subscription', $result instanceof CustomObjectSchema ? $result->slug : null),
        ];

        yield 'customObjects.createSchema' => [
            static fn (ActiveCampaignClient $c) => $c->customObjects()->createSchema(['slug' => 'subscription']),
            ['schema' => $schema], 'POST', '/api/3/customObjects/schemas',
            static function (mixed $result, ?array $body): void {
                static::assertSame('a1b2', $result instanceof CustomObjectSchema ? $result->id : null);
                static::assertSame(['schema' => ['slug' => 'subscription']], $body);
            },
        ];

        yield 'customObjects.updateSchema' => [
            static fn (ActiveCampaignClient $c) => $c->customObjects()->updateSchema('a1b2', ['slug' => 'subscription', 'fields' => []]),
            ['schema' => $schema], 'PUT', '/api/3/customObjects/schemas/a1b2',
            static fn (mixed $result, ?array $body) => static::assertSame(['schema' => ['slug' => 'subscription', 'fields' => []]], $body),
        ];

        yield 'customObjects.upsertRecord' => [
            static fn (ActiveCampaignClient $c) => $c->customObjects()->upsertRecord('a1b2', 'ext-1', [['id' => 'title', 'value' => 'Nice']], ['primary-contact' => ['12']]),
            ['record' => ['id' => 'r-9']], 'POST', '/api/3/customObjects/records/a1b2',
            static function (mixed $result, ?array $body): void {
                static::assertSame('r-9', $result);
                static::assertSame(['record' => ['externalId' => 'ext-1', 'fields' => [['id' => 'title', 'value' => 'Nice']], 'relationships' => ['primary-contact' => ['12']]]], $body);
            },
        ];

        yield 'customObjects.deleteRecordByExternalId' => [
            static fn (ActiveCampaignClient $c) => $c->customObjects()->deleteRecordByExternalId('a1b2', 'ext-1'),
            [], 'DELETE', '/api/3/customObjects/records/a1b2/external/ext-1',
            self::returnsNothing(...),
        ];

        yield 'users.me' => [
            static fn (ActiveCampaignClient $c) => $c->users()->me(),
            ApiTestEnvironment::fixture('users_me'), 'GET', '/api/3/users/me',
            static fn (mixed $result) => static::assertSame('anna.admin@example.com', $result instanceof User ? $result->email : null),
        ];
        yield 'users.list' => [
            static fn (ActiveCampaignClient $c) => $c->users()->list()->items[0]->username,
            ['users' => [ApiTestEnvironment::fixture('users_me')['user']], 'meta' => ['total' => '1']], 'GET', '/api/3/users?limit=100&offset=0',
            static fn (mixed $result) => static::assertSame('admin', $result),
        ];
        yield 'account.info' => [
            static fn (ActiveCampaignClient $c) => $c->account()->info(),
            ApiTestEnvironment::fixture('settings_account'), 'GET', '/api/3/settings/account',
            static function (mixed $result): void {
                static::assertInstanceOf(AccountInfo::class, $result);
                static::assertSame('Example Shop GmbH', $result->name);
                static::assertSame('example.activehosted.com', $result->accountUrl);
                static::assertSame(1000, $result->subscriberLimit);
                static::assertFalse($result->trial);
            },
        ];
    }

    /**
     * @param \Closure(ActiveCampaignClient): mixed $call
     * @param array<mixed> $responseBody
     * @param \Closure(mixed, ?array<mixed>): void $assert
     */
    #[DataProvider('operations')]
    public function testSuccess(\Closure $call, array $responseBody, string $method, string $pathAndQuery, \Closure $assert): void
    {
        $env = new ApiTestEnvironment();
        $env->always(ApiTestEnvironment::json($responseBody, $method === 'POST' ? 201 : 200));

        $result = $call($env->client());

        static::assertCount(1, $env->requests);
        static::assertSame($method, $env->requests[0]['method']);
        static::assertSame(ApiTestEnvironment::URL . $pathAndQuery, $env->requests[0]['url']);
        $assert($result, $env->requestBody());
    }

    /**
     * @param \Closure(ActiveCampaignClient): mixed $call
     */
    #[DataProvider('operations')]
    public function testClientError(\Closure $call): void
    {
        $env = new ApiTestEnvironment();
        $env->always(ApiTestEnvironment::json(['errors' => [['title' => 'Field is invalid']]], 400));

        try {
            $call($env->client());
            static::fail('Expected ClientErrorException');
        } catch (ClientErrorException $e) {
            static::assertFalse($e->isRetryable());
            static::assertSame(['Field is invalid'], $e->getErrorTitles());
        }

        static::assertCount(1, $env->requests, 'Client errors must not be retried');
    }

    /**
     * @param \Closure(ActiveCampaignClient): mixed $call
     */
    #[DataProvider('operations')]
    public function testRateLimited(\Closure $call): void
    {
        $env = new ApiTestEnvironment();
        $env->always(ApiTestEnvironment::json('', 429, ['Retry-After' => '60']));

        try {
            $call($env->client());
            static::fail('Expected RateLimitedException');
        } catch (RateLimitedException $e) {
            static::assertTrue($e->isRetryable());
            static::assertSame(60, $e->retryAfterSeconds());
        }
    }

    /**
     * @param \Closure(ActiveCampaignClient): mixed $call
     */
    #[DataProvider('operations')]
    public function testServerError(\Closure $call): void
    {
        $env = new ApiTestEnvironment();
        $env->always(ApiTestEnvironment::json('<html>Service Unavailable</html>', 503));

        try {
            $call($env->client());
            static::fail('Expected ServerErrorException');
        } catch (ServerErrorException $e) {
            static::assertTrue($e->isRetryable());
            static::assertSame(503, $e->getStatusCode());
        }
    }

    public function testFindByEmailReturnsNullWhenMissing(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(ApiTestEnvironment::json(['contacts' => [], 'meta' => ['total' => '0']]));

        static::assertNull($env->client()->contacts()->findByEmail('nobody@example.com'));
    }

    public function testTagFindOrCreateCreatesMissingTag(): void
    {
        $env = new ApiTestEnvironment();
        $env->queue(
            ApiTestEnvironment::json(['tags' => [['id' => '4', 'tag' => 'VIP customers']]]),
            ApiTestEnvironment::json(['tag' => ['id' => '5', 'tag' => 'VIP', 'tagType' => 'contact']], 201),
        );

        static::assertSame(5, $env->client()->tags()->findOrCreate('VIP')->id);
        static::assertSame(['tag' => ['tag' => 'VIP', 'tagType' => 'contact']], $env->requestBody(1));
    }

    private static function isContact(mixed $result): void
    {
        static::assertInstanceOf(Contact::class, $result);
        static::assertSame(42, $result->id);
        static::assertSame('+48 600 123 456', $result->phone);
    }

    private static function returnsNothing(mixed $result): void
    {
        static::assertNull($result);
    }
}
