<?php

namespace App\Form;

use App\Entity\Invoice;
use App\Entity\Patient;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class InvoiceType extends AbstractType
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
            ->add('amount', MoneyType::class, [
                'label' => 'Сумма',
                'currency' => 'RUB',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => '0.00'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('taxAmount', MoneyType::class, [
                'label' => 'Налог',
                'currency' => 'RUB',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => '0.00'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('discountAmount', MoneyType::class, [
                'label' => 'Скидка',
                'currency' => 'RUB',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => '0.00'
                ],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('status', ChoiceType::class, [
                'label' => 'Статус',
                'choices' => [
                    'Черновик' => 'draft',
                    'Выставлен' => 'issued',
                    'Оплачен' => 'paid',
                    'Просрочен' => 'overdue',
                    'Отменен' => 'cancelled'
                ],
                'attr' => ['class' => 'form-select'],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('issueDate', DateType::class, [
                'label' => 'Дата выставления',
                'widget' => 'single_text',
                'attr' => ['class' => 'form-control'],
                'row_attr' => ['class' => 'mb-3'],
                'data' => new \DateTime()
            ])
            ->add('dueDate', DateType::class, [
                'label' => 'Срок оплаты',
                'widget' => 'single_text',
                'attr' => ['class' => 'form-control'],
                'row_attr' => ['class' => 'mb-3'],
                'data' => (new \DateTime())->modify('+30 days')
            ])
            ->add('paymentMethod', ChoiceType::class, [
                'label' => 'Способ оплаты',
                'required' => false,
                'choices' => [
                    'Наличные' => 'cash',
                    'Банковская карта' => 'card',
                    'Банковский перевод' => 'bank_transfer',
                    'Страховая компания' => 'insurance',
                    'Онлайн-платеж' => 'online'
                ],
                'attr' => ['class' => 'form-select'],
                'row_attr' => ['class' => 'mb-3']
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Описание',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 3,
                    'placeholder' => 'Описание услуг/товаров'
                ],
                'row_attr' => ['class' => 'mb-3']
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
            'data_class' => Invoice::class,
        ]);
    }
}