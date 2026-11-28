<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\Form\Type;

use Mautic\LeadBundle\Model\FieldModel;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Akcja kampanii „Wygeneruj i wyślij zaświadczenie”.
 *
 * @extends AbstractType<array<string, mixed>>
 */
class GenerateCertificateActionType extends AbstractType
{
    public function __construct(private FieldModel $fieldModel)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('template_code', TextType::class, [
            'label'       => 'mautic.feercampaign.certificate.template_code',
            'label_attr'  => ['class' => 'control-label'],
            'help'        => 'mautic.feercampaign.certificate.template_code.help',
            'required'    => true,
            'attr'        => ['class' => 'form-control', 'maxlength' => 64, 'autocomplete' => 'off'],
            'constraints' => [
                new NotBlank(['message' => 'mautic.core.value.required']),
                new Length(['max' => 64]),
                new Regex(['pattern' => '/^[A-Za-z0-9_\-]+$/', 'message' => 'mautic.feercampaign.certificate.template_code.invalid']),
            ],
        ]);

        $builder->add('training_title', TextType::class, [
            'label'       => 'mautic.feercampaign.certificate.training_title',
            'label_attr'  => ['class' => 'control-label'],
            'help'        => 'mautic.feercampaign.tokens.help',
            'required'    => true,
            'attr'        => ['class' => 'form-control', 'maxlength' => 255],
            'constraints' => [
                new NotBlank(['message' => 'mautic.core.value.required']),
                new Length(['max' => 255]),
            ],
        ]);

        $choices = $this->getUrlFieldChoices();

        $builder->add('target_url_field', ChoiceType::class, [
            'label'       => 'mautic.feercampaign.certificate.target_url_field',
            'label_attr'  => ['class' => 'control-label'],
            'help'        => [] === $choices ? 'mautic.feercampaign.certificate.target_url_field.none' : 'mautic.feercampaign.certificate.target_url_field.help',
            'required'    => true,
            'choices'     => $choices,
            'placeholder' => 'mautic.feercampaign.choose',
            'attr'        => ['class' => 'form-control'],
            'constraints' => [
                new NotBlank(['message' => 'mautic.core.value.required']),
                new Choice(['choices' => array_values($choices)]),
            ],
        ]);
    }

    /**
     * Własne (niestandardowe) pola kontaktu typu text lub url: etykieta (alias) => alias.
     *
     * @return array<string, string>
     */
    private function getUrlFieldChoices(): array
    {
        $fields = $this->fieldModel->getFieldsProperties([
            'object'      => 'lead',
            'type'        => ['text', 'url'],
            'isFixed'     => false,
            'isPublished' => true,
        ]);

        $choices = [];
        foreach ($fields as $alias => $field) {
            $choices[sprintf('%s (%s)', $field['label'], $alias)] = (string) $alias;
        }
        ksort($choices, SORT_NATURAL | SORT_FLAG_CASE);

        return $choices;
    }

    public function getBlockPrefix(): string
    {
        return 'feer_certificate_action';
    }
}
