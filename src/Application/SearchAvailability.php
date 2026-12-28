<?php

namespace App\Application;

use App\Application\Port\Bookings;
use App\Application\Port\Rooms;
use App\Domain\HotelTime;
use App\Domain\RoomCategory;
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
        RoomCategory::checkGuests($guests);
        $stay = Stay::request($arrival, $departure, HotelTime::today($this->clock->now()));
        $taken = $this->bookings->takenRooms($stay);

        $available = [];
        foreach ($this->rooms->categories() as $category) {
            if (!$category->isLargeEnoughFor($guests) || [] === array_diff($this->rooms->numbersIn($category->code), $taken)) {
                continue;
            }

            $available[] = new AvailableCategory($category, $stay->nights(), $category->priceFor($stay));
        }

        return $available;
    }
}
