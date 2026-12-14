<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Log;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Mvx\ActiveCampaign\Api\Logging\Redactor;

/**
 * Masks personal data (e-mail addresses, phone numbers, names, addresses) and secrets in every record
 * of the "activecampaign" channel, before any handler sees it: the shop's log files get the same
 * masked data as the event log, also from code that logs raw messages. Exception objects are kept for
 * the stack trace; their messages are not changed.
 */
#[AsMonologProcessor(channel: 'activecampaign')]
final readonly class RedactingProcessor implements ProcessorInterface
{
    public function __construct(
        private Redactor $redactor,
    ) {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $context = $this->redactor->redact($record->context);

        return $record->with(
            message: $this->redactor->redactString($record->message),
            context: \is_array($context) ? $context : [],
        );
    }
}
