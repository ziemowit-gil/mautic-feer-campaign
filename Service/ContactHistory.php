<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\Service;

use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Entity\LeadEventLog;
use Mautic\LeadBundle\Entity\LeadEventLogRepository;
use MauticPlugin\FeerCampaignBundle\FeerCampaignEvents;
use Psr\Log\LoggerInterface;

/**
 * Wpisy w historii kontaktu (tabela lead_event_log, widoczne na osi czasu kontaktu).
 *
 * object: certificate | task | sms; action: success | failed | skipped.
 */
class ContactHistory
{
    public const OBJECT_CERTIFICATE = 'certificate';
    public const OBJECT_TASK        = 'task';
    public const OBJECT_SMS         = 'sms';

    public const ACTION_SUCCESS = 'success';
    public const ACTION_FAILED  = 'failed';
    public const ACTION_SKIPPED = 'skipped';

    public function __construct(
        private LeadEventLogRepository $repository,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $properties
     */
    public function log(Lead $lead, string $object, string $action, array $properties, ?int $campaignEventId = null): void
    {
        try {
            $log = new LeadEventLog();
            $log->setLead($lead);
            $log->setBundle(FeerCampaignEvents::LOG_BUNDLE);
            $log->setObject($object);
            $log->setAction($action);
            if (null !== $campaignEventId) {
                $log->setObjectId($campaignEventId);
            }
            $log->setProperties($properties);

            $this->repository->saveEntity($log);
        } catch (\Throwable $e) {
            // Historia nie może zablokować samej akcji.
            $this->logger->error('FEER: nie udało się zapisać historii kontaktu', [
                'lead'      => $lead->getId(),
                'object'    => $object,
                'action'    => $action,
                'exception' => $e,
            ]);
        }
    }
}
