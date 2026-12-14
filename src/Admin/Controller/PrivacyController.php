<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Admin\Controller;

use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Privacy\Erasure\CustomerEraser;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSource;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSubject;
use Mvx\ActiveCampaign\Privacy\Erasure\SubjectResolver;
use Mvx\ActiveCampaign\Privacy\Export\SubjectDataExporter;
use Mvx\ActiveCampaign\Privacy\PrivacyPrivilege;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Privacy actions of the administration: overview (consents, erasures, stored data), export (right of
 * access) and "forget me" (right to erasure) for a customer or an e-mail address.
 */
#[Route(defaults: ['_routeScope' => ['api']])]
final readonly class PrivacyController
{
    public function __construct(
        private SubjectResolver $subjects,
        private SubjectDataExporter $exporter,
        private CustomerEraser $eraser,
    ) {
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/privacy/overview',
        name: 'api.action.mvx-active-campaign.privacy.overview',
        defaults: ['_acl' => ['customer:read', PrivacyPrivilege::NAME]],
        methods: ['GET'],
    )]
    public function overview(Request $request): JsonResponse
    {
        $subject = $this->subject($request->query->all());
        if (!$subject instanceof ErasureSubject) {
            return $subject;
        }
        $data = $this->exporter->export($subject, false);
        $local = \is_array($data['local'] ?? null) ? $data['local'] : [];

        return new JsonResponse([
            'emails' => $subject->emails,
            'consents' => $data['consents'] ?? [],
            'erasures' => $local['erasures'] ?? [],
            'counts' => array_map(static fn (mixed $rows): int => \is_array($rows) ? \count($rows) : 0, $local),
        ]);
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/privacy/export',
        name: 'api.action.mvx-active-campaign.privacy.export',
        defaults: ['_acl' => ['customer:read', PrivacyPrivilege::NAME]],
        methods: ['GET'],
    )]
    public function export(Request $request): Response
    {
        $subject = $this->subject($request->query->all());
        if (!$subject instanceof ErasureSubject) {
            return $subject;
        }
        $response = new JsonResponse($this->exporter->export($subject, $request->query->getBoolean('remote', true)));
        $response->setEncodingOptions(\JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
        $response->headers->set('Content-Disposition', 'attachment; filename="activecampaign-data-export.json"');
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    #[Route(
        path: '/api/_action/mvx-active-campaign/privacy/erase',
        name: 'api.action.mvx-active-campaign.privacy.erase',
        defaults: ['_acl' => ['customer:read', PrivacyPrivilege::NAME]],
        methods: ['POST'],
    )]
    public function erase(Request $request): JsonResponse
    {
        $body = $request->request->all();
        $mode = ContactDeleteMode::tryFrom(\is_string($body['mode'] ?? null) ? $body['mode'] : '');
        if ($mode === null) {
            return self::error('Unknown mode, use delete, anonymize or keep.', Response::HTTP_BAD_REQUEST);
        }
        $subject = $this->subject($body);
        if (!$subject instanceof ErasureSubject) {
            return $subject;
        }

        return new JsonResponse($this->eraser->erase($subject, $mode, ErasureSource::Admin));
    }

    /**
     * @param array<mixed> $input
     */
    private function subject(array $input): ErasureSubject|JsonResponse
    {
        $customerId = $input['customerId'] ?? null;
        if (\is_string($customerId) && $customerId !== '') {
            if (!Uuid::isValid($customerId)) {
                return self::error('Invalid customer id.', Response::HTTP_BAD_REQUEST);
            }

            return $this->subjects->forCustomer(strtolower($customerId)) ?? self::error('Customer not found.', Response::HTTP_NOT_FOUND);
        }
        $email = $input['email'] ?? null;
        if (\is_string($email) && filter_var(trim($email), \FILTER_VALIDATE_EMAIL) !== false) {
            return $this->subjects->forEmail($email);
        }

        return self::error('Pass a customerId or a valid email.', Response::HTTP_BAD_REQUEST);
    }

    private static function error(string $detail, int $status): JsonResponse
    {
        return new JsonResponse(['errors' => [['status' => (string) $status, 'detail' => $detail]]], $status);
    }
}
