<?php

namespace App\Tests\Domain;

use App\Domain\Refusal\ArrivalInPast;
use App\Domain\Refusal\ArrivalTooFar;
use App\Domain\Refusal\DepartureNotAfterArrival;
use App\Domain\Refusal\Refusal;
use App\Domain\Refusal\StayTooLong;
use App\Domain\Stay;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StayTest extends TestCase
{
    private const TODAY = '2027-06-15';

    /**
     * @return iterable<string, array{string, string, class-string<Refusal>|null}>
     */
    public static function stays(): iterable
    {
        yield 'départ le jour de l’arrivée' => ['2027-06-20', '2027-06-20', DepartureNotAfterArrival::class];
        yield 'départ avant l’arrivée' => ['2027-06-20', '2027-06-19', DepartureNotAfterArrival::class];
        yield 'une nuit' => ['2027-06-20', '2027-06-21', null];
        yield '30 nuits' => ['2027-06-20', '2027-07-20', null];
        yield '31 nuits' => ['2027-06-20', '2027-07-21', StayTooLong::class];
        yield 'arrivée hier' => ['2027-06-14', '2027-06-16', ArrivalInPast::class];
        yield 'arrivée aujourd’hui' => ['2027-06-15', '2027-06-16', null];
        yield 'arrivée dans un an' => ['2028-06-15', '2028-06-16', null];
        yield 'arrivée dans un an et un jour' => ['2028-06-16', '2028-06-17', ArrivalTooFar::class];
    }

    /**
     * @param class-string<Refusal>|null $expectedRefusal
     */
    #[DataProvider('stays')]
    public function testStayRules(string $arrival, string $departure, ?string $expectedRefusal): void
    {
        if (null !== $expectedRefusal) {
            $this->expectException($expectedRefusal);
        }

        $stay = Stay::request(self::day($arrival), self::day($departure), self::day(self::TODAY));

        self::assertSame($arrival, $stay->arrival->format('Y-m-d'));
        self::assertSame($departure, $stay->departure->format('Y-m-d'));
    }

    public function testAYearAfterALeapDayEndsOnTheFirstOfMarch(): void
    {
        $leapDay = self::day('2028-02-29');

        self::assertSame(1, Stay::request(self::day('2029-03-01'), self::day('2029-03-02'), $leapDay)->nights());

        $this->expectException(ArrivalTooFar::class);

        Stay::request(self::day('2029-03-02'), self::day('2029-03-03'), $leapDay);
    }

    public function testTheDayIsKeptAtMidnightUtc(): void
    {
        $paris = new \DateTimeZone('Europe/Paris');
        // Le 20 à 00 h 30 à Paris est encore le 19 en UTC : c'est le jour saisi qui compte.
        $arrival = new \DateTimeImmutable('2027-06-20 00:30:00', $paris);
        $departure = new \DateTimeImmutable('2027-06-22 23:45:00', $paris);

        foreach ([Stay::request($arrival, $departure, self::day(self::TODAY)), Stay::restore($arrival, $departure)] as $stay) {
            self::assertSame('2027-06-20 00:00:00.000000 UTC', $stay->arrival->format('Y-m-d H:i:s.u e'));
            self::assertSame('2027-06-22 00:00:00.000000 UTC', $stay->departure->format('Y-m-d H:i:s.u e'));
        }
    }

    public function testTodayIsComparedAsADayNotAsAnInstant(): void
    {
        $today = new \DateTimeImmutable('2027-06-15 23:59:59', new \DateTimeZone('Europe/Paris'));

        $stay = Stay::request(self::day('2027-06-15'), self::day('2027-06-16'), $today);

        self::assertSame(1, $stay->nights());
    }

    public function testNightsAcrossDaylightSaving(): void
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $spring = Stay::restore(new \DateTimeImmutable('2027-03-27', $paris), new \DateTimeImmutable('2027-03-29', $paris));
        $autumn = Stay::restore(new \DateTimeImmutable('2027-10-30', $paris), new \DateTimeImmutable('2027-11-01', $paris));

        self::assertSame(2, $spring->nights());
        self::assertSame(2, $autumn->nights());
    }

    public function testDepartureDayDoesNotOverlap(): void
    {
        $stay = Stay::restore(self::day('2027-03-12'), self::day('2027-03-15'));
        $next = Stay::restore(self::day('2027-03-15'), self::day('2027-03-16'));
        $crossing = Stay::restore(self::day('2027-03-14'), self::day('2027-03-16'));

        self::assertFalse($stay->overlaps($next));
        self::assertFalse($next->overlaps($stay));
        self::assertTrue($stay->overlaps($crossing));
        self::assertTrue($crossing->overlaps($stay));
    }

    public function testRestoreAcceptsAPastStay(): void
    {
        $stay = Stay::restore(self::day('2020-01-01'), self::day('2020-03-01'));

        self::assertSame(60, $stay->nights());
    }

    public function testRestoreStillChecksTheOrderOfTheDates(): void
    {
        $this->expectException(DepartureNotAfterArrival::class);

        Stay::restore(self::day('2027-03-12'), self::day('2027-03-12'));
    }

    private static function day(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day, new \DateTimeZone('UTC'));
    }
}
