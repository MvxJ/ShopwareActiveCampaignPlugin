<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\User;

use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\Page;
use Mvx\ActiveCampaign\Api\Query\Paginator;

final readonly class UserClient
{
    public function __construct(
        private RestClient $rest,
    ) {
    }

    /**
     * The user that owns the API token (GET /users/me).
     */
    public function me(): User
    {
        return User::fromArray($this->rest->get('users/me')->json()->requiredObject('user')->raw());
    }

    public function get(int $id): User
    {
        return User::fromArray($this->rest->get('users/' . $id)->json()->requiredObject('user')->raw());
    }

    /**
     * @return Page<User>
     */
    public function list(?ListQuery $query = null): Page
    {
        return (new Paginator($this->rest))->page('users', 'users', $query)->map(User::fromArray(...));
    }
}
