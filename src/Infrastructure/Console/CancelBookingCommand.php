<?php

namespace App\Infrastructure\Console;

use App\Application\CancelBooking;
use App\Domain\Refusal\Refusal;
use App\Infrastructure\Formats;
use App\Infrastructure\RefusalMessages;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:booking:cancel',
    description: 'Annule une réservation',
)]
final readonly class CancelBookingCommand
{
    public function __construct(private CancelBooking $cancelBooking)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Référence de la réservation')] string $reference,
    ): int {
        try {
            $booking = ($this->cancelBooking)(Formats::parseReference($reference));
        } catch (Refusal $refusal) {
            $io->getErrorStyle()->error(RefusalMessages::for($refusal));

            return Command::FAILURE;
        }

        $io->writeln(\sprintf('Réservation %s annulée.', Formats::reference($booking->reference)));

        return Command::SUCCESS;
    }
}
