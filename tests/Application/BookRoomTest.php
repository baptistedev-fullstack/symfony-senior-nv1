<?php

namespace App\Tests\Application;

use App\Application\BookingRequest;
use App\Application\BookRoom;
use App\Application\Port\Bookings;
use App\Application\Port\RoomAlreadyTaken;
use App\Application\Refusal\NoRoomLeft;
use App\Application\Refusal\UnknownCategory;
use App\Domain\Booking;
use App\Domain\Money;
use App\Domain\Refusal\ArrivalInPast;
use App\Domain\Refusal\InvalidGuestName;
use App\Domain\Refusal\TooManyGuests;
use App\Domain\RoomCategory;
use App\Domain\Stay;
use App\Tests\Support\Memory\FixedClock;
use App\Tests\Support\Memory\InMemoryBookings;
use App\Tests\Support\Memory\InMemoryRooms;
use App\Tests\Support\Memory\SequentialReferences;
use PHPUnit\Framework\TestCase;

final class BookRoomTest extends TestCase
{
    private InMemoryRooms $rooms;
    private InMemoryBookings $bookings;
    private FixedClock $clock;
    private SequentialReferences $references;

    protected function setUp(): void
    {
        $this->rooms = new InMemoryRooms();
        $this->rooms->add(new RoomCategory('double', 'Double', 2, Money::ofCents(12000)), 102, 101);
        $this->bookings = new InMemoryBookings();
        $this->clock = FixedClock::at('2027-03-01 10:00:00');
        $this->references = new SequentialReferences();
    }

    public function testTheBookingIsSavedWithWhatWasAsked(): void
    {
        $booking = $this->book(self::request(guests: 2, guestName: 'Ada Martin'));

        self::assertSame('REF-1', $booking->reference);
        self::assertSame('double', $booking->categoryCode);
        self::assertSame(3, $booking->stay->nights());
        self::assertSame(2, $booking->guests);
        self::assertSame('Ada Martin', $booking->guestName);
        self::assertSame(36000, $booking->total->cents);
        self::assertEquals($this->clock->now(), $booking->bookedAt);
        self::assertEquals($booking, $this->bookings->get('REF-1'));
    }

    public function testTheLowestFreeRoomIsGiven(): void
    {
        self::assertSame(101, $this->book(self::request())->room);
        $second = $this->book(self::request());

        self::assertSame(102, $second->room);
        // Une seule référence de plus : la chambre occupée n'a même pas été essayée.
        self::assertSame('REF-2', $second->reference);
    }

    public function testTheNextRoomIsTriedWhenOneIsTakenMeanwhile(): void
    {
        $booking = $this->book(self::request(), $this->refusing(1));

        self::assertSame(102, $booking->room);
        self::assertSame('REF-2', $booking->reference);
        self::assertEquals($booking, $this->bookings->get('REF-2'));
    }

    public function testNoRoomLeft(): void
    {
        $this->book(self::request());
        $this->book(self::request());

        $this->expectException(NoRoomLeft::class);

        $this->book(self::request());
    }

    public function testNoRoomLeftWhenEveryFreeRoomIsTakenMeanwhile(): void
    {
        $this->expectException(NoRoomLeft::class);

        $this->book(self::request(), $this->refusing(2));
    }

    public function testAnUnknownCategoryIsRefused(): void
    {
        $this->expectException(UnknownCategory::class);

        $this->book(self::request(categoryCode: 'suite'));
    }

    public function testTooManyGuestsAreRefused(): void
    {
        $this->expectException(TooManyGuests::class);

        $this->book(self::request(guests: 3));
    }

    public function testAnInvalidGuestNameIsRefused(): void
    {
        $this->expectException(InvalidGuestName::class);

        $this->book(self::request(guestName: ' '));
    }

    public function testTodayIsTheParisDay(): void
    {
        // À 22 h 30 UTC en été, on est déjà le 15 à Paris.
        $this->clock->set('2027-06-14 22:30:00');

        self::assertSame(101, $this->book(self::request(arrival: '2027-06-15', departure: '2027-06-16'))->room);

        $this->expectException(ArrivalInPast::class);

        $this->book(self::request(arrival: '2027-06-14', departure: '2027-06-16'));
    }

    private function book(BookingRequest $request, ?Bookings $bookings = null): Booking
    {
        return (new BookRoom($this->rooms, $bookings ?? $this->bookings, $this->references, $this->clock))($request);
    }

    /**
     * Comme si une autre personne prenait la chambre entre la lecture et l'écriture.
     */
    private function refusing(int $times): Bookings
    {
        return new class($this->bookings, $times) implements Bookings {
            public function __construct(private readonly Bookings $inner, private int $refusals)
            {
            }

            public function add(Booking $booking): void
            {
                if ($this->refusals > 0) {
                    --$this->refusals;

                    throw new RoomAlreadyTaken();
                }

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
        };
    }

    private static function request(
        string $arrival = '2027-03-12',
        string $departure = '2027-03-15',
        string $categoryCode = 'double',
        int $guests = 1,
        string $guestName = 'Ada Martin',
    ): BookingRequest {
        $utc = new \DateTimeZone('UTC');

        return new BookingRequest(new \DateTimeImmutable($arrival, $utc), new \DateTimeImmutable($departure, $utc), $categoryCode, $guests, $guestName);
    }
}
