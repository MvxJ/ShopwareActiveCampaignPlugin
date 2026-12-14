<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Setup;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Crm\Deal\StageMapper;
use Mvx\ActiveCampaign\Crm\Settings\CrmSettings;
use Mvx\ActiveCampaign\Crm\Settings\CrmSettingsProvider;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * "Create pipeline 'Shopware Orders'": reuses a pipeline with that title or creates it, adds the
 * missing stages New, Paid, Shipped and Completed (stages with these titles are reused; other
 * stages, e.g. defaults ActiveCampaign may add, are left alone) and stores the pipeline, the
 * default stage "New" and the default stage rules in the connection's CRM settings. Safe to repeat.
 *
 * @todo sandbox whether ActiveCampaign adds default stages to a new pipeline
 */
final readonly class DefaultPipelineCreator
{
    public const TITLE = 'Shopware Orders';
    public const STAGES = ['new' => 'New', 'paid' => 'Paid', 'shipped' => 'Shipped', 'completed' => 'Completed'];

    public function __construct(
        private Connection $connection,
        private CrmSettingsProvider $settings,
    ) {
    }

    /**
     * @return array{pipelineId: string, stages: array{new: string, paid: string, shipped: string, completed: string}}
     */
    public function create(ActiveCampaignClient $client, string $connectionId, string $currency): array
    {
        $pipelineId = null;
        foreach ($client->pipelines()->iterate(new ListQuery(100, 0, ['title' => self::TITLE])) as $pipeline) {
            if (\is_array($pipeline) && ($pipeline['title'] ?? null) === self::TITLE && is_numeric($pipeline['id'] ?? null)) {
                $pipelineId = (string) $pipeline['id'];

                break;
            }
        }
        if ($pipelineId === null) {
            $created = $client->pipelines()->create(['title' => self::TITLE, 'currency' => strtolower($currency), 'allgroups' => 1, 'allusers' => 1]);
            $pipelineId = is_numeric($created['id'] ?? null) ? (string) $created['id'] : throw new \UnexpectedValueException('ActiveCampaign returned a pipeline without id.');
        }

        $existing = [];
        foreach ($client->stages()->iterate(new ListQuery(100, 0, ['d_groupid' => $pipelineId])) as $stage) {
            if (\is_array($stage) && \is_scalar($stage['group'] ?? null) && (string) $stage['group'] === $pipelineId && \is_string($stage['title'] ?? null) && is_numeric($stage['id'] ?? null)) {
                $existing[mb_strtolower($stage['title'])] = (string) $stage['id'];
            }
        }
        $stage = static function (string $title, int $order) use ($client, $existing, $pipelineId): string {
            if (isset($existing[mb_strtolower($title)])) {
                return $existing[mb_strtolower($title)];
            }
            $created = $client->stages()->create(['title' => $title, 'group' => $pipelineId, 'order' => $order]);

            return is_numeric($created['id'] ?? null) ? (string) $created['id'] : throw new \UnexpectedValueException('ActiveCampaign returned a stage without id.');
        };
        $stages = [
            'new' => $stage(self::STAGES['new'], 1),
            'paid' => $stage(self::STAGES['paid'], 2),
            'shipped' => $stage(self::STAGES['shipped'], 3),
            'completed' => $stage(self::STAGES['completed'], 4),
        ];

        $current = $this->settings->forConnection($connectionId);
        $settings = new CrmSettings(
            $pipelineId,
            $stages['new'],
            StageMapper::defaultRules($stages),
            $current->dealScope,
            $current->minAmount,
            $current->dealOwnerId,
            $current->taskThreshold,
            $current->taskDueDays,
            $current->taskAssigneeId,
            $current->taskTypeId,
            $current->accountsEnabled,
        );
        $this->connection->executeStatement(
            'UPDATE `activecampaign_connection` SET `crm_settings` = ? WHERE `id` = ?',
            [json_encode($settings->toArray(), \JSON_THROW_ON_ERROR), Uuid::fromHexToBytes($connectionId)],
        );
        $this->settings->reset();

        return ['pipelineId' => $pipelineId, 'stages' => $stages];
    }
}
