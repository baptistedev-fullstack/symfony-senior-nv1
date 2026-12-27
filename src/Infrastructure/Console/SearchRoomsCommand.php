<?php

namespace App\Infrastructure\Console;

use App\Application\SearchAvailability;
use App\Domain\Refusal\Refusal;
use App\Infrastructure\Formats;
use App\Infrastructure\RefusalMessages;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:rooms:search',
    description: 'Cherche les catégories de chambre libres pour un séjour',
)]
final readonly class SearchRoomsCommand
{
    public function __construct(private SearchAvailability $search)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Jour d’arrivée, AAAA-MM-JJ')] string $arrival,
        #[Argument('Jour de départ, AAAA-MM-JJ')] string $departure,
        #[Option('Nombre de personnes')] string $guests = '1',
    ): int {
        try {
            $offers = ($this->search)(ConsoleInput::date($arrival), ConsoleInput::date($departure), ConsoleInput::guests($guests));
        } catch (InvalidInput $error) {
            $io->getErrorStyle()->error($error->getMessage());

            return Command::FAILURE;
        } catch (Refusal $refusal) {
            $io->getErrorStyle()->error(RefusalMessages::for($refusal));

            return Command::FAILURE;
        }

        if ([] === $offers) {
            $io->writeln('Aucune chambre libre pour ce séjour.');

            return Command::SUCCESS;
        }

        $rows = [];
        foreach ($offers as $offer) {
            $rows[] = [$offer->category->code, $offer->category->name, $offer->category->capacity, $offer->nights, Formats::euros($offer->total)];
        }
        $io->table(['Code', 'Catégorie', 'Personnes', 'Nuits', 'Total'], $rows);

        return Command::SUCCESS;
    }
}
