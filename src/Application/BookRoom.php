<?php

namespace App\Application;

use App\Application\Port\BookingReferences;
use App\Application\Port\Bookings;
use App\Application\Port\RoomAlreadyTaken;
use App\Application\Port\Rooms;
use App\Application\Refusal\NoRoomLeft;
use App\Application\Refusal\UnknownCategory;
use App\Domain\Booking;
use App\Domain\Stay;
use Psr\Clock\ClockInterface;

final readonly class BookRoom
{
    public function __construct(
        private Rooms $rooms,
        private Bookings $bookings,
        private BookingReferences $references,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(BookingRequest $request): Booking
    {
        $now = $this->clock->now();
        $stay = Stay::request($request->arrival, $request->departure, $now->setTimezone(new \DateTimeZone(Booking::HOTEL_TIMEZONE)));
        $category = $this->rooms->category($request->categoryCode) ?? throw new UnknownCategory();

        $free = array_diff($this->rooms->numbersIn($category->code), $this->bookings->takenRooms($stay));
        foreach ($free as $room) {
            $booking = Booking::confirm($this->references->next(), $room, $category, $stay, $request->guestName, $request->guests, $now);

            try {
                $this->bookings->add($booking);

                return $booking;
            } catch (RoomAlreadyTaken) {
                // Quelqu'un a été plus rapide : on essaie la chambre suivante.
            }
        }

        throw new NoRoomLeft();
    }
}
