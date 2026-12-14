<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\StoreApi\Route;

use Mvx\ActiveCampaign\Form\Confirm\FormConfirmer;
use Mvx\ActiveCampaign\Form\FormException;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(defaults: ['_routeScope' => ['store-api']])]
final class FormConfirmRoute extends AbstractFormConfirmRoute
{
    public function __construct(
        private readonly FormConfirmer $confirmer,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function getDecorated(): AbstractFormConfirmRoute
    {
        throw new \BadMethodCallException('FormConfirmRoute is not decorated.');
    }

    /**
     * Body: {id, token}. 200 {status: confirmed} also for a repeated click; 404 for a wrong or expired link.
     */
    #[Route(path: '/store-api/mvx-active-campaign/form/confirm', name: 'store-api.mvx-active-campaign.form.confirm', methods: ['POST'])]
    public function confirm(RequestDataBag $data, SalesChannelContext $context): FormSubmitResponse
    {
        $id = strtolower($data->getString('id'));
        $token = $data->getString('token');
        if (!$this->confirmer->confirm($id, $token)) {
            throw FormException::invalidConfirmation();
        }

        return new FormSubmitResponse('confirmed', $this->translator->trans('mvx-active-campaign.form.confirmed'));
    }
}
