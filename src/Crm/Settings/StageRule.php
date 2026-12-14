<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Settings;

/**
 * "When the order's <machine> is in <state>, the deal goes to <stage> with <status>". A rule needs a
 * stage, a status or both; a missing part leaves that part of the deal as it is.
 */
final readonly class StageRule
{
    public function __construct(
        public StateMachine $machine,
        public string $state,
        public ?string $stageId = null,
        public ?DealStatus $status = null,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $machine = StateMachine::tryFrom(\is_string($data['machine'] ?? null) ? $data['machine'] : '');
        $state = \is_string($data['state'] ?? null) ? trim($data['state']) : '';
        $stage = $data['stageId'] ?? null;
        $stage = (\is_int($stage) && $stage > 0) || (\is_string($stage) && preg_match('/^[1-9]\d{0,18}$/', $stage) === 1) ? (string) $stage : null;
        $status = \is_string($data['status'] ?? null) && $data['status'] !== '' ? DealStatus::tryFrom($data['status']) : null;
        if ($machine === null || preg_match('/^[a-z][a-z0-9_]{0,63}$/', $state) !== 1 || ($stage === null && $status === null)) {
            return null;
        }

        return new self($machine, $state, $stage, $status);
    }

    /**
     * @return array{machine: string, state: string, stageId: ?string, status: ?string}
     */
    public function toArray(): array
    {
        return ['machine' => $this->machine->value, 'state' => $this->state, 'stageId' => $this->stageId, 'status' => $this->status?->value];
    }
}
