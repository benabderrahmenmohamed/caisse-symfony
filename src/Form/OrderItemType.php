<?php

namespace App\Form;

use App\Service\ProductService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;

class OrderItemType extends AbstractType
{
    public function __construct(private ProductService $productService)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // The available products, with their id as the key
        $products = [];

        foreach ($this->productService->findAll() as $product) {
            if ($product->isAvailable()) {
                $products[$product->getId()] = $product;
            }
        }

        $builder
            // The user sees "Espresso - 2.500", and the service receives only the id
            ->add('productId', ChoiceType::class, [
                'label' => 'Product',
                'choices' => array_keys($products),
                'choice_label' => fn (int $id) => $products[$id]->getName().' - '.$products[$id]->getPrice(),
                'group_by' => fn (int $id) => $products[$id]->getCategory()->getTitle(),
                'placeholder' => 'Choose a product',
                'invalid_message' => 'This product is not available.',
            ])
            ->add('quantity', IntegerType::class, ['attr' => ['min' => 1, 'max' => 100]]);
    }
}
