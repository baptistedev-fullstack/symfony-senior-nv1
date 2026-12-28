<?php

namespace App\Tests\Infrastructure;

use App\Application\BookingRequest;
use App\Application\BookRoom;
use App\Infrastructure\Persistence\RoomCategoryRecord;
use App\Infrastructure\Persistence\RoomRecord;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class UseCasesInContainerTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    public function testAUseCaseRunsOnTheRealAdapters(): void
    {
        self::mockTime(new \DateTimeImmutable('2027-03-01 10:00:00', new \DateTimeZone('UTC')));
        $manager = self::getContainer()->get('doctrine')->getManager();
        $manager->persist($suite = new RoomCategoryRecord('suite', 'Suite', 2, 32000));
        $manager->persist(new RoomRecord(31, $suite));
        $manager->flush();

        $booking = self::getContainer()->get(BookRoom::class)(new BookingRequest(
            new \DateTimeImmutable('2027-03-12'), new \DateTimeImmutable('2027-03-15'), 'suite', 2, 'Ada Martin',
        ));

        // La référence vient du vrai tirage, et l'heure de l'horloge de Symfony, réglée ci-dessus.
        self::assertMatchesRegularExpression('/^[2-9A-Z]{16}$/D', $booking->reference);
        self::assertSame('2027-03-01 10:00:00', $booking->bookedAt->format('Y-m-d H:i:s'));
        self::assertSame(
            [['reference' => $booking->reference, 'room' => 31, 'total_cents' => 96000]],
            self::getContainer()->get(Connection::class)->fetchAllAssociative('SELECT reference, room, total_cents FROM booking'),
        );
    }
}
