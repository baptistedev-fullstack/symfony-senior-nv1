<?php

namespace App\Application;

/**
 * Ce qu'une personne demande, tel que saisi : les règles sont vérifiées par BookRoom.
 */
final readonly class BookingRequest
{
    public function __construct(
        public \DateTimeImmutable $arrival,
        public \DateTimeImmutable $departure,
        public string $categoryCode,
        public int $guests,
        public string $guestName,
    ) {
    }
}
