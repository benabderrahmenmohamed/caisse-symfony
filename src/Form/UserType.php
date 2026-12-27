<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class UserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('username', TextType::class)
            ->add('email', EmailType::class)
            ->add('password', PasswordType::class, [
                'label' => $options['is_new'] ? 'Password (8 to 72 characters)' : 'New password (empty = keep the old one)',
                'required' => $options['is_new'],
                'attr' => ['autocomplete' => 'new-password'],
            ])
            // multiple + expanded = checkboxes
            ->add('roles', ChoiceType::class, [
                'choices' => ['Admin' => 'ROLE_ADMIN', 'Waiter' => 'ROLE_WAITER', 'Cashier' => 'ROLE_CASHIER'],
                'multiple' => true,
                'expanded' => true,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // Our own option: true to create, false to edit
        $resolver->setDefaults(['is_new' => true]);
    }
}
