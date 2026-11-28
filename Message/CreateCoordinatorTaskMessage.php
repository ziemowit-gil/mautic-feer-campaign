<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\Message;

/**
 * Zlecenie utworzenia zadania dla koordynatora w SZO (obsługa: CreateCoordinatorTaskHandler).
 */
final readonly class CreateCoordinatorTaskMessage
{
    public function __construct(
        public int $leadId,
        public int $campaignId,
        public int $campaignEventId,
        public string $taskType,
        public string $priority,
        public ?string $assigneeEmail,
        public string $noteTemplate,
    ) {
    }

    public function getIdempotencyKey(): string
    {
        return hash('sha256', 'task:'.$this->leadId.':'.$this->campaignId.':'.$this->campaignEventId);
    }
}
