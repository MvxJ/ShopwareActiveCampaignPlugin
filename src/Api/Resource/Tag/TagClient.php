<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Tag;

use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\Page;
use Mvx\ActiveCampaign\Api\Query\Paginator;

final readonly class TagClient
{
    public function __construct(
        private RestClient $rest,
    ) {
    }

    public function get(int $id): Tag
    {
        return Tag::fromArray($this->rest->get('tags/' . $id)->json()->requiredObject('tag')->raw());
    }

    /**
     * Exact (case-insensitive) match by name; ?search= itself matches substrings.
     */
    public function findByName(string $name): ?Tag
    {
        foreach ($this->rest->get('tags', ['search' => $name, 'limit' => ListQuery::MAX_LIMIT])->json()->objects('tags') as $data) {
            $tag = Tag::fromArray($data->raw());
            if (mb_strtolower($tag->name) === mb_strtolower($name)) {
                return $tag;
            }
        }

        return null;
    }

    public function create(string $name, string $type = 'contact', ?string $description = null): Tag
    {
        $tag = ['tag' => $name, 'tagType' => $type];
        if ($description !== null) {
            $tag['description'] = $description;
        }

        return Tag::fromArray($this->rest->post('tags', ['tag' => $tag])->json()->requiredObject('tag')->raw());
    }

    public function findOrCreate(string $name, string $type = 'contact'): Tag
    {
        return $this->findByName($name) ?? $this->create($name, $type);
    }

    public function delete(int $id): void
    {
        $this->rest->delete('tags/' . $id);
    }

    /**
     * @return Page<Tag>
     */
    public function list(?ListQuery $query = null): Page
    {
        return (new Paginator($this->rest))->page('tags', 'tags', $query)->map(Tag::fromArray(...));
    }

    /**
     * @return \Generator<int, Tag>
     */
    public function iterate(?ListQuery $query = null): \Generator
    {
        foreach ((new Paginator($this->rest))->iterate('tags', 'tags', $query) as $data) {
            yield Tag::fromArray($data);
        }
    }
}
