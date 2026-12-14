<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\Entity\DoubleOptInMode;
use Mvx\ActiveCampaign\Form\Abuse\FormRateLimiter;
use Mvx\ActiveCampaign\Form\Abuse\Honeypot;
use Mvx\ActiveCampaign\Form\Definition\FormConfig;
use Mvx\ActiveCampaign\Form\Definition\FormFieldType;
use Mvx\ActiveCampaign\Form\Definition\SlotFormConfigLoader;
use Mvx\ActiveCampaign\Form\FormException;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStatus;
use Mvx\ActiveCampaign\Form\Submit\FormSubmitter;
use Mvx\ActiveCampaign\Form\Validation\FormValidationFactory;
use Shopware\Core\Framework\Validation\DataBag\DataBag;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\Framework\Validation\DataValidator;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(defaults: ['_routeScope' => ['store-api']])]
final class FormSubmitRoute extends AbstractFormSubmitRoute
{
    public function __construct(
        private readonly SlotFormConfigLoader $loader,
        private readonly ConnectionModuleGate $gate,
        private readonly FormRateLimiter $rateLimiter,
        private readonly DataValidator $validator,
        private readonly FormSubmitter $submitter,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function getDecorated(): AbstractFormSubmitRoute
    {
        throw new \BadMethodCallException('FormSubmitRoute is not decorated.');
    }

    /**
     * Body: {fields: {target: value}, consent: bool, hp: "", entity?: category|landing_page|product,
     * entityId?, storefrontUrl?}. Lists, tags and the automation come from the slot config only.
     */
    #[Route(
        path: '/store-api/mvx-active-campaign/form/{slotId}',
        name: 'store-api.mvx-active-campaign.form.submit',
        requirements: ['slotId' => '[0-9a-fA-F]{32}'],
        methods: ['POST'],
    )]
    public function submit(string $slotId, RequestDataBag $data, SalesChannelContext $context, Request $request): FormSubmitResponse
    {
        $slotId = strtolower($slotId);
        $entity = $data->get('entity');
        $entityId = $data->get('entityId');
        $config = $this->loader->load($slotId, $context, \is_string($entity) ? $entity : null, \is_string($entityId) ? strtolower($entityId) : null)
            ?? throw FormException::notFound($slotId);
        $connection = $this->gate->connectionFor(Module::CmsForms, $context->getSalesChannelId(), $context->getContext());
        if ($connection === null || $connection->getId() !== $config->connectionId) {
            throw FormException::notFound($slotId);
        }

        $pending = $connection->getDoubleOptInMode() !== DoubleOptInMode::None && ($config->listId !== null || $config->consentRequired);
        if (Honeypot::isTriggered($data->get(Honeypot::FIELD))) {
            // same answer as a real submit, nothing stored
            return $this->response($config, $pending ? SubmissionStatus::PendingConfirmation : SubmissionStatus::Queued);
        }

        $this->rateLimiter->ensureIpAccepted($request->getClientIp(), $slotId);

        $fields = $data->get('fields');
        $values = self::values($config, $fields instanceof DataBag ? $fields->all() : []);
        $consent = filter_var($data->get('consent', false), \FILTER_VALIDATE_BOOL);
        $this->validator->validate(['fields' => $values, 'consent' => $consent], FormValidationFactory::create($config));

        $values = self::validated($values);
        $email = mb_strtolower(trim(\is_string($values['email'] ?? null) ? $values['email'] : ''));
        $values['email'] = $email;
        $this->rateLimiter->ensureEmailAccepted($email);

        $storefrontUrl = $data->get('storefrontUrl');
        $status = $this->submitter->submit($config, $connection, $values, $consent, $context, $request->getClientIp(), \is_string($storefrontUrl) && $storefrontUrl !== '' ? $storefrontUrl : null);

        return $this->response($config, $status);
    }

    /**
     * Values of the configured targets only: strings trimmed, empty values left out, choices of
     * checkbox fields as a list.
     *
     * @param array<mixed> $input
     *
     * @return array<string, mixed>
     */
    public static function values(FormConfig $config, array $input): array
    {
        $values = [];
        foreach ($config->fields as $field) {
            $value = $input[$field->target] ?? null;
            if ($field->type === FormFieldType::Checkbox) {
                $value = \is_array($value) ? array_values(array_filter($value, static fn (mixed $item): bool => $item !== '' && $item !== null)) : ($value === null || $value === '' ? [] : [$value]);
                $value = $value === [] ? null : $value;
            } elseif (\is_string($value)) {
                $value = trim($value) === '' ? null : trim($value);
            }
            if ($value !== null) {
                $values[$field->target] = $value;
            }
        }

        return $values;
    }

    /**
     * Values after the validation: strings and lists of strings only.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, string|list<string>>
     */
    private static function validated(array $values): array
    {
        $result = [];
        foreach ($values as $target => $value) {
            if (\is_string($value)) {
                $result[$target] = $value;
            } elseif (\is_array($value)) {
                $result[$target] = array_values(array_filter($value, \is_string(...)));
            }
        }

        return $result;
    }

    private function response(FormConfig $config, SubmissionStatus $status): FormSubmitResponse
    {
        $pending = $status === SubmissionStatus::PendingConfirmation;
        $message = $config->successMessage !== ''
            ? $config->successMessage
            : $this->translator->trans($pending ? 'mvx-active-campaign.form.successPending' : 'mvx-active-campaign.form.success');

        return new FormSubmitResponse($pending ? 'pending_confirmation' : 'accepted', $message);
    }
}
