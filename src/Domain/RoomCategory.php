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
        self::checkGuests($guests);
        if (!$this->isLargeEnoughFor($guests)) {
            throw new TooManyGuests();
        }
    }

    /**
     * La règle qui vaut pour toute catégorie.
     */
    public static function checkGuests(int $guests): void
    {
        if ($guests < 1) {
            throw new NoGuest();
        }
    }

    public function isLargeEnoughFor(int $guests): bool
    {
        return $guests <= $this->capacity;
    }

    public function priceFor(Stay $stay): Money
    {
        return $this->nightlyPrice->times($stay->nights());
    }
}
