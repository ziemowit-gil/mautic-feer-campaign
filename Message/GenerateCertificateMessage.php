<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\Message;

/**
 * Zlecenie wygenerowania zaświadczenia w SZO (obsługa: GenerateCertificateHandler).
 */
final readonly class GenerateCertificateMessage
{
    public function __construct(
        public int $leadId,
        public int $campaignId,
        public int $campaignEventId,
        public string $templateCode,
        public string $trainingTitle,
        public string $targetUrlField,
    ) {
    }

    /**
     * Ten sam kontakt + kampania + krok = ten sam klucz, więc SZO nie wystawi duplikatu.
     */
    public function getIdempotencyKey(): string
    {
        return hash('sha256', $this->leadId.':'.$this->campaignId.':'.$this->campaignEventId);
    }
}
