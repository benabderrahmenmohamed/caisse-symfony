<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * The money in the drawer at the start.
 */
class OpenSessionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // A text and not a number: money is never a float
        $builder
            ->add('openingAmount', TextType::class, ['attr' => ['placeholder' => '100.000', 'inputmode' => 'decimal']]);
    }
}
