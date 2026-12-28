<?php

namespace App\Tests\Contract;

use App\Application\Port\Bookings;
use App\Application\Port\RoomAlreadyTaken;
use App\Domain\Booking;
use App\Domain\Money;
use App\Domain\RoomCategory;
use App\Domain\Stay;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Ce que tout adaptateur de Bookings doit faire. Il part sans aucune réservation.
 *
 * Les chambres 101 et 102, de catégorie « double », doivent exister : un adaptateur
 * qui les vérifie les installe avant.
 */
trait BookingsContract
{
    abstract private function bookings(): Bookings;

    public function testABookingComesBackIdentical(): void
    {
        $bookings = $this->bookings();
        $booking = self::booking('REF-1', guestName: 'Zoé Lefèvre-Ndiaye');
        $bookings->add($booking);

        self::assertEquals($booking, $bookings->get('REF-1'));

        $booking->cancel(self::instant('2027-03-02 11:30:45'));
        $bookings->save($booking);

        self::assertEquals($booking, $bookings->get('REF-1'));
    }

    public function testSavingAnUnknownBookingIsAnError(): void
    {
        $bookings = $this->bookings();

        $this->expectException(\LogicException::class);

        $bookings->save(self::booking('REF-1'));
    }

    public function testAnUnknownReferenceGivesNothing(): void
    {
        self::assertNull($this->bookings()->get('REF-1'));
    }

    public function testTwoOverlappingStaysAreRefused(): void
    {
        $bookings = $this->bookings();
        $first = self::booking('REF-1', arrival: '2027-03-12', departure: '2027-03-15');
        $bookings->add($first);

        try {
            $bookings->add(self::booking('REF-2', arrival: '2027-03-14', departure: '2027-03-16'));
            self::fail('La chambre était déjà prise.');
        } catch (RoomAlreadyTaken) {
        }

        self::assertEquals($first, $bookings->get('REF-1'));
        self::assertNull($bookings->get('REF-2'));
    }

    /**
     * Toutes les positions d'un séjour par rapport à une réservation du 12 au 15 mars.
     *
     * @return iterable<string, array{string, string, bool}>
     */
    public static function staysAroundABooking(): iterable
    {
        yield 'départ le jour de l’arrivée' => ['2027-03-10', '2027-03-12', false];
        yield 'arrivée le jour du départ' => ['2027-03-15', '2027-03-17', false];
        yield 'seulement la première nuit' => ['2027-03-10', '2027-03-13', true];
        yield 'seulement la dernière nuit' => ['2027-03-14', '2027-03-17', true];
        yield 'mêmes dates' => ['2027-03-12', '2027-03-15', true];
        yield 'même arrivée, plus court' => ['2027-03-12', '2027-03-13', true];
        yield 'même départ, plus court' => ['2027-03-14', '2027-03-15', true];
        yield 'à l’intérieur' => ['2027-03-13', '2027-03-14', true];
        yield 'tout autour' => ['2027-03-11', '2027-03-16', true];
    }

    /**
     * La règle est écrite trois fois : dans Stay, dans la requête de takenRooms() et dans la contrainte de la base.
     */
    #[DataProvider('staysAroundABooking')]
    public function testEveryWritingOfTheOverlapRuleAgrees(string $arrival, string $departure, bool $overlaps): void
    {
        $bookings = $this->bookings();
        $booked = self::booking('REF-1', arrival: '2027-03-12', departure: '2027-03-15');
        $bookings->add($booked);
        $other = self::booking('REF-2', arrival: $arrival, departure: $departure);

        self::assertSame($overlaps, $booked->stay->overlaps($other->stay));
        self::assertSame($overlaps ? [101] : [], $bookings->takenRooms($other->stay));
        try {
            $bookings->add($other);
            $refused = false;
        } catch (RoomAlreadyTaken) {
            $refused = true;
        }
        self::assertSame($overlaps, $refused);
    }

