<?php

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Un hôtel fraîchement installé, le 1er mars 2027 à 11 h à Paris.
 */
trait InstalledHotel
{
    use ClockSensitiveTrait;

    protected static function installHotel(): void
    {
        self::mockTime(new \DateTimeImmutable('2027-03-01 10:00:00', new \DateTimeZone('UTC')));

        // Une course interrompue peut avoir laissé des lignes. La transaction du test les rend après.
        foreach (['booking', 'room', 'room_category'] as $table) {
            self::database()->executeStatement('DELETE FROM '.$table);
        }

        \assert(null !== self::$kernel);
        (new CommandTester((new Application(self::$kernel))->find('app:hotel:install')))->execute([]);
    }

    protected static function database(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected static function bookings(): array
    {
        return self::database()->fetchAllAssociative('SELECT * FROM booking ORDER BY booked_at, room');
    }
}
