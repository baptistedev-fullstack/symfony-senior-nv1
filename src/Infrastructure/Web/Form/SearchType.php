<?php

namespace App\Infrastructure\Web\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Le séjour demandé, lu dans l'adresse. Le formulaire vérifie la forme ; les règles sont dans le métier.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class SearchType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('arrivee', DateType::class, [
                'label' => 'Arrivée',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'invalid_message' => 'Date d’arrivée invalide.',
                'constraints' => [new NotBlank(message: 'Indiquez la date d’arrivée.')],
            ])
            ->add('depart', DateType::class, [
                'label' => 'Départ',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'invalid_message' => 'Date de départ invalide.',
                'constraints' => [new NotBlank(message: 'Indiquez la date de départ.')],
            ])
            ->add('personnes', IntegerType::class, [
                'label' => 'Personnes',
                'invalid_message' => 'Nombre de personnes invalide.',
                'constraints' => [new NotBlank(message: 'Indiquez le nombre de personnes.')],
                'attr' => ['min' => 1],
            ]);
    }

    /**
     * Le préfixe tiré du nom de la classe, « search », est celui du champ de recherche de Symfony : le
     * formulaire serait affiché comme un champ texte de plus.
     */
    public function getBlockPrefix(): string
    {
        return 'room_search';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // Une recherche ne change rien : elle se partage et se remet en favori, sans jeton.
        $resolver->setDefaults(['method' => 'GET', 'csrf_protection' => false, 'allow_extra_fields' => true]);
    }
}
