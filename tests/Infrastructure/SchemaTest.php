<?php

namespace App\Tests\Infrastructure;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SchemaTest extends KernelTestCase
{
    /**
     * Doctrine n'y voit qu'un index sur « room » : lui seul ne remarquerait pas un EXCLUDE disparu.
     */
    public function testTheConstraintExistsInPostgres(): void
    {
        $constraint = self::getContainer()->get(Connection::class)->fetchAssociative(
            "SELECT contype, pg_get_constraintdef(oid) AS definition FROM pg_constraint WHERE conname = 'booking_no_overlap'",
        );

        self::assertSame([
            'contype' => 'x',
            'definition' => "EXCLUDE USING gist (room WITH =, daterange(arrival, departure, '[)'::text) WITH &&) WHERE ((cancelled_at IS NULL))",
        ], $constraint);
    }
}
