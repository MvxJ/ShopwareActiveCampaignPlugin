<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Log;

use Monolog\Handler\AbstractHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Mvx\ActiveCampaign\Api\Logging\Redactor;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Monolog handler of the "activecampaign" channel (packages/mvx_active_campaign_monolog.php): keeps
 * warnings, errors and records flagged with the context key "audit" in activecampaign_log for the
 * administration. Payloads (request, response) are never stored, the rest of the context is redacted.
 * Never throws: a broken database must not break the code that logs.
 */
final class DatabaseLogHandler extends AbstractHandler
{
    private const DROPPED_CONTEXT = ['request', 'response', 'payload', 'exception', 'audit', 'category'];
    private const MAX_CONTEXT_BYTES = 8000;

    private bool $writing = false;

    public function __construct(
        private readonly LogStore $store,
        private readonly Redactor $redactor,
    ) {
        parent::__construct(Level::Info, true);
    }

    public function isHandling(LogRecord $record): bool
    {
        return $record->level->isHigherThan(Level::Info) || ($record->context['audit'] ?? false) === true;
    }

    public function handle(LogRecord $record): bool
    {
        if (!$this->isHandling($record) || $this->writing) {
            return false;
        }

        $this->writing = true;
        try {
            $context = $record->context;
            $this->store->insert(
                strtolower($record->level->getName()),
                self::category($context),
                self::code($context),
                $this->redactor->redactString($record->message),
                $this->context($context),
                self::uuid($context['connectionId'] ?? null),
                \is_string($context['entity'] ?? null) ? mb_substr($context['entity'], 0, 64) : null,
                self::uuid($context['entityId'] ?? null),
                $record->datetime,
            );
        } catch (\Throwable) {
            // logging must never fail the caller
        } finally {
            $this->writing = false;
        }

        return false;
    }

    /**
     * @param array<mixed> $context
     */
    public static function category(array $context): LogCategory
    {
        if (\is_string($context['category'] ?? null) && ($category = LogCategory::tryFrom($context['category'])) !== null) {
            return $category;
        }

        return match (true) {
            \in_array($context['errorCode'] ?? null, ['authentication', 'http_401', 'http_403'], true) => LogCategory::Auth,
            isset($context['entityId']) || isset($context['remoteType']) => LogCategory::Sync,
            isset($context['webhookEventId']) || isset($context['webhook']) => LogCategory::Webhook,
            isset($context['batchId']) || isset($context['bulk']) => LogCategory::Bulk,
            default => LogCategory::Api,
        };
    }

    /**
     * @param array<mixed> $context
     */
    public static function code(array $context): ?string
    {
        if (\is_string($context['code'] ?? null)) {
            return $context['code'];
        }
        if (\is_string($context['errorCode'] ?? null)) {
            return $context['errorCode'];
        }
        if (\is_int($context['status'] ?? null)) {
            return 'http_' . $context['status'];
        }

        return null;
    }

    /**
     * @param array<mixed> $context
     *
     * @return array<string, mixed>
     */
    private function context(array $context): array
    {
        $exception = $context['exception'] ?? null;
        $context = array_diff_key($context, array_flip(self::DROPPED_CONTEXT));
        if ($exception instanceof \Throwable) {
            $context['exceptionClass'] = $exception::class;
        }

        $redacted = $this->redactor->redact($context);
        $result = \is_array($redacted) ? array_filter($redacted, static fn ($key): bool => \is_string($key), \ARRAY_FILTER_USE_KEY) : [];
        $json = json_encode($result, \JSON_PARTIAL_OUTPUT_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE);

        return \is_string($json) && \strlen($json) <= self::MAX_CONTEXT_BYTES ? $result : ['truncated' => true];
    }

    private static function uuid(mixed $value): ?string
    {
        return \is_string($value) && Uuid::isValid($value) ? strtolower($value) : null;
    }
}
