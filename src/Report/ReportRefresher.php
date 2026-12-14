<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Report;

use Mvx\ActiveCampaign\Api\ActiveCampaignClient;
use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Api\Exception\AuthenticationException;
use Mvx\ActiveCampaign\Api\Exception\NotFoundException;
use Mvx\ActiveCampaign\Api\Exception\PaymentRequiredException;
use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Log\LogCategory;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Fetches every report kind of a connection within the request budget. Each kind is replaced on its
 * own: HTTP 402/403/404 marks it unavailable (plan without the feature), other errors keep the
 * previous rows and record the error. A 429 ends the run; the kinds not fetched keep their rows.
 */
final readonly class ReportRefresher
{
    public function __construct(
        private ReportFetcher $fetcher,
        private ReportSnapshotStore $store,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return array<string, string> status per kind
     */
    public function refresh(string $connectionId, ActiveCampaignClient $client, RequestBudget $budget, ?int $deepDataConnectionId, \DateTimeImmutable $now): array
    {
        $result = [];
        $stopped = false;
        foreach (ReportKind::cases() as $kind) {
            [$status, $message] = match (true) {
                $stopped => [ReportStatus::Skipped, 'rate_limited'],
                $kind === ReportKind::Revenue && $deepDataConnectionId === null => [ReportStatus::Unavailable, 'no_deep_data_connection'],
                $budget->exhausted() => [ReportStatus::Skipped, 'request_budget'],
                default => [null, null],
            };

            if ($status === null) {
                try {
                    $rows = $this->fetcher->fetch($kind, $client->rest(), $budget, $now, $deepDataConnectionId);
                    $this->store->replace($connectionId, $kind, $rows, $now);
                    $result[$kind->value] = ReportStatus::Ok->value;
                    continue;
                } catch (RateLimitedException) {
                    $stopped = true;
                    [$status, $message] = [ReportStatus::Skipped, 'rate_limited'];
                } catch (PaymentRequiredException|NotFoundException $error) {
                    [$status, $message] = [ReportStatus::Unavailable, 'http_' . $error->getStatusCode()];
                } catch (AuthenticationException $error) {
                    if ($error->getStatusCode() !== 403) {
                        throw $error;
                    }
                    [$status, $message] = [ReportStatus::Unavailable, 'http_403'];
                } catch (ActiveCampaignApiException $error) {
                    [$status, $message] = [ReportStatus::Error, 'http_' . ($error->getStatusCode() ?? 0)];
                    $this->logger->warning('ActiveCampaign report refresh failed: ' . $error->getMessage(), [
                        'category' => LogCategory::Report->value,
                        'connectionId' => $connectionId,
                        'kind' => $kind->value,
                        'errorCode' => $message,
                    ]);
                }
            }

            $this->store->setState($connectionId, $kind->value, $status, $message, $now);
            $result[$kind->value] = $status->value;
        }

        return $result;
    }
}
