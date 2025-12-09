<?php

namespace App\Form;

use App\Entity\Doctor;
use App\Entity\MedicalRecord;
use App\Entity\Patient;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class MedicalRecordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('patient', EntityType::class, [
                'label' => 'Пациент',
                'class' => Patient::class,
                'choice_label' => 'fullName',
                'attr' => ['class' => 'form-select'],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('doctor', EntityType::class, [
                'label' => 'Врач',
                'class' => Doctor::class,
                'choice_label' => 'fullName',
                'attr' => ['class' => 'form-select'],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('recordType', ChoiceType::class, [
                'label' => 'Тип записи',
                'choices' => [
                    'Диагноз' => 'diagnosis',
                    'Процедура' => 'procedure',
                    'Назначение' => 'prescription',
                    'Лабораторный результат' => 'lab_result',
                    'Общая запись' => 'note'
                ],
                'attr' => ['class' => 'form-select'],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('title', TextType::class, [
                'label' => 'Заголовок',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Краткое описание записи'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Описание',
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 4,
                    'placeholder' => 'Подробное описание'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('treatment', TextareaType::class, [
                'label' => 'Лечение/Назначения',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 3,
                    'placeholder' => 'Рекомендации по лечению'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('visitDate', DateType::class, [
                'label' => 'Дата визита',
                'widget' => 'single_text',
                'attr' => ['class' => 'form-control'],
                'row_attr' => ['class' => 'mb-3'],
                'data' => new \DateTime()
            ])
            ->add('nextVisitDate', DateType::class, [
                'label' => 'Дата следующего визита',
                'required' => false,
                'widget' => 'single_text',
                'attr' => ['class' => 'form-control'],
                'row_attr' => ['class' => 'mb-3']
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MedicalRecord::class,
        ]);
    }
}