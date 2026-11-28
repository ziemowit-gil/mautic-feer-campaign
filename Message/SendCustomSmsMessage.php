<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\Message;

/**
 * Zlecenie wysłania SMS przez własną bramkę (obsługa: SendCustomSmsHandler).
 */
final readonly class SendCustomSmsMessage
{
    public function __construct(
        public int $leadId,
        public int $campaignId,
        public int $campaignEventId,
        public string $message,
        public bool $stripDiacritics,
        public ?string $senderName,
    ) {
    }

    public function getIdempotencyKey(): string
    {
        return hash('sha256', 'sms:'.$this->leadId.':'.$this->campaignId.':'.$this->campaignEventId);
    }
}
