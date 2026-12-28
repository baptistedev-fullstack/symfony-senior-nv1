<?php

namespace App\Tests\Contract;

use App\Application\Port\Bookings;
use App\Tests\Support\Memory\InMemoryBookings;
use PHPUnit\Framework\TestCase;

final class InMemoryBookingsTest extends TestCase
{
    use BookingsContract;

    public function testAReferenceIsNeverAddedTwice(): void
    {
        $bookings = $this->bookings();
        $bookings->add(self::booking('REF-1'));

        $this->expectException(\LogicException::class);

        $bookings->add(self::booking('REF-1', room: 102));
    }

    private function bookings(): Bookings
    {
        return new InMemoryBookings();
    }
}
