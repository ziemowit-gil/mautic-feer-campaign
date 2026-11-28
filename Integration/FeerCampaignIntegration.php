<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\Integration;

use Mautic\PluginBundle\Integration\AbstractIntegration;
use MauticPlugin\FeerCampaignBundle\Service\IntegrationConfig;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Validator\Constraints\Url;

/**
 * Karta „FEER – Integracja SZO i SMS” w Ustawienia → Wtyczki.
 *
 * Wszystko z zakładki „Klucze” Mautic zapisuje zaszyfrowane (EncryptionHelper).
 * Żadne pole nie jest wymagane przy zapisie: SMS i SZO można konfigurować niezależnie,
 * a brak ustawień zgłasza dopiero akcja kampanii, która ich potrzebuje.
 */
class FeerCampaignIntegration extends AbstractIntegration
{
    public const NAME = 'FeerCampaign';

    public function getName(): string
    {
        return self::NAME;
    }

    public function getDisplayName(): string
    {
        return 'FEER – Integracja SZO i SMS';
    }

    public function getIcon(): string
    {
        return 'plugins/FeerCampaignBundle/Assets/img/feer.svg';
    }

    public function getAuthenticationType(): string
    {
        return 'none';
    }

    /**
     * @return array<string, string>
     */
    public function getRequiredKeyFields(): array
    {
        // Wszystkie pola dokłada appendToForm() jako opcjonalne — wymagane klucze Mautic
        // blokowałyby zapis samej bramki SMS, dopóki SZO nie jest gotowe.
        return [];
    }

    /**
     * Sekrety: pole hasła, puste przy zapisie = zostaje poprzednia wartość.
     *
     * @return string[]
     */
    public function getSecretKeys(): array
    {
        return [
            IntegrationConfig::SZO_HMAC_SECRET,
            IntegrationConfig::SMS_API_TOKEN,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function getFormNotes($section): array
    {
        if ('authorization' === $section) {
            // Mautic nie tłumaczy notek (PluginController przekazuje je wprost do szablonu).
            return [$this->translator->trans('mautic.feercampaign.config.notes'), 'info'];
        }

        return parent::getFormNotes($section);
    }

    /**
     * @param \Symfony\Component\Form\FormBuilderInterface $builder
     * @param array<string, mixed>                         $data
     * @param string                                       $formArea
     */
    public function appendToForm(&$builder, $data, $formArea): void
    {
        if ('keys' !== $formArea) {
            return;
        }

        $builder->add(IntegrationConfig::SMS_GATEWAY_FORMAT, ChoiceType::class, [
            'label'      => 'mautic.feercampaign.config.sms_gateway_format',
            'label_attr' => ['class' => 'control-label'],
            'help'       => 'mautic.feercampaign.config.sms_gateway_format.help',
            'required'   => true,
            'expanded'   => false,
            'choices'    => [
                'mautic.feercampaign.config.sms_gateway_format.serwersms' => IntegrationConfig::FORMAT_SERWERSMS,
                'mautic.feercampaign.config.sms_gateway_format.json'      => IntegrationConfig::FORMAT_JSON,
            ],
            'data'       => $data[IntegrationConfig::SMS_GATEWAY_FORMAT] ?? IntegrationConfig::FORMAT_SERWERSMS,
            'attr'       => ['class' => 'form-control'],
        ]);

        $builder->add(IntegrationConfig::SMS_API_TOKEN, PasswordType::class, [
            'label'      => 'mautic.feercampaign.config.sms_api_token',
            'label_attr' => ['class' => 'control-label'],
            'help'       => 'mautic.feercampaign.config.sms_api_token.help',
            'required'   => false,
            'attr'       => ['class' => 'form-control', 'autocomplete' => 'off', 'placeholder' => '**************'],
        ]);

        $builder->add(IntegrationConfig::SMS_DEFAULT_SENDER, TextType::class, [
            'label'       => 'mautic.feercampaign.config.sms_default_sender',
            'label_attr'  => ['class' => 'control-label'],
            'help'        => 'mautic.feercampaign.config.sms_default_sender.help',
            'required'    => false,
            'attr'        => ['class' => 'form-control', 'maxlength' => 11, 'autocomplete' => 'off'],
            'constraints' => [
                new Length(['max' => 11]),
                new Regex(['pattern' => IntegrationConfig::SENDER_PATTERN, 'message' => 'mautic.feercampaign.sender.invalid']),
            ],
        ]);

        $builder->add(IntegrationConfig::SMS_TEST_MODE, ChoiceType::class, [
            'label'      => 'mautic.feercampaign.config.sms_test_mode',
            'label_attr' => ['class' => 'control-label'],
            'help'       => 'mautic.feercampaign.config.sms_test_mode.help',
            'required'   => true,
            'expanded'   => false,
            'choices'    => [
                'mautic.feercampaign.config.no'  => '0',
                'mautic.feercampaign.config.yes' => '1',
            ],
            'data'       => (string) ($data[IntegrationConfig::SMS_TEST_MODE] ?? '0'),
            'attr'       => ['class' => 'form-control'],
        ]);

        $builder->add(IntegrationConfig::SMS_GATEWAY_URL, UrlType::class, [
            'label'            => 'mautic.feercampaign.config.sms_gateway_url',
            'label_attr'       => ['class' => 'control-label'],
            'help'             => 'mautic.feercampaign.config.sms_gateway_url.help',
            'required'         => false,
            'default_protocol' => 'https',
            'attr'             => ['class' => 'form-control', 'autocomplete' => 'off', 'inputmode' => 'url', 'placeholder' => IntegrationConfig::SERWERSMS_URL],
            'constraints'      => [new Url(['protocols' => ['https'], 'message' => 'mautic.feercampaign.config.https_required'])],
        ]);

        $builder->add(IntegrationConfig::SZO_API_BASE_URL, UrlType::class, [
            'label'            => 'mautic.feercampaign.config.szo_api_base_url',
            'label_attr'       => ['class' => 'control-label'],
            'help'             => 'mautic.feercampaign.config.szo_api_base_url.help',
            'required'         => false,
            'default_protocol' => 'https',
            'attr'             => ['class' => 'form-control', 'autocomplete' => 'off', 'inputmode' => 'url'],
            'constraints'      => [new Url(['protocols' => ['https'], 'message' => 'mautic.feercampaign.config.https_required'])],
        ]);

        $builder->add(IntegrationConfig::SZO_HMAC_SECRET, PasswordType::class, [
            'label'      => 'mautic.feercampaign.config.szo_hmac_secret',
            'label_attr' => ['class' => 'control-label'],
            'help'       => 'mautic.feercampaign.config.szo_hmac_secret.help',
            'required'   => false,
            'attr'       => ['class' => 'form-control', 'autocomplete' => 'off', 'placeholder' => '**************'],
        ]);
    }
}
