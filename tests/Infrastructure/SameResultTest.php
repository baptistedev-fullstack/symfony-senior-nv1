<?php

namespace App\Tests\Infrastructure;

use App\Tests\Infrastructure\Web\HotelWebTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class SameResultTest extends HotelWebTestCase
{
    public function testWebAndConsoleGiveTheSameBooking(): void
    {
        $this->bookAndGetAddress();
        $web = $this->takeTheOnlyBooking();

        \assert(null !== self::$kernel);
        $console = new CommandTester((new Application(self::$kernel))->find('app:booking:create'));
        $console->execute(['arrival' => '2027-03-12', 'departure' => '2027-03-15', 'category' => 'double', 'name' => 'Ada Martin', '--guests' => '2']);

        self::assertSame($web, $this->takeTheOnlyBooking());
        self::assertSame(11, $web['room']);
        self::assertSame(36000, $web['total_cents']);
    }

    /**
     * La réservation sans sa référence, tirée au hasard ; la chambre redevient libre.
     *
     * @return array<string, mixed>
     */
    private function takeTheOnlyBooking(): array
    {
        $bookings = self::bookings();
        self::assertCount(1, $bookings);
        self::database()->executeStatement('DELETE FROM booking');
        unset($bookings[0]['reference']);

        return $bookings[0];
    }
}
