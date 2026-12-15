<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Api\Resource\Contact\ListStatus;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Contact\Field\MappedFieldValueContributor;
use Mvx\ActiveCampaign\Log\LogCategory;
use Mvx\ActiveCampaign\Sync\Engine\OperationRetrier;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Anonymises a contact (PUT contacts/{id} with the placeholder address, empty names, phone, mapped
 * fields and the fields of AnonymizedFieldSourceInterface (coupon codes), every known list
 * unsubscribed, the Shopware note deleted) and an e-commerce customer (same address,
 * acceptsMarketing off). Orders stay. A record that is already gone (404) counts as done.
 *
 * @todo sandbox: whether ActiveCampaign accepts the .invalid placeholder domain and a partial PUT of an
 *       e-commerce customer. A rejected placeholder (422) deletes the contact instead and logs it.
 */
#[AsMessageHandler]
final readonly class AnonymizeRemoteDataHandler
{
    public const DOMAIN = 'anonymized.invalid';

    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clientProvider,
        private OperationRetrier $retrier,
        private MappedFieldValueContributor $fields,
        private EmailHasher $hasher,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
        /** @var iterable<AnonymizedFieldSourceInterface> */
        #[AutowireIterator(AnonymizedFieldSourceInterface::TAG)]
        private iterable $fieldSources = [],
    ) {
    }

    public function __invoke(AnonymizeRemoteDataMessage $message): void
    {
        $connection = $this->resolver->get($message->connectionId, Context::createCLIContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection)) {
            return;
        }
        $email = $this->placeholder($message->seed);

        $this->retrier->run($message, function () use ($message, $email): void {
            $client = $this->clientProvider->forConnection($message->connectionId);
            if (is_numeric($message->contactId)) {
                $this->contact($client, $message, (int) $message->contactId, $email);
            }
            if (is_numeric($message->ecomCustomerId)) {
                try {
                    $client->rest()->put('ecomCustomers/' . (int) $message->ecomCustomerId, ['ecomCustomer' => ['email' => $email, 'acceptsMarketing' => '0']]);
                } catch (NotFoundException) {
                    // already deleted in ActiveCampaign
                }
            }
        });
    }

    /**
     * Mapped fields and the fields of AnonymizedFieldSourceInterface implementations (coupon fields).
     *
     * @return list<int>
     */
    public function fieldIds(string $connectionId): array
    {
        $ids = array_keys($this->fields->mappings($connectionId));
        foreach ($this->fieldSources as $source) {
            $ids = [...$ids, ...$source->fieldIds($connectionId)];
        }

        return array_values(array_unique($ids));
    }

    public function placeholder(string $seed): string
    {
        return 'erased-' . substr($this->hasher->hash($seed), 0, 16) . '@' . self::DOMAIN;
    }

    /**
     * @param list<int> $fieldIds mapped custom fields, blanked
     *
     * @return array{contact: array<string, mixed>}
     */
    public static function contactBody(string $email, array $fieldIds): array
    {
        $contact = ['email' => $email, 'firstName' => '', 'lastName' => '', 'phone' => ''];
        if ($fieldIds !== []) {
            sort($fieldIds);
            $contact['fieldValues'] = array_map(static fn (int $field): array => ['field' => (string) $field, 'value' => ''], $fieldIds);
        }

        return ['contact' => $contact];
    }

    private function contact(ActiveCampaignClient $client, AnonymizeRemoteDataMessage $message, int $contactId, string $email): void
    {
        try {
            $client->rest()->put('contacts/' . $contactId, self::contactBody($email, $this->fieldIds($message->connectionId)));
        } catch (NotFoundException) {
            return;
        } catch (ValidationException $error) {
            $this->logger->warning('ActiveCampaign rejected the anonymised contact; the contact was deleted instead', [
                'connectionId' => $message->connectionId,
                'category' => LogCategory::Privacy->value,
                'code' => 'anonymize_rejected',
                'error' => $error->getMessage(),
            ]);
            try {
                $client->contacts()->delete($contactId);
            } catch (NotFoundException) {
            }

            return;
        }

        foreach ($message->listIds as $listId) {
            if (is_numeric($listId)) {
                $client->contacts()->subscribeToList($contactId, (int) $listId, ListStatus::Unsubscribed);
            }
        }
        if (is_numeric($message->noteId)) {
            try {
                $client->rest()->delete('notes/' . (int) $message->noteId);
            } catch (NotFoundException) {
            }
        }
    }
}
