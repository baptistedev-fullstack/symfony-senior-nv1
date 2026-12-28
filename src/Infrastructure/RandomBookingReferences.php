<?php

namespace App\Infrastructure;

use App\Application\Port\BookingReferences;
use Random\Engine\Secure;
use Random\Randomizer;

/**
 * La référence donne accès à la réservation : elle doit être impossible à deviner.
 */
final readonly class RandomBookingReferences implements BookingReferences
{
    // Sans 0, 1, I, L, O ni U, faciles à confondre quand on recopie.
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTVWXYZ';
    private const LENGTH = 16;

    public function next(): string
    {
        return (new Randomizer(new Secure()))->getBytesFromString(self::ALPHABET, self::LENGTH);
    }
}
