<?php

namespace App\Application;

use App\Application\Port\Bookings;
use App\Application\Port\Rooms;
use App\Domain\Booking;
use App\Domain\Refusal\NoGuest;
use App\Domain\Stay;
use Psr\Clock\ClockInterface;

final readonly class SearchAvailability
{
    public function __construct(
        private Rooms $rooms,
        private Bookings $bookings,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<AvailableCategory> les catégories assez grandes qui ont encore une chambre libre
     */
    public function __invoke(\DateTimeImmutable $arrival, \DateTimeImmutable $departure, int $guests): array
    {
        if ($guests < 1) {
            throw new NoGuest();
        }

        // « Aujourd'hui » est le jour à l'hôtel, pas celui du serveur.
        $today = $this->clock->now()->setTimezone(new \DateTimeZone(Booking::HOTEL_TIMEZONE));
        $stay = Stay::request($arrival, $departure, $today);
        $taken = $this->bookings->takenRooms($stay);

        $available = [];
        foreach ($this->rooms->categories() as $category) {
            if ($guests > $category->capacity || [] === array_diff($this->rooms->numbersIn($category->code), $taken)) {
                continue;
            }

            $available[] = new AvailableCategory($category, $stay->nights(), $category->nightlyPrice->times($stay->nights()));
        }

        return $available;
    }
}
