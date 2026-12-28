<?php

namespace App\Infrastructure\Console;

use App\Application\BookingRequest;
use App\Application\BookRoom;
use App\Application\Refusal\UnknownCategory;
use App\Domain\Refusal\Refusal;
use App\Infrastructure\Formats;
use App\Infrastructure\RefusalMessages;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:booking:create',
    description: 'Réserve une chambre',
)]
final readonly class CreateBookingCommand
{
    public function __construct(private BookRoom $bookRoom)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Jour d’arrivée, AAAA-MM-JJ')] string $arrival,
        #[Argument('Jour de départ, AAAA-MM-JJ')] string $departure,
        #[Argument('Code de la catégorie, donné par app:rooms:search')] string $category,
        #[Argument('Nom de la personne')] string $name,
        #[Option('Nombre de personnes')] string $guests = '1',
    ): int {
        try {
            $request = new BookingRequest(ConsoleInput::date($arrival), ConsoleInput::date($departure), self::categoryCode($category), ConsoleInput::guests($guests), $name);
            $booking = ($this->bookRoom)($request);
        } catch (InvalidInput $error) {
            $io->getErrorStyle()->error($error->getMessage());

            return Command::FAILURE;
        } catch (Refusal $refusal) {
            $io->getErrorStyle()->error(RefusalMessages::for($refusal));

            return Command::FAILURE;
        }

        $io->writeln(\sprintf(
            'Réservation %s : catégorie %s, chambre %d, du %s au %s, %s.',
            Formats::reference($booking->reference),
            $booking->categoryCode,
            $booking->room,
            $booking->stay->arrival->format('d/m/Y'),
            $booking->stay->departure->format('d/m/Y'),
            Formats::euros($booking->total),
        ));

        return Command::SUCCESS;
    }

    private static function categoryCode(string $typed): string
    {
        return 1 === preg_match('/^'.Formats::CATEGORY_CODE.'$/D', $typed) ? $typed : throw new UnknownCategory();
    }
}
