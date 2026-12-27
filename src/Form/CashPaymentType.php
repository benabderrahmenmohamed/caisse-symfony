<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Cash: the customer gives money, and we give back the change.
 */
class CashPaymentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // A text and not a number: money is never a float
        $builder
            ->add('amount', TextType::class, ['attr' => ['inputmode' => 'decimal']])
            ->add('amountGiven', TextType::class, ['attr' => ['inputmode' => 'decimal']]);
    }
}
