<?php

namespace App\Tests\Domain;

use App\Domain\HotelTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HotelTimeTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function instants(): iterable
    {
        yield 'été, juste avant minuit à Paris' => ['2027-06-14 21:59:59', '2027-06-14'];
        yield 'été, minuit à Paris' => ['2027-06-14 22:00:00', '2027-06-15'];
        yield 'hiver, juste avant minuit à Paris' => ['2027-01-14 22:59:59', '2027-01-14'];
        yield 'hiver, minuit à Paris' => ['2027-01-14 23:00:00', '2027-01-15'];
    }

    #[DataProvider('instants')]
    public function testTodayIsTheParisDay(string $now, string $today): void
    {
        $now = new \DateTimeImmutable($now, new \DateTimeZone('UTC'));

        self::assertSame($today.' 00:00:00 Europe/Paris', HotelTime::today($now)->format('Y-m-d H:i:s e'));
    }

    public function testAnHourOfADayIsReadInParis(): void
    {
        // Le jour d'un séjour est gardé à minuit UTC : seule sa date compte.
        $day = new \DateTimeImmutable('2027-03-27', new \DateTimeZone('UTC'));

        self::assertSame('2027-03-27 15:00:00 Europe/Paris', HotelTime::on($day, 15)->format('Y-m-d H:i:s e'));
    }
}
