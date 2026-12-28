<?php

namespace App\Application;

use App\Domain\Money;
use App\Domain\RoomCategory;

final readonly class AvailableCategory
{
    public function __construct(
        public RoomCategory $category,
        public int $nights,
        public Money $total,
    ) {
    }
}
