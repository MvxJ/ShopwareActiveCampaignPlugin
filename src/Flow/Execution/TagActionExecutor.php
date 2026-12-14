<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Execution;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Exception\ValidationException;
use Mvx\ActiveCampaign\Contact\Tag\Remote\TagIdStoreInterface;
use Mvx\ActiveCampaign\Contact\Tag\Remote\TagResolver;
use Mvx\ActiveCampaign\Contact\Tag\TagPlan;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use Mvx\ActiveCampaign\Flow\Queue\FlowActionMessage;

/**
 * Adds tags (created on demand) to or removes them from the contact. Flow tags are not owned by the
 * plugin: remoteRefs.tags is never touched, so tag rules never remove a tag a flow added first.
 * Removing a tag that does not exist creates nothing.
 */
final readonly class TagActionExecutor implements FlowActionExecutorInterface
{
    public function __construct(
        private TagResolver $resolver,
        private TagIdStoreInterface $tagIds,
    ) {
    }

    public function types(): array
    {
        return [FlowActionType::AddTag, FlowActionType::RemoveTag];
    }

    public function execute(ActiveCampaignClient $client, FlowActionMessage $message, \Closure $contactId): void
    {
        $names = array_values(array_filter(\is_array($message->config['tags'] ?? null) ? $message->config['tags'] : [], 'is_string'));
        $contact = $contactId();

        if ($message->action === FlowActionType::AddTag->value) {
            foreach ($names as $name) {
                try {
                    $client->contacts()->addTag($contact, $this->resolver->idFor($client->tags(), $message->connectionId, $name));
                } catch (ValidationException) {
                    // the contact already has the tag
                }
            }

            return;
        }

        $tagIds = [];
        foreach ($names as $name) {
            $id = $this->tagIds->find($message->connectionId, TagPlan::key($name)) ?? $client->tags()->findByName($name)?->id;
            if ($id !== null) {
                $tagIds[] = $id;
            }
        }
        if ($tagIds === []) {
            return;
        }
        foreach ($client->contacts()->tagsOf($contact) as $contactTagId => $tagId) {
            if (\in_array($tagId, $tagIds, true)) {
                try {
                    $client->contacts()->removeTag($contactTagId);
                } catch (NotFoundException) {
                    // removed meanwhile
                }
            }
        }
    }
}
