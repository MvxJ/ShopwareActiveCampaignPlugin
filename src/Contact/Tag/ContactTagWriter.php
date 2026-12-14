<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Tag;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Contact\Tag\Remote\TagResolver;
use Mvx\ActiveCampaign\Sync\State\SyncStateKey;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;

/**
 * Tag step of the contact writer. The remote reference `tags` is the plugin's record of what it
 * applied: [{n: lower-case name, id: tag id|null, ct: contactTag id|null, own: bool}]. `own` is true
 * only for tags the plugin added itself; a tag that was already on the contact is recorded with
 * `own: false` and is never removed by the plugin.
 *
 *  - no difference between the plan and the record: no request at all;
 *  - otherwise one GET contacts/{id}/contactTags first, so manual tags are detected and a retry
 *    after a failure is idempotent; then DELETE of own tags that are no longer asked for (404 counts
 *    as done) and POST contactTags for missing ones (tag 404: the cached id is forgotten and the tag
 *    resolved once more);
 *  - a failure half way saves the record of what was done before the error is rethrown.
 */
final readonly class ContactTagWriter
{
    public function __construct(
        private TagResolver $resolver,
        private SyncStateStore $store,
    ) {
    }

    /**
     * @return list<array{n: string, id: int|null, ct: int|null, own: bool}>
     */
    public function apply(ActiveCampaignClient $client, SyncStateKey $key, int $contactId, TagPlan $plan, mixed $appliedRefs): array
    {
        $applied = self::parse($appliedRefs);
        $desired = [];
        foreach ($plan->add as $name) {
            $desired[TagPlan::key($name)] = $name;
        }
        $keep = array_flip(array_map(TagPlan::key(...), $plan->keep));

        $toRemove = [];
        foreach ($applied as $name => $entry) {
            if (isset($desired[$name]) || isset($keep[$name])) {
                continue;
            }
            if ($entry['own']) {
                $toRemove[$name] = $entry;
            } else {
                // not ours: forget it, the tag stays on the contact
                unset($applied[$name]);
            }
        }
        $toAdd = array_diff_key($desired, $applied);
        if ($toAdd === [] && $toRemove === []) {
            return array_values($applied);
        }

        try {
            $contacts = $client->contacts();
            // tag id => contactTag id of the tags the contact has right now
            $current = array_flip($contacts->tagsOf($contactId));

            foreach ($toRemove as $name => $entry) {
                $tagId = $entry['id'] ?? $this->resolver->idFor($client->tags(), $key->connectionId, $name);
                $contactTagId = $current[$tagId] ?? null;
                if ($contactTagId !== null) {
                    try {
                        $contacts->removeTag($contactTagId);
                    } catch (NotFoundException) {
                        // removed meanwhile
                    }
                }
                unset($applied[$name]);
            }

            foreach ($toAdd as $name => $label) {
                $tagId = $this->resolver->idFor($client->tags(), $key->connectionId, $label);
                if (isset($current[$tagId])) {
                    $applied[$name] = ['n' => $name, 'id' => $tagId, 'ct' => $current[$tagId], 'own' => false];

                    continue;
                }
                try {
                    $contactTagId = $contacts->addTag($contactId, $tagId);
                } catch (NotFoundException) {
                    // the cached tag was deleted in ActiveCampaign
                    $this->resolver->forget($key->connectionId, $label);
                    $tagId = $this->resolver->ensure($client->tags(), $key->connectionId, $label)[0];
                    $contactTagId = $contacts->addTag($contactId, $tagId);
                }
                $applied[$name] = ['n' => $name, 'id' => $tagId, 'ct' => $contactTagId, 'own' => true];
            }
        } catch (\Throwable $error) {
            $this->store->patchRemoteRefs($key, ['tags' => array_values($applied)]);

            throw $error;
        }

        return array_values($applied);
    }

    /**
     * @return array<string, array{n: string, id: int|null, ct: int|null, own: bool}> keyed by lower-case name
     */
    public static function parse(mixed $refs): array
    {
        $applied = [];
        foreach (\is_array($refs) ? $refs : [] as $entry) {
            if (!\is_array($entry) || !\is_string($entry['n'] ?? null) || $entry['n'] === '') {
                continue;
            }
            $applied[$entry['n']] = [
                'n' => $entry['n'],
                'id' => is_numeric($entry['id'] ?? null) ? (int) $entry['id'] : null,
                'ct' => is_numeric($entry['ct'] ?? null) ? (int) $entry['ct'] : null,
                'own' => ($entry['own'] ?? false) === true,
            ];
        }

        return $applied;
    }
}
