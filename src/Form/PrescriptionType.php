<?php

namespace App\Form;

use App\Entity\Doctor;
use App\Entity\Patient;
use App\Entity\Prescription;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PrescriptionType extends AbstractType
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
            ->add('medication', TextType::class, [
                'label' => 'Лекарство',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Название лекарственного препарата'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('dosage', TextType::class, [
                'label' => 'Дозировка',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Например: 1 таблетка 3 раза в день'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('quantity', TextType::class, [
                'label' => 'Количество',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Например: 30 таблеток'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('instructions', TextareaType::class, [
                'label' => 'Инструкции',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 3,
                    'placeholder' => 'Дополнительные инструкции по применению'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('validFrom', DateType::class, [
                'label' => 'Действует с',
                'widget' => 'single_text',
                'attr' => ['class' => 'form-control'],
                'row_attr' => ['class' => 'mb-3'],
                'data' => new \DateTime()
            ])
            ->add('validTo', DateType::class, [
                'label' => 'Действует до',
                'widget' => 'single_text',
                'attr' => ['class' => 'form-control'],
                'row_attr' => ['class' => 'mb-3'],
                'data' => (new \DateTime())->modify('+30 days')
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Примечания',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 2,
                    'placeholder' => 'Дополнительные примечания'
                ],
                'row_attr' => ['class' => 'mb-3']
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Prescription::class,
        ]);
    }
}