<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle;

/**
 * Nazwy zdarzeń wsadowych (batchEventName) akcji kampanii.
 */
final class FeerCampaignEvents
{
    public const GENERATE_CERTIFICATE      = 'feer.campaign.on_generate_certificate';
    public const CREATE_COORDINATOR_TASK   = 'feer.campaign.on_create_coordinator_task';
    public const SEND_CUSTOM_SMS           = 'feer.campaign.on_send_custom_sms';

    public const ACTION_GENERATE_CERTIFICATE    = 'feer.campaign.generate_certificate';
    public const ACTION_CREATE_COORDINATOR_TASK = 'feer.campaign.create_coordinator_task';
    public const ACTION_SEND_CUSTOM_SMS         = 'feer.campaign.send_custom_sms';

    /** Nazwa „bundle” w tabeli lead_event_log (historia kontaktu). */
    public const LOG_BUNDLE = 'feercampaign';
}
