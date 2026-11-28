<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\EventListener;

use Mautic\CoreBundle\Translation\Translator;
use Mautic\LeadBundle\Entity\LeadEventLogRepository;
use Mautic\LeadBundle\Event\LeadTimelineEvent;
use Mautic\LeadBundle\EventListener\TimelineEventLogTrait;
use Mautic\LeadBundle\LeadEvents;
use MauticPlugin\FeerCampaignBundle\FeerCampaignEvents;
use MauticPlugin\FeerCampaignBundle\Service\ContactHistory;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Pokazuje wpisy wtyczki (zaświadczenia, zadania, SMS) na osi czasu kontaktu.
 */
class TimelineSubscriber implements EventSubscriberInterface
{
    use TimelineEventLogTrait;

    private const TEMPLATE = '@FeerCampaign/Timeline/details.html.twig';

    public function __construct(Translator $translator, LeadEventLogRepository $leadEventLogRepository)
    {
        $this->translator         = $translator;
        $this->eventLogRepository = $leadEventLogRepository;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LeadEvents::TIMELINE_ON_GENERATE => ['onTimelineGenerate', 0],
        ];
    }

    public function onTimelineGenerate(LeadTimelineEvent $event): void
    {
        $this->addEvents($event, 'feercampaign.certificate', 'mautic.feercampaign.timeline.certificate', 'ri-award-line',
            FeerCampaignEvents::LOG_BUNDLE, ContactHistory::OBJECT_CERTIFICATE, null, self::TEMPLATE);

        $this->addEvents($event, 'feercampaign.task', 'mautic.feercampaign.timeline.task', 'ri-task-line',
            FeerCampaignEvents::LOG_BUNDLE, ContactHistory::OBJECT_TASK, null, self::TEMPLATE);

        $this->addEvents($event, 'feercampaign.sms', 'mautic.feercampaign.timeline.sms', 'ri-message-2-line',
            FeerCampaignEvents::LOG_BUNDLE, ContactHistory::OBJECT_SMS, null, self::TEMPLATE);
    }
}
