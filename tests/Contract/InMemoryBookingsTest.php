<?php

namespace App\Tests\Contract;

use App\Application\Port\Bookings;
use App\Tests\Support\Memory\InMemoryBookings;
use PHPUnit\Framework\TestCase;

final class InMemoryBookingsTest extends TestCase
{
    use BookingsContract;

    private function bookings(): Bookings
    {
        return new InMemoryBookings();
    }
}
