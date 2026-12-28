<?php

namespace App\Application\Port;

use App\Domain\Booking;
use App\Domain\Stay;

/**
 * Les réservations enregistrées. Les objets rendus sont détachés : les modifier ne change rien sans save().
 */
interface Bookings
{
    /**
     * @throws RoomAlreadyTaken quand un séjour non annulé occupe déjà la chambre à ces dates
     */
    public function add(Booking $booking): void;

    /**
     * Enregistre les changements d'une réservation déjà ajoutée.
     */
    public function save(Booking $booking): void;

    public function get(string $reference): ?Booking;

    /**
     * @return list<int> les chambres occupées pendant ce séjour, chacune une fois ; les annulations ne comptent pas
     */
    public function takenRooms(Stay $stay): array;
}
