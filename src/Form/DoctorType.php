<?php

namespace App\Form;

use App\Entity\Doctor;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class DoctorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, [
                'label' => 'Имя',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Введите имя'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('lastName', TextType::class, [
                'label' => 'Фамилия',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Введите фамилию'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('specialization', TextType::class, [
                'label' => 'Специализация',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Например: Терапевт, Хирург'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('licenseNumber', TextType::class, [
                'label' => 'Номер лицензии',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Лицензия на медицинскую практику'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('phone', TextType::class, [
                'label' => 'Телефон',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => '+7 (XXX) XXX-XX-XX'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'doctor@clinic.ru'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('bio', TextareaType::class, [
                'label' => 'Биография',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 4,
                    'placeholder' => 'Образование, опыт работы, достижения'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('isActive', ChoiceType::class, [
                'label' => 'Активен',
                'choices' => [
                    'Да' => true,
                    'Нет' => false
                ],
                'attr' => ['class' => 'form-select'],
                'row_attr' => ['class' => 'mb-3']
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Doctor::class,
        ]);
    }
}