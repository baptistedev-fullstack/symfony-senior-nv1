<?php

namespace App\Domain;

use App\Domain\Refusal\NoGuest;
use App\Domain\Refusal\TooManyGuests;

final readonly class RoomCategory
{
    public function __construct(
        public string $code,
        public string $name,
        public int $capacity,
        public Money $nightlyPrice,
    ) {
    }

    public function checkCapacityFor(int $guests): void
    {
        if ($guests < 1) {
            throw new NoGuest();
        }
        if ($guests > $this->capacity) {
            throw new TooManyGuests();
        }
    }

    public function priceFor(Stay $stay): Money
    {
        return $this->nightlyPrice->times($stay->nights());
    }
}