    public function testAnotherBookingWorksRightAfterARefusal(): void
    {
        $bookings = $this->bookings();
        $bookings->add(self::booking('REF-1'));

        try {
            $bookings->add(self::booking('REF-2'));
            self::fail('La chambre était déjà prise.');
        } catch (RoomAlreadyTaken) {
        }

        $next = self::booking('REF-3', room: 102);
        $bookings->add($next);

        self::assertEquals($next, $bookings->get('REF-3'));
    }

    public function testTheDepartureDayIsFree(): void
    {
        $bookings = $this->bookings();
        $bookings->add(self::booking('REF-1', arrival: '2027-03-12', departure: '2027-03-15'));
        $bookings->add(self::booking('REF-2', arrival: '2027-03-15', departure: '2027-03-18'));
        $bookings->add(self::booking('REF-3', arrival: '2027-03-10', departure: '2027-03-12'));

        self::assertNotNull($bookings->get('REF-2'));
        self::assertNotNull($bookings->get('REF-3'));
    }

    public function testACancelledBookingFreesTheRoom(): void
    {
        $bookings = $this->bookings();
        $first = self::booking('REF-1');
        $bookings->add($first);
        $first->cancel(self::instant('2027-03-02 10:00:00'));
        $bookings->save($first);

        $second = self::booking('REF-2');
        $bookings->add($second);

        self::assertEquals($first, $bookings->get('REF-1'));
        self::assertEquals($second, $bookings->get('REF-2'));
    }

    public function testChangingAReturnedBookingChangesNothingUntilSaved(): void
    {
        $bookings = $this->bookings();
        $added = self::booking('REF-1');
        $bookings->add($added);
        // Ni l'objet ajouté ni l'objet relu ne sont reliés à ce qui est enregistré.
        $added->cancel(self::instant('2027-03-02 10:00:00'));

        $read = $bookings->get('REF-1');
        self::assertNotNull($read);
        self::assertFalse($read->isCancelled());
        $read->cancel(self::instant('2027-03-02 10:00:00'));

        self::assertFalse($bookings->get('REF-1')?->isCancelled());

        $bookings->save($read);

        self::assertTrue($bookings->get('REF-1')?->isCancelled());
    }

    public function testTakenRoomsIgnoresCancelledAndAdjacentStays(): void
    {
        $bookings = $this->bookings();
        // La chambre 101 a deux séjours dans la période : elle n'est citée qu'une fois.
        $bookings->add(self::booking('REF-1', arrival: '2027-03-12', departure: '2027-03-15'));
        $bookings->add(self::booking('REF-2', arrival: '2027-03-15', departure: '2027-03-18'));
        $cancelled = self::booking('REF-3', room: 102, arrival: '2027-03-12', departure: '2027-03-15');
        $bookings->add($cancelled);
        $cancelled->cancel(self::instant('2027-03-02 10:00:00'));
        $bookings->save($cancelled);

        self::assertSame([101], $bookings->takenRooms(self::stay('2027-03-13', '2027-03-17')));
        self::assertSame([], $bookings->takenRooms(self::stay('2027-03-10', '2027-03-12')));
        self::assertSame([], $bookings->takenRooms(self::stay('2027-03-18', '2027-03-20')));

        $bookings->add(self::booking('REF-4', room: 102, arrival: '2027-03-17', departure: '2027-03-19'));

        self::assertEqualsCanonicalizing([101, 102], $bookings->takenRooms(self::stay('2027-03-17', '2027-03-18')));
    }

    private static function booking(
        string $reference,
        int $room = 101,
        string $arrival = '2027-03-12',
        string $departure = '2027-03-15',
        string $guestName = 'Ada Martin',
    ): Booking {
        return Booking::confirm(
            $reference,
            $room,
            new RoomCategory('double', 'Double', 2, Money::ofCents(12000)),
            self::stay($arrival, $departure),
            $guestName,
            2,
            self::instant('2027-03-01 10:00:00'),
        );
    }

    private static function stay(string $arrival, string $departure): Stay
    {
        return Stay::restore(self::instant($arrival), self::instant($departure));
    }

    private static function instant(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }
}
