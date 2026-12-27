<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Booking;
use App\Domain\Money;
use App\Domain\Stay;

/**
 * Le seul passage entre la réservation du métier et sa ligne en base.
 */
final readonly class BookingTranslator
{
    public function toDomain(BookingRecord $record): Booking
    {
        return Booking::restore(
            $record->reference,
            $record->room,
            $record->categoryCode,
            Stay::restore($record->arrival, $record->departure),
            $record->guestName,
            $record->guests,
            Money::ofCents($record->totalCents),
            $record->bookedAt,
            $record->cancelledAt,
        );
    }

    public function copy(Booking $booking, BookingRecord $record): void
    {
        $record->reference = $booking->reference;
        $record->room = $booking->room;
        $record->categoryCode = $booking->categoryCode;
        $record->arrival = $booking->stay->arrival;
        $record->departure = $booking->stay->departure;
        $record->guestName = $booking->guestName;
        $record->guests = $booking->guests;
        $record->totalCents = $booking->total->cents;
        $record->bookedAt = $booking->bookedAt;
        $record->cancelledAt = $booking->cancelledAt;
    }
}
