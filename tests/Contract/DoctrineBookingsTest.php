<?php

namespace App\Tests\Contract;

use App\Application\Port\Bookings;
use App\Domain\Booking;
use App\Domain\Money;
use App\Infrastructure\Persistence\BookingTranslator;
use App\Infrastructure\Persistence\DoctrineBookings;
use App\Infrastructure\Persistence\RoomCategoryRecord;
use App\Infrastructure\Persistence\RoomRecord;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineBookingsTest extends KernelTestCase
{
    use BookingsContract;

    /**
     * Le contrat relit parfois l'objet que Doctrine garde en mémoire : ici, tout vient de la base.
     */
    public function testABookingIsReadBackFromTheDatabase(): void
    {
        $bookings = $this->bookings();
        $booking = self::booking('REF-1', guestName: 'Zoé Lefèvre-Ndiaye');
        $bookings->add($booking);
        $this->forgetLoadedRecords();

        self::assertEquals($booking, $bookings->get('REF-1'));

        $booking->cancel(self::instant('2027-03-02 11:30:45'));
        $bookings->save($booking);
        $this->forgetLoadedRecords();

        self::assertEquals($booking, $bookings->get('REF-1'));
    }

    public function testThePriceOfABookingSurvivesANewRate(): void
    {
        $bookings = $this->bookings();
        $bookings->add(self::booking('REF-1'));

        $manager = self::registry()->getManager();
        $category = $manager->find(RoomCategoryRecord::class, 'double');
        self::assertNotNull($category);
        $category->nightlyPriceCents = 99900;
        $manager->flush();
        $this->forgetLoadedRecords();

        self::assertSame(99900, $manager->find(RoomCategoryRecord::class, 'double')?->nightlyPriceCents);
        self::assertEquals(Money::ofCents(36000), $bookings->get('REF-1')?->total);
    }

    public function testAnUnknownDatabaseErrorIsNotARoomAlreadyTaken(): void
    {
        $bookings = $this->bookings();
        $valid = self::booking('REF-1');
        $nameTooLong = Booking::restore(
            'REF-1', $valid->room, $valid->categoryCode, $valid->stay, str_repeat('a', 101),
            $valid->guests, $valid->total, $valid->bookedAt, null,
        );

        $this->expectException(DriverException::class);
        $this->expectExceptionMessage('SQLSTATE[22001]');

        $bookings->add($nameTooLong);
    }

    /**
     * Sans ligne à verrouiller, deux demandes simultanées ne s'attendraient pas.
     */
    public function testARoomThatDoesNotExistIsAnError(): void
    {
        $bookings = $this->bookings();

        $this->expectException(\LogicException::class);

        $bookings->add(self::booking('REF-1', room: 999));
    }

    private function bookings(): Bookings
    {
        $manager = self::registry()->getManager();
        $double = new RoomCategoryRecord('double', 'Double', 2, 12000);
        $manager->persist($double);
        $manager->persist(new RoomRecord(101, $double));
        $manager->persist(new RoomRecord(102, $double));
        $manager->flush();

        return new DoctrineBookings(self::registry(), new BookingTranslator());
    }

    private function forgetLoadedRecords(): void
    {
        self::registry()->getManager()->clear();
    }

    private static function registry(): ManagerRegistry
    {
        return self::getContainer()->get('doctrine');
    }
}
