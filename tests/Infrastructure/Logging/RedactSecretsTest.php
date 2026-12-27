<?php

namespace App\Tests\Infrastructure\Logging;

use App\Infrastructure\Logging\RedactSecrets;
use Monolog\Level;
use Monolog\LogRecord;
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

    private static function fail_(string $name): \RuntimeException
    {
        return new \RuntimeException('Une panne.');
    }
}
