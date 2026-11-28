<?php

declare(strict_types=1);

return [
    'name'        => 'FEER – Integracja SZO i SMS',
    'description' => 'Akcje kampanii: zaświadczenie z SZO, zadanie dla koordynatora w SZO, SMS przez własną bramkę. Żądania HTTP idą przez kolejkę (Symfony Messenger).',
    'version'     => '1.0.0',
    'author'      => 'Fundacja FEER',

    'services' => [
        // Integracja w starym (AbstractIntegration) stylu musi mieć id „mautic.integration.<nazwa małymi literami>”
        // i jawne argumenty — tak samo rejestruje się wbudowane Twilio.
        'integrations' => [
            'mautic.integration.feercampaign' => [
                'class'     => MauticPlugin\FeerCampaignBundle\Integration\FeerCampaignIntegration::class,
                'arguments' => [
                    'event_dispatcher',
                    'mautic.helper.cache_storage',
                    'doctrine.orm.entity_manager',
                    'request_stack',
                    'router',
                    'translator',
                    'monolog.logger.mautic',
                    'mautic.helper.encryption',
                    'mautic.lead.model.lead',
                    'mautic.lead.model.company',
                    'mautic.helper.paths',
                    'mautic.core.model.notification',
                    'mautic.lead.model.field',
                    'mautic.plugin.model.integration_entity',
                    'mautic.lead.model.dnc',
                    'mautic.lead.field.fields_with_unique_identifier',
                ],
            ],
        ],
    ],

];
