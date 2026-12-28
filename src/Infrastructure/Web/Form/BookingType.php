<?php

namespace App\Infrastructure\Web\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Le séjour vient de l'adresse (SearchType) : il ne reste que le nom à saisir.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class BookingType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('nom', TextType::class, [
            'label' => 'Votre nom',
            'invalid_message' => 'Nom invalide.',
            'constraints' => [new NotBlank(message: 'Indiquez votre nom.')],
            'attr' => ['maxlength' => 100, 'autocomplete' => 'name'],
        ]);
    }
}
