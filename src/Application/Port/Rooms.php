<?php

namespace App\Application\Port;

use App\Domain\RoomCategory;

interface Rooms
{
    /**
     * @return list<RoomCategory> par prix croissant, puis par code
     */
    public function categories(): array;

    public function category(string $code): ?RoomCategory;

    /**
     * @return list<int> les numéros des chambres de la catégorie, en ordre croissant
     */
    public function numbersIn(string $code): array;
}
