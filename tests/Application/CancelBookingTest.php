<?php

namespace App\Tests\Application;

use App\Application\BookingRequest;
use App\Application\BookRoom;
use App\Application\CancelBooking;
use App\Application\Refusal\BookingNotFound;
use App\Application\ViewBooking;
use App\Domain\Booking;
use App\Domain\Money;
use App\Domain\Refusal\AlreadyCancelled;
use App\Domain\Refusal\CancellationTooLate;
use App\Domain\RoomCategory;
use App\Tests\Support\Memory\FixedClock;
use App\Tests\Support\Memory\InMemoryBookings;
use App\Tests\Support\Memory\InMemoryRooms;
use App\Tests\Support\Memory\SequentialReferences;
use PHPUnit\Framework\TestCase;

final class CancelBookingTest extends TestCase
{
    private InMemoryBookings $bookings;
    private FixedClock $clock;
    private BookRoom $bookRoom;
    private CancelBooking $cancel;
    private ViewBooking $view;

    protected function setUp(): void
    {
        $rooms = new InMemoryRooms();
        $rooms->add(new RoomCategory('double', 'Double', 2, Money::ofCents(12000)), 101);
        $this->bookings = new InMemoryBookings();
        $this->clock = FixedClock::at('2027-03-01 10:00:00');
        $this->bookRoom = new BookRoom($rooms, $this->bookings, new SequentialReferences(), $this->clock);
        $this->cancel = new CancelBooking($this->bookings, $this->clock);
        $this->view = new ViewBooking($this->bookings);
    }

    public function testCancellingFreesTheRoom(): void
    {
        $reference = $this->book()->reference;
        $this->clock->set('2027-03-02 11:00:00');

        $cancelled = ($this->cancel)($reference);

        self::assertEquals($this->clock->now(), $cancelled->cancelledAt);
        self::assertEquals($cancelled, $this->bookings->get($reference));
        self::assertSame(101, $this->book()->room);
    }

    public function testCancellingTwiceIsRefused(): void
    {
        $reference = $this->book()->reference;
        ($this->cancel)($reference);

        $this->expectException(AlreadyCancelled::class);

        ($this->cancel)($reference);
    }

    public function testCancellingTooLateKeepsTheBooking(): void
    {
        $reference = $this->book()->reference;
        $this->clock->set('2027-03-11 10:00:00');

        try {
            ($this->cancel)($reference);
            self::fail('L’heure limite était passée.');
        } catch (CancellationTooLate) {
        }

        self::assertFalse($this->bookings->get($reference)?->isCancelled());
    }

    public function testViewGivesTheBooking(): void
    {
        $booking = $this->book();

        self::assertEquals($booking, ($this->view)($booking->reference));
    }

    public function testAnUnknownReferenceCannotBeViewed(): void
    {
        $this->expectException(BookingNotFound::class);

        ($this->view)('REF-1');
    }

    public function testAnUnknownReferenceCannotBeCancelled(): void
    {
        $this->expectException(BookingNotFound::class);

        ($this->cancel)('REF-1');
    }

    private function book(): Booking
    {
        $utc = new \DateTimeZone('UTC');

        return ($this->bookRoom)(new BookingRequest(
            new \DateTimeImmutable('2027-03-12', $utc),
            new \DateTimeImmutable('2027-03-15', $utc),
            'double',
            2,
            'Ada Martin',
        ));
    }
}
