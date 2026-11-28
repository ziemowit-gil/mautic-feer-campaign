<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\DependencyInjection;

use MauticPlugin\FeerCampaignBundle\Message\CreateCoordinatorTaskMessage;
use MauticPlugin\FeerCampaignBundle\Message\GenerateCertificateMessage;
use MauticPlugin\FeerCampaignBundle\Message\SendCustomSmsMessage;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

/**
 * Wczytuje Config/services.php i dokłada do Messengera osobny transport „feer_campaign”,
 * żeby żądania do SZO i bramki SMS nie blokowały mautic:campaigns:trigger.
 */
class FeerCampaignExtension extends Extension implements PrependExtensionInterface
{
    public const TRANSPORT = 'feer_campaign';

    /**
     * @param mixed[] $configs
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new PhpFileLoader($container, new FileLocator(__DIR__.'/../Config'));
        $loader->load('services.php');
    }

    public function prepend(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('feer_campaign.messenger_dsn_default')) {
            $container->setParameter('feer_campaign.messenger_dsn_default', 'doctrine://default?queue_name=feer_campaign');
        }

        $container->prependExtensionConfig('framework', [
            'messenger' => [
                'transports' => [
                    self::TRANSPORT => [
                        'dsn'            => '%env(default:feer_campaign.messenger_dsn_default:MAUTIC_MESSENGER_DSN_FEER_CAMPAIGN)%',
                        'retry_strategy' => [
                            'max_retries' => 3,
                            'delay'       => 60000,   // 1 min, potem 3 min, 9 min
                            'multiplier'  => 3,
                            'max_delay'   => 3600000,
                        ],
                    ],
                ],
                'routing' => [
                    GenerateCertificateMessage::class   => self::TRANSPORT,
                    CreateCoordinatorTaskMessage::class => self::TRANSPORT,
                    SendCustomSmsMessage::class         => self::TRANSPORT,
                ],
            ],
        ]);
    }
}
