<?php

namespace App\Tests\Infrastructure;

use App\Domain\Booking;
use App\Infrastructure\Persistence\BookingRecord;
use App\Infrastructure\Persistence\BookingTranslator;
use PHPUnit\Framework\TestCase;

final class BookingTranslatorTest extends TestCase
{
    /**
     * Une propriété ajoutée à l'entité mais oubliée ici ou dans le traducteur fait échouer ce test.
     */
    public function testEveryRecordPropertyIsTranslated(): void
    {
        $translator = new BookingTranslator();
        $source = self::record('REF-1', 12, 'double', '2027-03-12', '2027-03-15', 'Ada Martin', 2, 36000, '2027-03-01 10:00:00', '2027-03-02 11:30:45');
        $target = self::record('REF-2', 31, 'suite', '2028-05-01', '2028-05-02', 'Li Wei', 1, 32000, '2028-04-01 08:00:00', null);
        $properties = (new \ReflectionClass(BookingRecord::class))->getProperties();
        self::assertNotEmpty($properties);

        foreach ($properties as $property) {
            self::assertNotEquals($property->getValue($source), $property->getValue($target), $property->getName());
        }

        $translator->copy($translator->toDomain($source), $target);

        foreach ($properties as $property) {
            self::assertEquals($property->getValue($source), $property->getValue($target), $property->getName());
        }
    }

    /**
     * Part du métier : un champ ajouté à Booking avec une valeur par défaut, mais oublié dans l'entité,
     * aurait la même valeur dans les deux réservations.
     */
    public function testEveryBookingPropertyIsTranslated(): void
    {
        $translator = new BookingTranslator();
        $first = $translator->toDomain(self::record('REF-1', 12, 'double', '2027-03-12', '2027-03-15', 'Ada Martin', 2, 36000, '2027-03-01 10:00:00', '2027-03-02 11:30:45'));
        $second = $translator->toDomain(self::record('REF-2', 31, 'suite', '2028-05-01', '2028-05-02', 'Li Wei', 1, 32000, '2028-04-01 08:00:00', null));
        $properties = (new \ReflectionClass(Booking::class))->getProperties();
        self::assertNotEmpty($properties);

        foreach ($properties as $property) {
            self::assertNotEquals($property->getValue($first), $property->getValue($second), $property->getName());
        }
    }

    private static function record(
        string $reference,
        int $room,
        string $categoryCode,
        string $arrival,
        string $departure,
        string $guestName,
        int $guests,
        int $totalCents,
        string $bookedAt,
        ?string $cancelledAt,
    ): BookingRecord {
        $utc = new \DateTimeZone('UTC');
        $record = new BookingRecord();
        $record->reference = $reference;
        $record->room = $room;
        $record->categoryCode = $categoryCode;
        $record->arrival = new \DateTimeImmutable($arrival, $utc);
        $record->departure = new \DateTimeImmutable($departure, $utc);
        $record->guestName = $guestName;
        $record->guests = $guests;
        $record->totalCents = $totalCents;
        $record->bookedAt = new \DateTimeImmutable($bookedAt, $utc);
        $record->cancelledAt = null === $cancelledAt ? null : new \DateTimeImmutable($cancelledAt, $utc);

        return $record;
    }
}
