<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\MessageHandler;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Model\LeadModel;
use MauticPlugin\FeerCampaignBundle\Exception\ApiException;
use MauticPlugin\FeerCampaignBundle\Exception\ConfigurationException;
use MauticPlugin\FeerCampaignBundle\Message\CreateCoordinatorTaskMessage;
use MauticPlugin\FeerCampaignBundle\Service\ContactHistory;
use MauticPlugin\FeerCampaignBundle\Service\ContactTokens;
use MauticPlugin\FeerCampaignBundle\Service\SzoApiClient;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class CreateCoordinatorTaskHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LeadModel $leadModel,
        private SzoApiClient $szoApiClient,
        private ContactTokens $contactTokens,
        private ContactHistory $history,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws ApiException gdy błąd jest przejściowy — Messenger ponowi próbę
     */
    public function __invoke(CreateCoordinatorTaskMessage $message): void
    {
        $this->entityManager->clear();

        $lead = $this->leadModel->getEntity($message->leadId);
        if (!$lead instanceof Lead || !$lead->getId()) {
            $this->logger->warning('FEER zadanie: kontakt nie istnieje', ['lead' => $message->leadId]);

            return;
        }

        $note    = trim($this->contactTokens->render($message->noteTemplate, $lead));
        $baseLog = [
            'task_type'      => $message->taskType,
            'priority'       => $message->priority,
            'assignee_email' => $message->assigneeEmail,
            'note'           => $note,
            'campaign_id'    => $message->campaignId,
        ];

        try {
            $response = $this->szoApiClient->post('tasks/create', [
                'idempotency_key' => $message->getIdempotencyKey(),
                'lead'            => [
                    'id'        => (int) $lead->getId(),
                    'email'     => (string) $lead->getEmail(),
                    'firstname' => (string) $lead->getFirstname(),
                    'lastname'  => (string) $lead->getLastname(),
                    'phone'     => (string) $lead->getFieldValue('phone'),
                    'mobile'    => (string) $lead->getFieldValue('mobile'),
                ],
                'task_type'      => $message->taskType,
                'priority'       => $message->priority,
                'assignee_email' => $message->assigneeEmail,
                'note'           => $note,
            ], $message->getIdempotencyKey());
        } catch (ConfigurationException $e) {
            $this->fail($lead, $message, $baseLog, $e->getMessage());

            return;
        } catch (ApiException $e) {
            if ($e->isRecoverable()) {
                $this->logger->warning('FEER zadanie: ponowię później', ['lead' => $lead->getId(), 'error' => $e->getMessage()]);

                throw $e;
            }
            $this->fail($lead, $message, $baseLog, $e->getMessage());

            return;
        }

        $taskId = $response['task_id'] ?? null;
        if (null === $taskId || '' === (string) $taskId) {
            $this->fail($lead, $message, $baseLog, 'SZO nie zwróciło task_id.');

            return;
        }

        $this->history->log($lead, ContactHistory::OBJECT_TASK, ContactHistory::ACTION_SUCCESS, $baseLog + [
            'task_id'            => (string) $taskId,
            'object_description' => (string) $taskId,
        ], $message->campaignEventId);
    }

    /**
     * @param array<string, mixed> $baseLog
     */
    private function fail(Lead $lead, CreateCoordinatorTaskMessage $message, array $baseLog, string $error): void
    {
        $this->logger->error('FEER zadanie: nieudane', ['lead' => $lead->getId(), 'error' => $error]);
        $this->history->log($lead, ContactHistory::OBJECT_TASK, ContactHistory::ACTION_FAILED, $baseLog + ['error' => $error], $message->campaignEventId);
    }
}
