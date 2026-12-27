<?php

namespace App\Tests\Support\Memory;

use App\Application\Port\Bookings;
use App\Application\Port\RoomAlreadyTaken;
use App\Domain\Booking;
use App\Domain\Stay;

/**
 * Garde des copies, comme une base : modifier un objet rendu ne change rien sans save().
 */
final class InMemoryBookings implements Bookings
{
    /** @var array<string, Booking> */
    private array $bookings = [];

    public function add(Booking $booking): void
    {
        // Comme la clé primaire en base.
        if (isset($this->bookings[$booking->reference])) {
            throw new \LogicException('Cette référence existe déjà.');
        }
        if (!$booking->isCancelled() && \in_array($booking->room, $this->takenRooms($booking->stay), true)) {
            throw new RoomAlreadyTaken();
        }

        $this->bookings[$booking->reference] = clone $booking;
    }

    public function save(Booking $booking): void
    {
        if (!isset($this->bookings[$booking->reference])) {
            throw new \LogicException('Seule une réservation déjà ajoutée peut être enregistrée.');
        }

        $this->bookings[$booking->reference] = clone $booking;
    }

    public function get(string $reference): ?Booking
    {
        return isset($this->bookings[$reference]) ? clone $this->bookings[$reference] : null;
    }

    public function takenRooms(Stay $stay): array
    {
        $rooms = [];
        foreach ($this->bookings as $booking) {
            if (!$booking->isCancelled() && $booking->stay->overlaps($stay)) {
                $rooms[] = $booking->room;
            }
        }

        return array_values(array_unique($rooms));
    }
}
