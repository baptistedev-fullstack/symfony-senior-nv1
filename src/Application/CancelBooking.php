<?php

namespace App\Application;

use App\Application\Port\Bookings;
use App\Application\Refusal\BookingNotFound;
use App\Domain\Booking;
use Psr\Clock\ClockInterface;

final readonly class CancelBooking
{
    public function __construct(
        private Bookings $bookings,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(string $reference): Booking
    {
        $booking = $this->bookings->get($reference) ?? throw new BookingNotFound();
        $booking->cancel($this->clock->now());
        $this->bookings->save($booking);

        return $booking;
    }
}
