<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Akcja kampanii „Utwórz zadanie dla koordynatora”.
 *
 * @extends AbstractType<array<string, mixed>>
 */
class CreateCoordinatorTaskActionType extends AbstractType
{
    public const TASK_TYPES = [
        'mautic.feercampaign.task.type.phone_call'         => 'phone_call',
        'mautic.feercampaign.task.type.doc_verification'   => 'doc_verification',
        'mautic.feercampaign.task.type.attendance_confirm' => 'attendance_confirm',
    ];

    public const PRIORITIES = [
        'mautic.feercampaign.task.priority.normal' => 'normal',
        'mautic.feercampaign.task.priority.urgent' => 'urgent',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('task_type', ChoiceType::class, [
            'label'       => 'mautic.feercampaign.task.type',
            'label_attr'  => ['class' => 'control-label'],
            'required'    => true,
            'choices'     => self::TASK_TYPES,
            'attr'        => ['class' => 'form-control'],
            'constraints' => [new NotBlank(['message' => 'mautic.core.value.required']), new Choice(['choices' => array_values(self::TASK_TYPES)])],
        ]);

        $builder->add('priority', ChoiceType::class, [
            'label'       => 'mautic.feercampaign.task.priority',
            'label_attr'  => ['class' => 'control-label'],
            'required'    => true,
            'choices'     => self::PRIORITIES,
            'data'        => $options['data']['priority'] ?? 'normal',
            'attr'        => ['class' => 'form-control'],
            'constraints' => [new NotBlank(['message' => 'mautic.core.value.required']), new Choice(['choices' => array_values(self::PRIORITIES)])],
        ]);

        $builder->add('assignee_email', EmailType::class, [
            'label'       => 'mautic.feercampaign.task.assignee_email',
            'label_attr'  => ['class' => 'control-label'],
            'help'        => 'mautic.feercampaign.task.assignee_email.help',
            'required'    => false,
            'attr'        => ['class' => 'form-control', 'autocomplete' => 'off', 'inputmode' => 'email'],
            'constraints' => [new Email(['message' => 'mautic.feercampaign.email.invalid'])],
        ]);

        $builder->add('note_template', TextareaType::class, [
            'label'       => 'mautic.feercampaign.task.note_template',
            'label_attr'  => ['class' => 'control-label'],
            'help'        => 'mautic.feercampaign.task.note_template.help',
            'required'    => true,
            'attr'        => ['class' => 'form-control', 'rows' => 5, 'maxlength' => 5000],
            'constraints' => [new NotBlank(['message' => 'mautic.core.value.required']), new Length(['max' => 5000])],
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'feer_task_action';
    }
}
