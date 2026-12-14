<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Data;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStore;
use Mvx\ActiveCampaign\Privacy\Erasure\EmailHasher;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Erasure\LocalDataEraserInterface;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataProviderInterface;

/**
 * CMS form submissions. On erasure only the consent proof stays (time, consent text, form element,
 * connection, keyed e-mail hash); see SubmissionStore::reduceByEmailHashes().
 */
final readonly class FormSubmissionData implements LocalDataEraserInterface, SubjectDataProviderInterface
{
    public function __construct(
        private Connection $connection,
        private SubmissionStore $store,
        private EmailHasher $hasher,
    ) {
    }

    public static function tables(): array
    {
        return [SubmissionStore::TABLE];
    }

    public function key(): string
    {
        return 'formSubmissions';
    }

    public function erase(ErasureSubject $subject, \DateTimeImmutable $now): int
    {
        $hashes = [];
        foreach ($subject->emails as $email) {
            $hashes[SubmissionStore::emailHash($email)] = $this->hasher->hash($email);
        }

        return $this->store->reduceByEmailHashes($hashes, $now);
    }

    public function export(ErasureSubject $subject): array
    {
        if ($subject->emails === []) {
            return [];
        }
        $hashes = [];
        foreach ($subject->emails as $email) {
            $hashes[] = SubmissionStore::emailHash($email);
            $hashes[] = $this->hasher->hash($email);
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`connection_id`)) AS `connection_id`, LOWER(HEX(`cms_slot_id`)) AS `cms_slot_id`, `source`, `email`, `payload`, `consent_given`,
                    `consent_text`, `status`, `created_at`, `confirmed_at`, `sent_at`, `blanked_at`
             FROM `' . SubmissionStore::TABLE . '` WHERE `email_hash` IN (:hashes) ORDER BY `created_at`',
            ['hashes' => $hashes],
            ['hashes' => ArrayParameterType::STRING],
        );

        return array_map(static fn (array $row): array => [
            'connectionId' => $row['connection_id'],
            'formElementId' => $row['cms_slot_id'],
            'source' => $row['source'],
            'email' => $row['email'],
            'values' => SubjectQuery::json($row['payload']),
            'consentGiven' => (bool) $row['consent_given'],
            'consentText' => $row['consent_text'],
            'status' => $row['status'],
            'createdAt' => SubjectQuery::date($row['created_at']),
            'confirmedAt' => SubjectQuery::date($row['confirmed_at']),
            'sentAt' => SubjectQuery::date($row['sent_at']),
            'reducedAt' => SubjectQuery::date($row['blanked_at']),
        ], $rows);
    }
}
