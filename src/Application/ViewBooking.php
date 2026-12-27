<?php

namespace App\Application;

use App\Application\Port\Bookings;
use App\Application\Refusal\BookingNotFound;
use App\Domain\Booking;

final readonly class ViewBooking
{
    public function __construct(private Bookings $bookings)
    {
    }

    public function __invoke(string $reference): Booking
    {
        return $this->bookings->get($reference) ?? throw new BookingNotFound();
    }
}
