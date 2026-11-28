<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\MessageHandler;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Model\LeadModel;
use MauticPlugin\FeerCampaignBundle\Exception\ApiException;
use MauticPlugin\FeerCampaignBundle\Exception\ConfigurationException;
use MauticPlugin\FeerCampaignBundle\Message\GenerateCertificateMessage;
use MauticPlugin\FeerCampaignBundle\Service\ContactHistory;
use MauticPlugin\FeerCampaignBundle\Service\ContactTokens;
use MauticPlugin\FeerCampaignBundle\Service\SzoApiClient;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class GenerateCertificateHandler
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
     * @throws ApiException gdy błąd jest przejściowy — Messenger ponowi próbę (retry_strategy transportu)
     */
    public function __invoke(GenerateCertificateMessage $message): void
    {
        // Konsument działa długo: świeże dane kontaktu zamiast kopii z poprzednich komunikatów.
        $this->entityManager->clear();

        $lead = $this->leadModel->getEntity($message->leadId);
        if (!$lead instanceof Lead || !$lead->getId()) {
            $this->logger->warning('FEER zaświadczenie: kontakt nie istnieje', ['lead' => $message->leadId]);

            return;
        }

        $trainingTitle = trim($this->contactTokens->render($message->trainingTitle, $lead));
        $baseLog       = [
            'template_code'  => $message->templateCode,
            'training_title' => $trainingTitle,
            'campaign_id'    => $message->campaignId,
        ];

        try {
            $response = $this->szoApiClient->post('certificates/generate', [
                'idempotency_key' => $message->getIdempotencyKey(),
                'lead'            => [
                    'id'        => (int) $lead->getId(),
                    'email'     => (string) $lead->getEmail(),
                    'firstname' => (string) $lead->getFirstname(),
                    'lastname'  => (string) $lead->getLastname(),
                ],
                'template_code'  => $message->templateCode,
                'training_title' => $trainingTitle,
            ], $message->getIdempotencyKey());
        } catch (ConfigurationException $e) {
            $this->fail($lead, $message, $baseLog, $e->getMessage());

            return;
        } catch (ApiException $e) {
            if ($e->isRecoverable()) {
                $this->logger->warning('FEER zaświadczenie: ponowię później', ['lead' => $lead->getId(), 'error' => $e->getMessage()]);

                throw $e;
            }
            $this->fail($lead, $message, $baseLog, $e->getMessage());

            return;
        }

        $downloadUrl = (string) ($response['download_url'] ?? '');
        if ('ok' !== ($response['status'] ?? null) || !filter_var($downloadUrl, FILTER_VALIDATE_URL)
            || !in_array(strtolower((string) parse_url($downloadUrl, PHP_URL_SCHEME)), ['https', 'http'], true)
        ) {
            $this->fail($lead, $message, $baseLog, 'SZO nie zwróciło statusu „ok” z poprawnym download_url.');

            return;
        }

        $this->leadModel->setFieldValues($lead, [$message->targetUrlField => $downloadUrl], false, false, false);
        $this->leadModel->saveEntity($lead);

        $this->history->log($lead, ContactHistory::OBJECT_CERTIFICATE, ContactHistory::ACTION_SUCCESS, $baseLog + [
            'download_url'       => $downloadUrl,
            'target_field'       => $message->targetUrlField,
            'object_description' => $trainingTitle,
        ], $message->campaignEventId);
    }

    /**
     * @param array<string, mixed> $baseLog
     */
    private function fail(Lead $lead, GenerateCertificateMessage $message, array $baseLog, string $error): void
    {
        $this->logger->error('FEER zaświadczenie: nieudane', ['lead' => $lead->getId(), 'error' => $error]);
        $this->history->log($lead, ContactHistory::OBJECT_CERTIFICATE, ContactHistory::ACTION_FAILED, $baseLog + [
            'error'              => $error,
            'object_description' => $baseLog['training_title'],
        ], $message->campaignEventId);
    }
}
