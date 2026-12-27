<?php

namespace App\Tests\Contract;

use App\Application\Port\Rooms;
use App\Tests\Support\Memory\InMemoryRooms;
use PHPUnit\Framework\TestCase;

final class InMemoryRoomsTest extends TestCase
{
    use RoomsContract;

    private function rooms(): Rooms
    {
        $rooms = new InMemoryRooms();
        foreach (self::catalogue() as [$category, $numbers]) {
            $rooms->add($category, ...$numbers);
        }

        return $rooms;
    }
}
