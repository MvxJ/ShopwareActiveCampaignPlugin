<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Entity;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Shopware\Core\Checkout\Customer\CustomerDefinition;
use Shopware\Core\Content\Newsletter\Aggregate\NewsletterRecipient\NewsletterRecipientDefinition;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Field;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\WriteProtected;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Read model of activecampaign_remote_contact: what webhooks told about a contact in
 * ActiveCampaign (list statuses, tags, bounce). Written by Webhook\Inbound\RemoteContactStore only;
 * every field is write protected. Rule Builder conditions read it through
 * customer.activeCampaignRemoteContacts.
 */
final class RemoteContactDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'activecampaign_remote_contact';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return RemoteContactEntity::class;
    }

    public function getCollectionClass(): string
    {
        return RemoteContactCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection(array_map(self::protect(...), [
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('connection_id', 'connectionId', ConnectionDefinition::class))->addFlags(new Required()),
            (new StringField('remote_id', 'remoteId', 64))->addFlags(new Required()),
            new StringField('email', 'email'),
            new FkField('customer_id', 'customerId', CustomerDefinition::class),
            new FkField('newsletter_recipient_id', 'newsletterRecipientId', NewsletterRecipientDefinition::class),
            new JsonField('tags', 'tags'),
            new JsonField('list_statuses', 'listStatuses'),
            new StringField('bounce_type', 'bounceType', 16),
            new DateTimeField('bounced_at', 'bouncedAt'),
            new DateTimeField('last_event_at', 'lastEventAt'),
            new ManyToOneAssociationField('connection', 'connection_id', ConnectionDefinition::class, 'id', false),
            new ManyToOneAssociationField('customer', 'customer_id', CustomerDefinition::class, 'id', false),
        ]));
    }

    private static function protect(Field $field): Field
    {
        return $field->addFlags(new ApiAware(AdminApiSource::class), new WriteProtected(Context::SYSTEM_SCOPE));
    }
}
