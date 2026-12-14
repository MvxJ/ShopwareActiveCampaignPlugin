<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\MailingList;

use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\Page;
use Mvx\ActiveCampaign\Api\Query\Paginator;

/**
 * Lists (/lists). The directory is not called "List" because that is a PHP keyword.
 */
final readonly class MailingListClient
{
    public function __construct(
        private RestClient $rest,
    ) {
    }

    public function get(int $id): MailingList
    {
        return MailingList::fromArray($this->rest->get('lists/' . $id)->json()->requiredObject('list')->raw());
    }

    /**
     * @param string $senderUrl website the contacts subscribed on (required by ActiveCampaign)
     * @param string $senderReminder why contacts receive e-mails (required by ActiveCampaign)
     */
    public function create(string $name, string $stringId, string $senderUrl, string $senderReminder): MailingList
    {
        return MailingList::fromArray($this->rest->post('lists', [
            'list' => ['name' => $name, 'stringid' => $stringId, 'sender_url' => $senderUrl, 'sender_reminder' => $senderReminder],
        ])->json()->requiredObject('list')->raw());
    }

    public function delete(int $id): void
    {
        $this->rest->delete('lists/' . $id);
    }

    /**
     * @return Page<MailingList>
     */
    public function list(?ListQuery $query = null): Page
    {
        return (new Paginator($this->rest))->page('lists', 'lists', $query)->map(MailingList::fromArray(...));
    }

    /**
     * @return \Generator<int, MailingList>
     */
    public function iterate(?ListQuery $query = null): \Generator
    {
        foreach ((new Paginator($this->rest))->iterate('lists', 'lists', $query) as $data) {
            yield MailingList::fromArray($data);
        }
    }
}
