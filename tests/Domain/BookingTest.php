<?php

namespace App\Tests\Domain;

use App\Domain\Booking;
use App\Domain\Money;
use App\Domain\Refusal\AlreadyCancelled;
use App\Domain\Refusal\CancellationTooLate;
use App\Domain\Refusal\InvalidGuestName;
use App\Domain\Refusal\TooManyGuests;
use App\Domain\RoomCategory;
use App\Domain\Stay;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BookingTest extends TestCase
{
    public function testConfirmKeepsWhatWasAsked(): void
    {
        $booking = self::confirm(guests: 2);

        self::assertSame('REF', $booking->reference);
        self::assertSame(12, $booking->room);
        self::assertSame('double', $booking->categoryCode);
        self::assertSame(3, $booking->stay->nights());
        self::assertSame('Ada Martin', $booking->guestName);
        self::assertSame(2, $booking->guests);
        self::assertFalse($booking->isCancelled());
        self::assertNull($booking->cancelledAt);
    }

    public function testTotalIsPriceTimesNights(): void
    {
        self::assertSame(36000, self::confirm()->total->cents);
    }

    public function testConfirmChecksTheCapacity(): void
    {
        $this->expectException(TooManyGuests::class);

        self::confirm(guests: 3);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function acceptedNames(): iterable
    {
        yield 'deux caractères' => ['Li', 'Li'];
        yield 'cent caractères accentués' => [str_repeat('é', 100), str_repeat('é', 100)];
        yield 'espaces des bords' => ["  \t Ada Martin \u{A0}\n", 'Ada Martin'];
        // Ces deux caractères invisibles font partie de l'orthographe de certaines écritures.
        yield 'antiliant sans chasse' => ["می\u{200C}خواه", "می\u{200C}خواه"];
        yield 'liant sans chasse' => ["क्\u{200D}ष", "क्\u{200D}ष"];
    }

    #[DataProvider('acceptedNames')]
    public function testAGuestNameIsTrimmed(string $given, string $kept): void
    {
        self::assertSame($kept, self::confirm(guestName: $given)->guestName);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedNames(): iterable
    {
        yield 'vide' => [''];
        yield 'un caractère' => ['A'];
        yield 'un caractère entre des espaces' => ['  A  '];
        yield '101 caractères' => [str_repeat('é', 101)];
        // PostgreSQL refuserait ces deux noms avec une erreur technique.
        yield 'caractère de contrôle' => ["Ada\0Martin"];
        yield 'UTF-8 invalide' => ["Ada \xC3\x28"];
        // mb_trim remplacerait l'octet par « ? » : il faut refuser avant de retirer les espaces.
        yield 'UTF-8 invalide entre des espaces' => [" Ada \xC3\x28 "];
        // Un sens d'écriture forcé ou un caractère invisible tromperait la lecture du nom.
        yield 'sens d’écriture inversé' => ["Ada \u{202E}nitraM"];
        yield 'espace sans chasse' => ["Ada\u{200B}Martin"];
        yield 'trait d’union conditionnel' => ["Ada\u{AD}Martin"];
        yield 'séparateur de ligne' => ["Ada\u{2028}Martin"];
        yield 'séparateur de paragraphe' => ["Ada\u{2029}Martin"];
        yield 'seulement des liants' => ["\u{200C}\u{200D}"];
        yield 'seulement des signes combinants invisibles' => ["\u{34F}\u{34F}"];
        yield 'seulement des remplissages hangul' => ["\u{3164}\u{3164}"];
        yield 'seulement des cellules braille vides' => ["\u{2800}\u{2800}"];
    }

    #[DataProvider('refusedNames')]
    public function testAnInvalidGuestNameIsRefused(string $name): void
    {
        $this->expectException(InvalidGuestName::class);

        self::confirm(guestName: $name);
    }

    public function testCancellationDeadline(): void
    {
        $onTime = self::confirm();
        $onTime->cancel(self::paris('2027-03-10 15:00:00'));

        self::assertTrue($onTime->isCancelled());
        self::assertEquals(self::paris('2027-03-10 15:00:00'), $onTime->cancelledAt);

        $late = self::confirm();
        try {
            $late->cancel(self::paris('2027-03-10 15:00:01'));
            self::fail('Une annulation après 15 h devait être refusée.');
        } catch (CancellationTooLate) {
            self::assertFalse($late->isCancelled());
        }
    }

    public function testTooLateToCancelStartsRightAfterTheDeadline(): void
    {
        $booking = self::confirm();

        self::assertFalse($booking->isTooLateToCancel(self::paris('2027-03-10 15:00:00')));
        // Les instants sont comptés à la seconde, comme dans cancel().
        self::assertFalse($booking->isTooLateToCancel(self::paris('2027-03-10 15:00:00.9')));
        self::assertTrue($booking->isTooLateToCancel(self::paris('2027-03-10 15:00:01')));
    }

    public function testDeadlineIsAt15ParisTimeAcrossDaylightSaving(): void
    {
        // Le changement d'heure a lieu le 28 mars 2027 : le 27, Paris est encore à UTC+1.
        $booking = self::confirm(arrival: '2027-03-29', departure: '2027-03-31');

        self::assertSame('2027-03-27 14:00:00 UTC', $booking->cancellationDeadline()->format('Y-m-d H:i:s e'));
    }

    public function testCancellingTwiceIsRefused(): void
    {
        $booking = self::confirm();
        $first = self::paris('2027-03-01 10:00:00');
        $booking->cancel($first);

        try {
            // Après l'heure limite : la réponse reste « déjà annulée », pas « trop tard ».
            $booking->cancel(self::paris('2027-03-11 10:00:00'));
            self::fail('Une seconde annulation devait être refusée.');
        } catch (AlreadyCancelled) {
            self::assertEquals($first, $booking->cancelledAt);
        }
    }

    public function testInstantsAreKeptToTheSecondInUtc(): void
    {
        $booking = self::confirm(now: self::paris('2027-03-01 10:00:00.987654'));
        $booking->cancel(self::paris('2027-03-02 11:30:45.123456'));

        self::assertNotNull($booking->cancelledAt);
        self::assertSame('2027-03-01 09:00:00.000000 UTC', $booking->bookedAt->format('Y-m-d H:i:s.u e'));
        self::assertSame('2027-03-02 10:30:45.000000 UTC', $booking->cancelledAt->format('Y-m-d H:i:s.u e'));
    }

    public function testRestoreKeepsTheStoredValuesWithoutApplyingTheRulesAgain(): void
    {
        $booking = Booking::restore(
            'REF', 12, 'double', Stay::restore(self::paris('2020-01-01'), self::paris('2020-01-03')),
            'Ada Martin', 2, Money::ofCents(999), self::paris('2019-12-01 12:00:00.5'), self::paris('2019-12-02 12:00:00.5'),
        );

        self::assertSame(999, $booking->total->cents);
        self::assertTrue($booking->isCancelled());
        self::assertNotNull($booking->cancelledAt);
        self::assertSame('2019-12-01 11:00:00.000000 UTC', $booking->bookedAt->format('Y-m-d H:i:s.u e'));
        self::assertSame('2019-12-02 11:00:00.000000 UTC', $booking->cancelledAt->format('Y-m-d H:i:s.u e'));
    }

    private static function confirm(
        string $arrival = '2027-03-12',
        string $departure = '2027-03-15',
        string $guestName = 'Ada Martin',
        int $guests = 1,
        ?\DateTimeImmutable $now = null,
    ): Booking {
        return Booking::confirm(
            'REF',
            12,
            new RoomCategory('double', 'Double', 2, Money::ofCents(12000)),
            Stay::restore(self::paris($arrival), self::paris($departure)),
            $guestName,
            $guests,
            $now ?? self::paris('2027-03-01 10:00:00'),
        );
    }

    private static function paris(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('Europe/Paris'));
    }
}
