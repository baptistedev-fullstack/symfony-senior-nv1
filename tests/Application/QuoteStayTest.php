<?php

namespace App\Tests\Application;

use App\Application\QuoteStay;
use App\Application\Refusal\NoRoomLeft;
use App\Application\Refusal\UnknownCategory;
use App\Application\SearchAvailability;
use App\Domain\Booking;
use App\Domain\Money;
use App\Domain\Refusal\NoGuest;
use App\Domain\Refusal\TooManyGuests;
use App\Domain\RoomCategory;
use App\Domain\Stay;
use App\Tests\Support\Memory\FixedClock;
use App\Tests\Support\Memory\InMemoryBookings;
use App\Tests\Support\Memory\InMemoryRooms;
use PHPUnit\Framework\TestCase;

final class QuoteStayTest extends TestCase
{
    private InMemoryBookings $bookings;
    private QuoteStay $quote;

    protected function setUp(): void
    {
        $rooms = new InMemoryRooms();
        $rooms->add(new RoomCategory('single', 'Simple', 1, Money::ofCents(9000)), 1);
        $rooms->add(new RoomCategory('double', 'Double', 2, Money::ofCents(12000)), 101);
        $this->bookings = new InMemoryBookings();
        $this->quote = new QuoteStay($rooms, new SearchAvailability($rooms, $this->bookings, FixedClock::at('2027-03-01 10:00:00')));
    }

    public function testTheChosenCategoryComesWithItsNightsAndTotal(): void
    {
        $offer = ($this->quote)('double', self::day('2027-03-12'), self::day('2027-03-15'), 2);

        self::assertSame('double', $offer->category->code);
        self::assertSame(3, $offer->nights);
        self::assertSame(36000, $offer->total->cents);
    }

    public function testAnUnknownCategoryIsRefused(): void
    {
        $this->expectException(UnknownCategory::class);

        ($this->quote)('suite', self::day('2027-03-12'), self::day('2027-03-15'), 1);
    }

    public function testNobodyIsRefused(): void
    {
        $this->expectException(NoGuest::class);

        ($this->quote)('double', self::day('2027-03-12'), self::day('2027-03-15'), 0);
    }

    public function testTooManyPeopleIsNotAFullHotel(): void
    {
        $this->expectException(TooManyGuests::class);

        ($this->quote)('single', self::day('2027-03-12'), self::day('2027-03-15'), 2);
    }

    public function testAFullCategoryIsRefused(): void
    {
        $this->bookings->add(Booking::confirm(
            'REF-1',
            101,
            new RoomCategory('double', 'Double', 2, Money::ofCents(12000)),
            Stay::restore(self::day('2027-03-12'), self::day('2027-03-15')),
            'Ada Martin',
            2,
            self::day('2027-03-01'),
        ));

        $this->expectException(NoRoomLeft::class);

        ($this->quote)('double', self::day('2027-03-13'), self::day('2027-03-14'), 2);
    }

    private static function day(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day, new \DateTimeZone('UTC'));
    }
}
