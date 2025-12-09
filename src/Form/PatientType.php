<?php

namespace App\Form;

use App\Entity\Patient;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PatientType extends AbstractType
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
            ->add('birthDate', DateType::class, [
                'label' => 'Дата рождения',
                'widget' => 'single_text',
                'attr' => [
                    'class' => 'form-control',
                    'type' => 'date'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('gender', ChoiceType::class, [
                'label' => 'Пол',
                'choices' => [
                    'Мужской' => 'male',
                    'Женский' => 'female',
                    'Другой' => 'other'
                ],
                'attr' => ['class' => 'form-select'],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('phone', TextType::class, [
                'label' => 'Телефон',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => '+7 (XXX) XXX-XX-XX'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'example@mail.ru'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('medicalNumber', TextType::class, [
                'label' => 'Медицинский номер',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Уникальный идентификатор пациента'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('address', TextareaType::class, [
                'label' => 'Адрес',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 2,
                    'placeholder' => 'Город, улица, дом, квартира'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('allergies', TextareaType::class, [
                'label' => 'Аллергии',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 2,
                    'placeholder' => 'Перечислите известные аллергии'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('chronicDiseases', TextareaType::class, [
                'label' => 'Хронические заболевания',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 2,
                    'placeholder' => 'Перечислите хронические заболевания'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Примечания',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 3,
                    'placeholder' => 'Дополнительная информация о пациенте'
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
            'data_class' => Patient::class,
        ]);
    }
}