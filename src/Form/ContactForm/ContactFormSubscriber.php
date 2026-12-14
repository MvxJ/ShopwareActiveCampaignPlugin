<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\ContactForm;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Form\Queue\SubmitFormMessage;
use Mvx\ActiveCampaign\Form\Submission\NewSubmission;
use Mvx\ActiveCampaign\Form\Submission\SubmissionSource;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStatus;
use Mvx\ActiveCampaign\Form\Submission\SubmissionStore;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\ContactForm\Event\ContactFormEvent;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Shopware contact form (core form and CMS contact element) to ActiveCampaign, when the connection
 * switch is on (off by default): e-mail, first and last name and phone, with the connection's contact
 * form tag and no list (a contact request is no marketing consent). Subject and message are not sent.
 */
final readonly class ContactFormSubscriber implements EventSubscriberInterface
{
    public const DEFAULT_TAG = 'shopware-contact-form';

    public function __construct(
        private ConnectionModuleGate $gate,
        private SubmissionStore $store,
        private SyncDispatcher $dispatcher,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ContactFormEvent::EVENT_NAME => 'onContactForm'];
    }

    public function onContactForm(ContactFormEvent $event): void
    {
        $connection = $this->gate->connectionFor(Module::Contacts, $event->getSalesChannelId(), $event->getContext());
        if ($connection === null || !$connection->isContactFormSync()) {
            return;
        }

        $data = $event->getContactFormData();
        $email = \is_string($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : '';
        if ($email === '' || filter_var($email, \FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        $fields = ['email' => $email];
        foreach (['firstName', 'lastName', 'phone'] as $name) {
            $value = $data[$name] ?? null;
            if (\is_string($value) && trim($value) !== '') {
                $fields[$name] = mb_substr(trim($value), 0, 255);
            }
        }

        try {
            $id = $this->store->insert(new NewSubmission(
                $connection->getId(),
                $event->getSalesChannelId(),
                null,
                $event->getContext()->getLanguageId(),
                SubmissionSource::ContactForm,
                $email,
                ['fields' => $fields, 'listId' => null, 'tags' => [$connection->getContactFormTag() ?? self::DEFAULT_TAG], 'automationId' => null, 'done' => []],
                false,
                null,
                SubmissionStatus::Queued,
                null,
                null,
            ), $this->clock->now());
            $this->dispatcher->dispatch(new SubmitFormMessage($connection->getId(), $id));
        } catch (\Throwable $e) {
            // the contact form itself must never fail because of ActiveCampaign
            $this->logger->error('Contact form could not be queued for ActiveCampaign: {message}', ['message' => $e->getMessage(), 'exception' => $e]);
        }
    }
}
