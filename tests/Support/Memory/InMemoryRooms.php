<?php

namespace App\Tests\Support\Memory;

use App\Application\Port\Rooms;
use App\Domain\RoomCategory;

final class InMemoryRooms implements Rooms
{
    /** @var array<string, RoomCategory> */
    private array $categories = [];

    /** @var array<string, list<int>> */
    private array $numbers = [];

    public function add(RoomCategory $category, int ...$numbers): void
    {
        $numbers = array_values($numbers);
        sort($numbers);

        $this->categories[$category->code] = $category;
        $this->numbers[$category->code] = $numbers;
    }

    public function categories(): array
    {
        $categories = array_values($this->categories);
        usort($categories, static fn (RoomCategory $a, RoomCategory $b): int => [$a->nightlyPrice->cents, $a->code] <=> [$b->nightlyPrice->cents, $b->code]);

        return $categories;
    }

    public function category(string $code): ?RoomCategory
    {
        return $this->categories[$code] ?? null;
    }

    public function numbersIn(string $code): array
    {
        return $this->numbers[$code] ?? [];
    }
}
