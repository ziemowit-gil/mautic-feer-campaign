<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\MessageHandler;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\LeadBundle\Entity\DoNotContact as DNC;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Model\DoNotContact;
use Mautic\LeadBundle\Model\LeadModel;
use MauticPlugin\FeerCampaignBundle\Exception\ApiException;
use MauticPlugin\FeerCampaignBundle\Exception\ConfigurationException;
use MauticPlugin\FeerCampaignBundle\Message\SendCustomSmsMessage;
use MauticPlugin\FeerCampaignBundle\Service\ContactHistory;
use MauticPlugin\FeerCampaignBundle\Service\ContactTokens;
use MauticPlugin\FeerCampaignBundle\Service\IntegrationConfig;
use MauticPlugin\FeerCampaignBundle\Service\SmsGatewayClient;
use MauticPlugin\FeerCampaignBundle\Service\SmsText;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class SendCustomSmsHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LeadModel $leadModel,
        private DoNotContact $doNotContact,
        private SmsGatewayClient $gateway,
        private IntegrationConfig $config,
        private ContactTokens $contactTokens,
        private ContactHistory $history,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws ApiException gdy błąd jest przejściowy — Messenger ponowi próbę
     */
    public function __invoke(SendCustomSmsMessage $message): void
    {
        $this->entityManager->clear();
        $this->config->reset();

        $lead = $this->leadModel->getEntity($message->leadId);
        if (!$lead instanceof Lead || !$lead->getId()) {
            $this->logger->warning('FEER SMS: kontakt nie istnieje', ['lead' => $message->leadId]);

            return;
        }

        // 1. Blokada komunikacji (DNC) w kanale SMS — sprawdzana w chwili wysyłki, nie planowania.
        $dncStatus = $this->doNotContact->isContactable($lead, 'sms');
        if (DNC::IS_CONTACTABLE !== (int) $dncStatus) {
            $this->skip($lead, $message, 'Kontakt ma blokadę komunikacji (Do Not Contact) w kanale SMS.', ['dnc_reason' => (int) $dncStatus]);

            return;
        }

        // 2. Numer: najpierw komórka, potem telefon.
        $rawNumber = trim((string) $lead->getFieldValue('mobile'));
        if ('' === $rawNumber) {
            $rawNumber = trim((string) $lead->getFieldValue('phone'));
        }
        if ('' === $rawNumber) {
            $this->skip($lead, $message, 'Kontakt nie ma numeru telefonu (pola mobile i phone są puste).');

            return;
        }

        $to = SmsText::normalizePhone($rawNumber);
        if (null === $to) {
            $this->skip($lead, $message, sprintf('Nie rozpoznano numeru „%s”.', $rawNumber));

            return;
        }

        // 3. Treść.
        $text = trim($this->contactTokens->render($message->message, $lead));
        if ($message->stripDiacritics) {
            $text = SmsText::stripPolishDiacritics($text);
        }
        if ('' === $text) {
            $this->skip($lead, $message, 'Treść SMS po podstawieniu tokenów jest pusta.');

            return;
        }

        $sender = (string) $message->senderName;
        if ('' === $sender || 1 !== preg_match(IntegrationConfig::SENDER_PATTERN, $sender)) {
            $sender = $this->config->getSmsDefaultSender();
        }

        $measure = SmsText::measure($text);
        $baseLog = [
            'to'          => $to,
            'from'        => $sender,
            'message'     => $text,
            'length'      => $measure['length'],
            'parts'       => $measure['parts'],
            'unicode'     => $measure['unicode'],
            'campaign_id' => $message->campaignId,
        ];

        // 4. Wysyłka.
        try {
            $result = $this->gateway->send($to, $sender, $text, $message->getIdempotencyKey());
        } catch (ConfigurationException $e) {
            $this->fail($lead, $message, $baseLog, $e->getMessage());

            return;
        } catch (ApiException $e) {
            if ($e->isRecoverable()) {
                $this->logger->warning('FEER SMS: ponowię później', ['lead' => $lead->getId(), 'error' => $e->getMessage()]);

                throw $e;
            }
            $this->fail($lead, $message, $baseLog, $e->getMessage());

            return;
        }

        $this->history->log($lead, ContactHistory::OBJECT_SMS, ContactHistory::ACTION_SUCCESS, $baseLog + [
            'gateway_message_id' => $result['message_id'],
            'object_description' => $to,
        ], $message->campaignEventId);
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function skip(Lead $lead, SendCustomSmsMessage $message, string $reason, array $extra = []): void
    {
        $this->logger->info('FEER SMS: pominięto', ['lead' => $lead->getId(), 'reason' => $reason]);
        $this->history->log($lead, ContactHistory::OBJECT_SMS, ContactHistory::ACTION_SKIPPED, $extra + [
            'reason'      => $reason,
            'campaign_id' => $message->campaignId,
        ], $message->campaignEventId);
    }

    /**
     * @param array<string, mixed> $baseLog
     */
    private function fail(Lead $lead, SendCustomSmsMessage $message, array $baseLog, string $error): void
    {
        $this->logger->error('FEER SMS: nieudane', ['lead' => $lead->getId(), 'error' => $error]);
        $this->history->log($lead, ContactHistory::OBJECT_SMS, ContactHistory::ACTION_FAILED, $baseLog + ['error' => $error], $message->campaignEventId);
    }
}
