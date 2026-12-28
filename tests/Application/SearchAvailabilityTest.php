<?php

namespace App\Tests\Application;

use App\Application\AvailableCategory;
use App\Application\SearchAvailability;
use App\Domain\Booking;
use App\Domain\Money;
use App\Domain\Refusal\ArrivalInPast;
use App\Domain\Refusal\NoGuest;
use App\Domain\RoomCategory;
use App\Domain\Stay;
use App\Tests\Support\Memory\FixedClock;
use App\Tests\Support\Memory\InMemoryBookings;
use App\Tests\Support\Memory\InMemoryRooms;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SearchAvailabilityTest extends TestCase
{
    private InMemoryRooms $rooms;
    private InMemoryBookings $bookings;
    private FixedClock $clock;
    private SearchAvailability $search;

    protected function setUp(): void
    {
        $this->rooms = new InMemoryRooms();
        $this->rooms->add(new RoomCategory('single', 'Simple', 1, Money::ofCents(9000)), 1);
        $this->rooms->add(new RoomCategory('double', 'Double', 2, Money::ofCents(12000)), 101, 102);
        $this->rooms->add(new RoomCategory('family', 'Familiale', 4, Money::ofCents(18000)), 301);
        $this->bookings = new InMemoryBookings();
        $this->clock = FixedClock::at('2027-03-01 10:00:00');
        $this->search = new SearchAvailability($this->rooms, $this->bookings, $this->clock);
    }

    public function testEachFreeCategoryComesWithItsNightsAndTotal(): void
    {
        $found = ($this->search)(self::day('2027-03-12'), self::day('2027-03-15'), 1);

        self::assertSame(['single', 'double', 'family'], self::codes($found));
        self::assertSame(3, $found[1]->nights);
        self::assertSame(36000, $found[1]->total->cents);
    }

    public function testSearchHidesFullAndTooSmallCategories(): void
    {
        $this->book(301, 'family', '2027-03-14', '2027-03-16');
        // Une des deux chambres doubles reste libre : la catégorie reste proposée.
        $this->book(101, 'double', '2027-03-12', '2027-03-15');

        $found = ($this->search)(self::day('2027-03-12'), self::day('2027-03-15'), 2);

        self::assertSame(['double'], self::codes($found));
    }

    public function testNothingFree(): void
    {
        $this->book(301, 'family', '2027-03-12', '2027-03-15');

        self::assertSame([], ($this->search)(self::day('2027-03-12'), self::day('2027-03-15'), 3));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function noGuests(): iterable
    {
        yield 'zéro' => [0];
        yield 'négatif' => [-1];
    }

    #[DataProvider('noGuests')]
    public function testSearchingForNobodyIsRefused(int $guests): void
    {
        $this->expectException(NoGuest::class);

        ($this->search)(self::day('2027-03-12'), self::day('2027-03-15'), $guests);
    }

    public function testTodayIsTheParisDay(): void
    {
        // À 22 h 30 UTC en été, on est déjà le 15 à Paris.
        $this->clock->set('2027-06-14 22:30:00');

        self::assertNotEmpty(($this->search)(self::day('2027-06-15'), self::day('2027-06-16'), 1));

        $this->expectException(ArrivalInPast::class);

        ($this->search)(self::day('2027-06-14'), self::day('2027-06-16'), 1);
    }

    private function book(int $room, string $code, string $arrival, string $departure): void
    {
        $category = $this->rooms->category($code);
        self::assertNotNull($category);

        $this->bookings->add(Booking::confirm(
            'REF-'.$room,
            $room,
            $category,
            Stay::restore(self::day($arrival), self::day($departure)),
            'Ada Martin',
            1,
            $this->clock->now(),
        ));
    }

    /**
     * @param list<AvailableCategory> $found
     *
     * @return list<string>
     */
    private static function codes(array $found): array
    {
        return array_map(static fn (AvailableCategory $available): string => $available->category->code, $found);
    }

    private static function day(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day, new \DateTimeZone('UTC'));
    }
}
