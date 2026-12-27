<?php

namespace App\Tests\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Le web et la console lisent l'entrée, appellent un cas d'usage et affichent : ni port de stockage, ni entité.
 */
final class EntryPointsTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function entryPoints(): iterable
    {
        $root = \dirname(__DIR__, 2).'/src/Infrastructure/';
        foreach ([...glob($root.'Web/*.php') ?: [], ...glob($root.'Web/Form/*.php') ?: [], ...glob($root.'Console/*.php') ?: []] as $file) {
            // L'installation de l'hôtel écrit les tables elle-même : elle n'a pas de cas d'usage.
            if (!str_ends_with($file, 'InstallHotelCommand.php')) {
                yield basename($file) => [$file];
            }
        }
    }

    #[DataProvider('entryPoints')]
    public function testAnEntryPointOnlyGoesThroughUseCases(string $file): void
    {
        $code = (string) file_get_contents($file);

        self::assertDoesNotMatchRegularExpression('/App\\\\Application\\\\Port|App\\\\Infrastructure\\\\Persistence|Doctrine\\\\ORM|Doctrine\\\\Persistence/', $code);
        // Pas de SQL non plus. La seule exception : le contrôle « prêt » demande si la base répond.
        if (!str_ends_with($file, 'Web/HealthController.php')) {
            self::assertDoesNotMatchRegularExpression('/Doctrine\\\\DBAL/', $code);
        }
    }
}
