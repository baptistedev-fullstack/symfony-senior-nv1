<?php

namespace App\Infrastructure\Persistence;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une ligne de la table, sans aucune règle. Seul BookingTranslator la lit ou l'écrit.
 *
 * L'index déclare la contrainte EXCLUDE de la migration, dont Doctrine ne connaît que la colonne et
 * le prédicat. Sans lui, chaque migration générée voudrait supprimer cet index, ce que PostgreSQL refuse :
 * la migration échouerait.
 */
#[ORM\Entity]
#[ORM\Table(name: 'booking')]
#[ORM\Index(name: 'booking_no_overlap', columns: ['room'], options: ['where' => '(cancelled_at IS NULL)'])]
class BookingRecord
{
    #[ORM\Id]
    #[ORM\Column(length: 16)]
    public string $reference;

    #[ORM\Column]
    public int $room;

    #[ORM\Column(length: 32)]
    public string $categoryCode;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public \DateTimeImmutable $arrival;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public \DateTimeImmutable $departure;

    #[ORM\Column(length: 100)]
    public string $guestName;

    #[ORM\Column]
    public int $guests;

    #[ORM\Column]
    public int $totalCents;

    // Avec fuseau : l'instant relu ne dépend pas du fuseau réglé dans PHP.
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public \DateTimeImmutable $bookedAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $cancelledAt = null;
}
