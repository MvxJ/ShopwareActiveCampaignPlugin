<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Tag\Change;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Contact\Tag\Rule\RuleConditionInspector;
use Mvx\ActiveCampaign\Indexer\ActiveCampaignContactIndexer;
use Mvx\ActiveCampaign\Indexer\Reindexer;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: TagRecheckTask::class)]
final class TagRecheckTaskHandler extends ScheduledTaskHandler
{
    /**
     * @param EntityRepository<ScheduledTaskCollection> $scheduledTaskRepository
     */
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $exceptionLogger,
        private readonly Connection $connection,
        private readonly RuleConditionInspector $inspector,
        private readonly Reindexer $reindexer,
    ) {
        parent::__construct($scheduledTaskRepository, $exceptionLogger);
    }

    public function run(): void
    {
        if ($this->hasTimeBasedRules()) {
            $this->reindexer->reindex(['contact'], [ActiveCampaignContactIndexer::OPTION_ECOM_CUSTOMER]);
        }
    }

    public function hasTimeBasedRules(): bool
    {
        $ruleIds = array_values(array_filter($this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(tr.`rule_id`)) FROM `activecampaign_tag_rule` tr
             INNER JOIN `activecampaign_connection` c ON c.`id` = tr.`connection_id`
             WHERE tr.`active` = 1 AND c.`active` = 1',
        ), 'is_string'));

        foreach ($this->inspector->types($ruleIds) as $types) {
            if (RuleConditionInspector::isTimeBased($types)) {
                return true;
            }
        }

        return false;
    }
}
