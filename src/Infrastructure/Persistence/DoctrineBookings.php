<?php

namespace App\Infrastructure\Persistence;

use App\Application\Port\Bookings;
use App\Application\Port\RoomAlreadyTaken;
use App\Domain\Booking;
use App\Domain\Stay;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineBookings implements Bookings
{
    /** Le code de PostgreSQL pour une contrainte EXCLUDE non respectée. */
    private const EXCLUSION_VIOLATION = '23P01';

    public function __construct(
        private ManagerRegistry $registry,
        private BookingTranslator $translator,
    ) {
    }

    public function add(Booking $booking): void
    {
        $record = new BookingRecord();
        $this->translator->copy($booking, $record);

        try {
            $this->manager()->wrapInTransaction(function (EntityManagerInterface $manager) use ($booking, $record): void {
                $this->lockRoom($manager, $booking->room);
                $manager->persist($record);
            });
        } catch (DriverException $error) {
            if (self::EXCLUSION_VIOLATION !== $error->getSQLState()) {
                throw $error;
            }

            // Doctrine a fermé son EntityManager : il en faut un neuf pour essayer une autre chambre.
            $this->registry->resetManager();

            throw new RoomAlreadyTaken(previous: $error);
        }
    }

    public function save(Booking $booking): void
    {
        $manager = $this->manager();
        $record = $manager->find(BookingRecord::class, $booking->reference)
            ?? throw new \LogicException('Seule une réservation déjà ajoutée peut être enregistrée.');

        $this->translator->copy($booking, $record);
        $manager->flush();
    }

    public function get(string $reference): ?Booking
    {
        $record = $this->manager()->find(BookingRecord::class, $reference);

        return null === $record ? null : $this->translator->toDomain($record);
    }

    public function takenRooms(Stay $stay): array
    {
        /** @var list<int> $rooms */
        $rooms = $this->manager()
            ->createQuery(<<<'DQL'
                SELECT DISTINCT booking.room FROM App\Infrastructure\Persistence\BookingRecord booking
                WHERE booking.cancelledAt IS NULL AND booking.arrival < :departure AND booking.departure > :arrival
                DQL)
            ->setParameter('arrival', $stay->arrival, Types::DATE_IMMUTABLE)
            ->setParameter('departure', $stay->departure, Types::DATE_IMMUTABLE)
            ->getSingleColumnResult();

        return $rooms;
    }

    /**
     * Les demandes pour une même chambre passent une par une. Avec la contrainte seule, des insertions
     * simultanées s'attendent l'une l'autre et PostgreSQL en arrête par un interblocage.
     */
    private function lockRoom(EntityManagerInterface $manager, int $room): void
    {
        $locked = $manager->getConnection()->fetchOne('SELECT number FROM room WHERE number = ? FOR UPDATE', [$room]);
        if (false === $locked) {
            throw new \LogicException(\sprintf('La chambre %d n’existe pas.', $room));
        }
    }

    /**
     * Demandé à chaque appel : après un refus, l'ancien ne sert plus.
     */
    private function manager(): EntityManagerInterface
    {
        $manager = $this->registry->getManager();
        \assert($manager instanceof EntityManagerInterface);

        return $manager;
    }
}
