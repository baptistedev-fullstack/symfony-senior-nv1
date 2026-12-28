<?php

namespace App\Tests\Support\Race;

use App\Application\Port\Bookings;
use App\Domain\Booking;
use App\Domain\Stay;
use Doctrine\DBAL\Connection;

/**
 * Retient chaque demande entre la lecture des chambres libres et l'écriture, jusqu'à l'ouverture de la barrière.
 *
 * La barrière est un verrou consultatif de PostgreSQL : le test le tient, puis le rend pour lâcher tout le monde.
 */
final readonly class BookingsBehindBarrier implements Bookings
{
    public const BARRIER = 20271231;

    public function __construct(
        private Bookings $inner,
        private Connection $connection,
    ) {
    }

    public function add(Booking $booking): void
    {
        $this->connection->executeStatement('SELECT pg_advisory_lock_shared(?)', [self::BARRIER]);
        $this->connection->executeStatement('SELECT pg_advisory_unlock_shared(?)', [self::BARRIER]);

        $this->inner->add($booking);
    }

    public function save(Booking $booking): void
    {
        $this->inner->save($booking);
    }

    public function get(string $reference): ?Booking
    {
        return $this->inner->get($reference);
    }

    public function takenRooms(Stay $stay): array
    {
        return $this->inner->takenRooms($stay);
    }
}
