<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\Form\Type;

use MauticPlugin\FeerCampaignBundle\Service\IntegrationConfig;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Akcja kampanii „Wyślij SMS przez własną bramkę”.
 * Licznik znaków dokłada motyw Resources/views/FormTheme/sms_action.html.twig.
 *
 * @extends AbstractType<array<string, mixed>>
 */
class SendCustomSmsActionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('message', TextareaType::class, [
            'label'       => 'mautic.feercampaign.sms.message',
            'label_attr'  => ['class' => 'control-label'],
            'help'        => 'mautic.feercampaign.sms.message.help',
            'required'    => true,
            'attr'        => [
                'class'              => 'form-control',
                'rows'               => 5,
                'maxlength'          => 1000,
                'data-feer-sms-text' => '1',
            ],
            'constraints' => [new NotBlank(['message' => 'mautic.core.value.required']), new Length(['max' => 1000])],
        ]);

        $builder->add('strip_diacritics', CheckboxType::class, [
            'label'      => 'mautic.feercampaign.sms.strip_diacritics',
            'help'       => 'mautic.feercampaign.sms.strip_diacritics.help',
            'required'   => false,
            'data'       => (bool) ($options['data']['strip_diacritics'] ?? true),
            'attr'       => ['data-feer-sms-strip' => '1'],
        ]);

        $builder->add('sender_name', TextType::class, [
            'label'       => 'mautic.feercampaign.sms.sender_name',
            'label_attr'  => ['class' => 'control-label'],
            'help'        => 'mautic.feercampaign.sms.sender_name.help',
            'required'    => false,
            'attr'        => ['class' => 'form-control', 'maxlength' => 11, 'autocomplete' => 'off'],
            'constraints' => [
                new Length(['max' => 11]),
                new Regex(['pattern' => IntegrationConfig::SENDER_PATTERN, 'message' => 'mautic.feercampaign.sender.invalid']),
            ],
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'feer_sms_action';
    }
}
