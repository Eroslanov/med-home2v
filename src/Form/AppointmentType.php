<?php

namespace App\Form;

use App\Entity\Appointment;
use App\Entity\Doctor;
use App\Entity\Patient;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class AppointmentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('patient', EntityType::class, [
                'label' => 'Пациент',
                'class' => Patient::class,
                'choice_label' => function(Patient $patient) {
                    return $patient->getFullName() . ' (' . $patient->getMedicalNumber() . ')';
                },
                'attr' => ['class' => 'form-select'],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('doctor', EntityType::class, [
                'label' => 'Врач',
                'class' => Doctor::class,
                'choice_label' => function(Doctor $doctor) {
                    return $doctor->getFullName() . ' - ' . $doctor->getSpecialization();
                },
                'attr' => ['class' => 'form-select'],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('datetime', DateTimeType::class, [
                'label' => 'Дата и время приема',
                'widget' => 'single_text',
                'html5' => false,
                'attr' => [
                    'class' => 'form-control datetimepicker',
                    'autocomplete' => 'off'
                ],
                'row_attr' => ['class' => 'mb-3'],
                'format' => 'yyyy-MM-dd HH:mm'
            ])
            ->add('status', ChoiceType::class, [
                'label' => 'Статус',
                'choices' => [
                    'Запланирован' => 'scheduled',
                    'Завершен' => 'completed',
                    'Отменен' => 'cancelled',
                    'Не явился' => 'no_show'
                ],
                'attr' => ['class' => 'form-select'],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('reason', TextareaType::class, [
                'label' => 'Причина визита',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 2,
                    'placeholder' => 'Опишите причину обращения'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Примечания',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 3,
                    'placeholder' => 'Дополнительная информация о приеме'
                ],
                'row_attr' => ['class' => 'mb-3']
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Appointment::class,
        ]);
    }
}