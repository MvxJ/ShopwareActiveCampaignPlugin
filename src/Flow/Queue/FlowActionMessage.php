<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Queue;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * One flow action for ActiveCampaign (live lane). It carries the contact's e-mail (personal data in
 * the queue for the seconds until delivery), the contact id when the trigger knew it and the
 * normalized action config.
 */
final readonly class FlowActionMessage extends AbstractOperationMessage
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        string $connectionId,
        public string $action,
        public string $email,
        public ?int $contactId,
        public array $config,
        public int $occurredAt,
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->action, $this->email, $this->contactId, $this->config, $this->occurredAt, $attempt);
    }
}
