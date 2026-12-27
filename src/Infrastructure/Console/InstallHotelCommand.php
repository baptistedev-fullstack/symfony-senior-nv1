<?php

namespace App\Infrastructure\Console;

use App\Infrastructure\Persistence\RoomCategoryRecord;
use App\Infrastructure\Persistence\RoomRecord;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:hotel:install',
    description: 'Installe les catégories et les chambres qui manquent',
)]
final readonly class InstallHotelCommand
{
    /** Code, nom, capacité, prix par nuit en centimes, première et dernière chambre. */
    private const HOTEL = [
        ['simple', 'Simple', 1, 8000, 1, 4],
        ['double', 'Double', 2, 12000, 11, 16],
        ['familiale', 'Familiale', 4, 18000, 21, 23],
        ['suite', 'Suite', 2, 32000, 31, 31],
    ];

    public function __construct(private EntityManagerInterface $manager)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $categories = 0;
        $rooms = 0;

        foreach (self::HOTEL as [$code, $name, $capacity, $nightlyPriceCents, $firstRoom, $lastRoom]) {
            // Une catégorie déjà là garde son tarif actuel.
            $category = $this->manager->find(RoomCategoryRecord::class, $code);
            if (null === $category) {
                $category = new RoomCategoryRecord($code, $name, $capacity, $nightlyPriceCents);
                $this->manager->persist($category);
                ++$categories;
            }

            foreach (range($firstRoom, $lastRoom) as $number) {
                if (null === $this->manager->find(RoomRecord::class, $number)) {
                    $this->manager->persist(new RoomRecord($number, $category));
                    ++$rooms;
                }
            }
        }
        $this->manager->flush();

        if (0 === $categories + $rooms) {
            $io->success('L’hôtel est déjà installé, rien n’a changé.');
        } else {
            $io->success(\sprintf('Hôtel installé : %d catégories et %d chambres ajoutées.', $categories, $rooms));
        }

        return Command::SUCCESS;
    }
}
