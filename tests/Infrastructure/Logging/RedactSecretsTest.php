<?php

namespace App\Tests\Infrastructure\Logging;

use App\Infrastructure\Formats;
use App\Infrastructure\Logging\RedactSecrets;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RedactSecretsTest extends TestCase
{
    public function testTheStackStaysWithoutItsArguments(): void
    {
        // Comme sur une machine qui garde les arguments dans les piles.
        $before = ini_set('zend.exception_ignore_args', '0');
        try {
            $error = self::fail_('Zoé Lefèvre');
        } finally {
            ini_set('zend.exception_ignore_args', (string) $before);
        }
        self::assertSame(['Zoé Lefèvre'], $error->getTrace()[0]['args'] ?? null, 'La pile de PHP porte bien le nom.');

        $record = (new RedactSecrets())(new LogRecord(new \DateTimeImmutable(), 'request', Level::Error, 'Panne', ['exception' => $error]));

        $frame = $record->context['exception']['trace'][0];
        self::assertEqualsCanonicalizing(['file', 'line', 'class', 'function'], array_keys($frame));
        self::assertSame(self::class, $frame['class']);
        self::assertSame('fail_', $frame['function']);
        self::assertSame(__FILE__, $frame['file']);
    }

    #[DataProvider('writtenReferences')]
    public function testNoAcceptedWritingOfAReferenceReachesTheLog(string $path): void
    {
        $url = 'https://hotel.example'.$path;
        // La preuve que le site lirait bien cette adresse comme une réservation.
        $decoded = rawurldecode($path);
        self::assertMatchesRegularExpression('#^/reservations/[0-9A-Za-z-]{1,32}$#D', $decoded);
        self::assertSame('K7QM2345XYZT6789', Formats::parseReference(basename($decoded)));

        $record = (new RedactSecrets())(new LogRecord(new \DateTimeImmutable(), 'request', Level::Error, "Panne sur \"$url\" (from \"$url\")", ['request_uri' => $url]));

        self::assertMatchesRegularExpression('#^https://hotel\.example/(reservations/)?…$#D', $record->context['request_uri']);
        self::assertMatchesRegularExpression('#^Panne sur "https://hotel\.example/(reservations/)?…" \(from "https://hotel\.example/(reservations/)?…"\)$#D', $record->message);
    }

    /** @return iterable<string, array{string}> */
    public static function writtenReferences(): iterable
    {
        yield 'telle quelle' => ['/reservations/K7QM-2345-XYZT-6789'];
        yield 'sans tirets' => ['/reservations/K7QM2345XYZT6789'];
        yield 'barre encodée' => ['/reservations%2FK7QM-2345-XYZT-6789'];
        yield 'barre encodée, sans tirets, en minuscules' => ['/reservations%2fk7qm2345xyzt6789'];
        yield 'tirets encodés' => ['/reservations%2FK7QM%2D2345%2DXYZT%2D6789'];
        yield 'caractères encodés' => ['/reservations%2F%4B%37QM-2345-XYZT-6789'];
        yield 'tout encodé, chemin compris' => ['/%72eservations%2F'.self::encode('K7QM2345XYZT6789')];
        yield 'tirets ailleurs, barre encodée' => ['/reservations%2FK-7QM234-5XYZT67-89'];
    }

    public function testAReferenceAloneIsRedactedWhereverItsDashesAre(): void
    {
        foreach (['K7QM-2345-XYZT-6789', 'k7qm2345xyzt6789', 'K-7QM234-5XYZT67-89'] as $reference) {
            $record = (new RedactSecrets())(new LogRecord(new \DateTimeImmutable(), 'app', Level::Error, "Panne pour $reference."));

            self::assertSame('Panne pour ….', $record->message);
        }
    }

    private static function encode(string $text): string
    {
        return '%'.implode('%', str_split(strtoupper(bin2hex($text)), 2));
    }

    private static function fail_(string $name): \RuntimeException
    {
        return new \RuntimeException('Une panne.');
    }
}
