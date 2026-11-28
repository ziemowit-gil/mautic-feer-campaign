<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\EventListener;

use Mautic\CampaignBundle\CampaignEvents;
use Mautic\CampaignBundle\Entity\LeadEventLog;
use Mautic\CampaignBundle\Event\CampaignBuilderEvent;
use Mautic\CampaignBundle\Event\PendingEvent;
use MauticPlugin\FeerCampaignBundle\FeerCampaignEvents;
use MauticPlugin\FeerCampaignBundle\Form\Type\CreateCoordinatorTaskActionType;
use MauticPlugin\FeerCampaignBundle\Form\Type\GenerateCertificateActionType;
use MauticPlugin\FeerCampaignBundle\Form\Type\SendCustomSmsActionType;
use MauticPlugin\FeerCampaignBundle\Message\CreateCoordinatorTaskMessage;
use MauticPlugin\FeerCampaignBundle\Message\GenerateCertificateMessage;
use MauticPlugin\FeerCampaignBundle\Message\SendCustomSmsMessage;
use MauticPlugin\FeerCampaignBundle\Service\IntegrationConfig;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Rejestruje 3 akcje kampanii i przy wykonaniu tylko wrzuca komunikaty do kolejki Messengera.
 * Żadnych żądań HTTP tutaj — mautic:campaigns:trigger nie czeka na SZO ani bramkę SMS.
 */
class CampaignSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private MessageBusInterface $bus,
        private IntegrationConfig $config,
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CampaignEvents::CAMPAIGN_ON_BUILD          => ['onCampaignBuild', 0],
            FeerCampaignEvents::GENERATE_CERTIFICATE    => ['onGenerateCertificate', 0],
            FeerCampaignEvents::CREATE_COORDINATOR_TASK => ['onCreateCoordinatorTask', 0],
            FeerCampaignEvents::SEND_CUSTOM_SMS         => ['onSendCustomSms', 0],
        ];
    }

    public function onCampaignBuild(CampaignBuilderEvent $event): void
    {
        if (!$this->config->isPublished()) {
            return;
        }

        $event->addAction(FeerCampaignEvents::ACTION_GENERATE_CERTIFICATE, [
            'label'          => 'mautic.feercampaign.action.certificate',
            'description'    => 'mautic.feercampaign.action.certificate.descr',
            'batchEventName' => FeerCampaignEvents::GENERATE_CERTIFICATE,
            'formType'       => GenerateCertificateActionType::class,
        ]);

        $event->addAction(FeerCampaignEvents::ACTION_CREATE_COORDINATOR_TASK, [
            'label'          => 'mautic.feercampaign.action.task',
            'description'    => 'mautic.feercampaign.action.task.descr',
            'batchEventName' => FeerCampaignEvents::CREATE_COORDINATOR_TASK,
            'formType'       => CreateCoordinatorTaskActionType::class,
        ]);

        $event->addAction(FeerCampaignEvents::ACTION_SEND_CUSTOM_SMS, [
            'label'          => 'mautic.feercampaign.action.sms',
            'description'    => 'mautic.feercampaign.action.sms.descr',
            'batchEventName' => FeerCampaignEvents::SEND_CUSTOM_SMS,
            'formType'       => SendCustomSmsActionType::class,
            'formTheme'      => '@FeerCampaign/FormTheme/sms_action.html.twig',
        ]);
    }

    public function onGenerateCertificate(PendingEvent $event): void
    {
        if (!$this->config->isSzoConfigured()) {
            $event->failAll('Integracja FEER (SZO) nie jest skonfigurowana: uzupełnij adres API i sekret w Ustawienia → Wtyczki.');

            return;
        }

        $this->queue($event, static fn (int $leadId, int $campaignId, int $eventId, array $p): GenerateCertificateMessage => new GenerateCertificateMessage(
            $leadId,
            $campaignId,
            $eventId,
            trim((string) ($p['template_code'] ?? '')),
            (string) ($p['training_title'] ?? ''),
            (string) ($p['target_url_field'] ?? ''),
        ), static fn (array $p): ?string => ('' === trim((string) ($p['template_code'] ?? '')) || '' === (string) ($p['target_url_field'] ?? ''))
            ? 'Akcja nie ma kodu szablonu albo pola na link.' : null);
    }

    public function onCreateCoordinatorTask(PendingEvent $event): void
    {
        if (!$this->config->isSzoConfigured()) {
            $event->failAll('Integracja FEER (SZO) nie jest skonfigurowana: uzupełnij adres API i sekret w Ustawienia → Wtyczki.');

            return;
        }

        $this->queue($event, static function (int $leadId, int $campaignId, int $eventId, array $p): CreateCoordinatorTaskMessage {
            $assignee = trim((string) ($p['assignee_email'] ?? ''));

            return new CreateCoordinatorTaskMessage(
                $leadId,
                $campaignId,
                $eventId,
                (string) ($p['task_type'] ?? 'phone_call'),
                (string) ($p['priority'] ?? 'normal'),
                '' !== $assignee ? $assignee : null,
                (string) ($p['note_template'] ?? ''),
            );
        }, static fn (array $p): ?string => '' === trim((string) ($p['note_template'] ?? '')) ? 'Akcja nie ma treści notatki.' : null);
    }

    public function onSendCustomSms(PendingEvent $event): void
    {
        if (!$this->config->isSmsConfigured()) {
            $event->failAll('Bramka SMS FEER nie jest skonfigurowana: uzupełnij adres bramki i token w Ustawienia → Wtyczki.');

            return;
        }

        $this->queue($event, static function (int $leadId, int $campaignId, int $eventId, array $p): SendCustomSmsMessage {
            $sender = trim((string) ($p['sender_name'] ?? ''));

            return new SendCustomSmsMessage(
                $leadId,
                $campaignId,
                $eventId,
                (string) ($p['message'] ?? ''),
                (bool) ($p['strip_diacritics'] ?? true),
                '' !== $sender ? $sender : null,
            );
        }, static fn (array $p): ?string => '' === trim((string) ($p['message'] ?? '')) ? 'Akcja nie ma treści SMS.' : null);
    }

    /**
     * Wspólna obsługa: dla każdego oczekującego kontaktu jeden komunikat w kolejce, potem pass/fail.
     *
     * @param callable(int, int, int, array<string, mixed>): object $factory
     * @param callable(array<string, mixed>): ?string               $validator zwraca powód błędu konfiguracji akcji
     */
    private function queue(PendingEvent $event, callable $factory, callable $validator): void
    {
        $campaignEvent = $event->getEvent();
        $properties    = $this->properties($campaignEvent->getProperties());

        if (null !== ($error = $validator($properties))) {
            $event->failAll($error);

            return;
        }

        $campaignId = (int) $campaignEvent->getCampaign()->getId();
        $eventId    = (int) $campaignEvent->getId();

        /** @var LeadEventLog $log */
        foreach ($event->getPending() as $log) {
            $lead = $log->getLead();

            try {
                $this->bus->dispatch($factory((int) $lead->getId(), $campaignId, $eventId, $properties));
                $event->pass($log);
            } catch (\Throwable $e) {
                $this->logger->error('FEER: nie udało się dodać zadania do kolejki', [
                    'lead'      => $lead->getId(),
                    'event'     => $eventId,
                    'exception' => $e,
                ]);
                // Mautic ponowi ten krok kampanii później.
                $event->fail($log, 'Nie udało się dodać do kolejki: '.$e->getMessage());
            }
        }
    }

    /**
     * @param array<string, mixed>|null $properties
     *
     * @return array<string, mixed>
     */
    private function properties(?array $properties): array
    {
        $properties ??= [];

        // Starsze zapisy zdarzeń trzymają dane formularza pod kluczem „properties”.
        if (isset($properties['properties']) && is_array($properties['properties'])) {
            $properties = $properties['properties'] + $properties;
        }

        return $properties;
    }
}
