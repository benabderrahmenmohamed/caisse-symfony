<?php

namespace App\Form;

use App\Service\CategoryService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

class ProductType extends AbstractType
{
    public function __construct(private CategoryService $categoryService)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Example: [1 => 'Drinks', 2 => 'Cakes']
        $titles = [];

        foreach ($this->categoryService->findAll() as $category) {
            $titles[$category->getId()] = $category->getTitle();
        }

        $builder
            ->add('name', TextType::class)
            // A text and not a number: a price is never a float
            ->add('price', TextType::class, ['attr' => ['placeholder' => '2.500', 'inputmode' => 'decimal']])
            ->add('description', TextType::class, ['required' => false])
            // The user sees the title, and the service receives the id
            ->add('categoryId', ChoiceType::class, [
                'label' => 'Category',
                'choices' => array_keys($titles),
                'choice_label' => fn (int $id) => $titles[$id],
                'placeholder' => 'Choose a category',
            ])
            ->add('available', CheckboxType::class, ['required' => false]);
    }
}
