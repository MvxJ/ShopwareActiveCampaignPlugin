<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Settings;

/**
 * CRM options of a connection (activecampaign_connection.crm_settings). Ids of pipelines, stages,
 * users and task types are ActiveCampaign ids (numeric strings). Amounts are net amounts in the
 * shop's default currency.
 */
final readonly class CrmSettings
{
    public const DEFAULT_TASK_DUE_DAYS = 2;
    public const MAX_RULES = 30;

    /**
     * @param list<StageRule> $stageRules ordered: the first matching rule wins
     */
    public function __construct(
        public ?string $pipelineId = null,
        public ?string $defaultStageId = null,
        public array $stageRules = [],
        public DealScope $dealScope = DealScope::B2b,
        public ?float $minAmount = null,
        public ?string $dealOwnerId = null,
        public ?float $taskThreshold = null,
        public int $taskDueDays = self::DEFAULT_TASK_DUE_DAYS,
        public ?string $taskAssigneeId = null,
        public ?string $taskTypeId = null,
        public bool $accountsEnabled = true,
    ) {
    }

    /**
     * @param array<mixed> $data
     *
     * @return array{settings: self, errors: list<string>}
     */
    public static function fromArray(array $data): array
    {
        $errors = [];
        $id = static function (string $key) use ($data, &$errors): ?string {
            $value = $data[$key] ?? null;
            if ($value === null || $value === '') {
                return null;
            }
            if ((\is_int($value) && $value > 0) || (\is_string($value) && preg_match('/^[1-9]\d{0,18}$/', $value) === 1)) {
                return (string) $value;
            }
            $errors[] = $key . ': must be an ActiveCampaign id.';

            return null;
        };
        $amount = static function (string $key) use ($data, &$errors): ?float {
            $value = $data[$key] ?? null;
            if ($value === null || $value === '') {
                return null;
            }
            if (!is_numeric($value) || (float) $value < 0) {
                $errors[] = $key . ': must be a number of at least 0.';

                return null;
            }

            return round((float) $value, 2);
        };

        $scope = DealScope::tryFrom(\is_string($data['dealScope'] ?? null) ? $data['dealScope'] : DealScope::B2b->value);
        if ($scope === null) {
            $errors[] = 'dealScope: unknown scope.';
        }
        $rawDueDays = $data['taskDueDays'] ?? '';
        $dueDays = $rawDueDays === '' ? self::DEFAULT_TASK_DUE_DAYS : filter_var($rawDueDays, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 365]]);
        if ($dueDays === false) {
            $errors[] = 'taskDueDays: must be a number from 0 to 365.';
            $dueDays = self::DEFAULT_TASK_DUE_DAYS;
        }

        $rules = [];
        $rawRules = $data['stageRules'] ?? [];
        if (!\is_array($rawRules) || \count($rawRules) > self::MAX_RULES) {
            $errors[] = 'stageRules: at most ' . self::MAX_RULES . ' rules.';
            $rawRules = [];
        }
        foreach (array_values($rawRules) as $index => $rawRule) {
            $rule = \is_array($rawRule) ? StageRule::fromArray($rawRule) : null;
            if ($rule === null) {
                $errors[] = 'stageRules: rule ' . ($index + 1) . ' needs a machine (order, payment, delivery), a state and a stage or a status.';

                continue;
            }
            $rules[] = $rule;
        }

        return ['settings' => new self(
            $id('pipelineId'),
            $id('defaultStageId'),
            $rules,
            $scope ?? DealScope::B2b,
            $amount('minAmount'),
            $id('dealOwnerId'),
            $amount('taskThreshold'),
            $dueDays,
            $id('taskAssigneeId'),
            $id('taskTypeId'),
            !\array_key_exists('accountsEnabled', $data) || filter_var($data['accountsEnabled'], \FILTER_VALIDATE_BOOL),
        ), 'errors' => $errors];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'pipelineId' => $this->pipelineId,
            'defaultStageId' => $this->defaultStageId,
            'stageRules' => array_map(static fn (StageRule $rule): array => $rule->toArray(), $this->stageRules),
            'dealScope' => $this->dealScope->value,
            'minAmount' => $this->minAmount,
            'dealOwnerId' => $this->dealOwnerId,
            'taskThreshold' => $this->taskThreshold,
            'taskDueDays' => $this->taskDueDays,
            'taskAssigneeId' => $this->taskAssigneeId,
            'taskTypeId' => $this->taskTypeId,
            'accountsEnabled' => $this->accountsEnabled,
        ];
    }
}
