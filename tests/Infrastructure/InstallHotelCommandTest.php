<?php

namespace App\Tests\Infrastructure;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class InstallHotelCommandTest extends KernelTestCase
{
    private CommandTester $command;

    protected function setUp(): void
    {
        $this->command = new CommandTester((new Application(self::bootKernel()))->find('app:hotel:install'));
        // Une course interrompue peut avoir laissé des lignes. La transaction du test les rend après.
        $connection = self::getContainer()->get(Connection::class);
        $connection->executeStatement('DELETE FROM booking');
        $connection->executeStatement('DELETE FROM room');
        $connection->executeStatement('DELETE FROM room_category');
    }

    public function testTheWholeHotelIsInstalled(): void
    {
        $this->install();

        self::assertStringContainsString('4 catégories et 14 chambres', $this->command->getDisplay());
        self::assertSame([
            ['code' => 'double', 'name' => 'Double', 'capacity' => 2, 'nightly_price_cents' => 12000, 'rooms' => '11,12,13,14,15,16'],
            ['code' => 'familiale', 'name' => 'Familiale', 'capacity' => 4, 'nightly_price_cents' => 18000, 'rooms' => '21,22,23'],
            ['code' => 'simple', 'name' => 'Simple', 'capacity' => 1, 'nightly_price_cents' => 8000, 'rooms' => '1,2,3,4'],
            ['code' => 'suite', 'name' => 'Suite', 'capacity' => 2, 'nightly_price_cents' => 32000, 'rooms' => '31'],
        ], $this->hotel());
    }

    public function testInstallingTwiceChangesNothing(): void
    {
        $this->install();
        // Un tarif changé depuis ne doit pas revenir à sa première valeur.
        self::getContainer()->get(Connection::class)->executeStatement("UPDATE room_category SET nightly_price_cents = 35000 WHERE code = 'suite'");
        $before = $this->hotel();

        $this->install();

        self::assertStringContainsString('déjà installé', $this->command->getDisplay());
        self::assertSame($before, $this->hotel());
    }

    private function install(): void
    {
        self::assertSame(0, $this->command->execute([]));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function hotel(): array
    {
        return self::getContainer()->get(Connection::class)->fetchAllAssociative(<<<'SQL'
            SELECT c.code, c.name, c.capacity, c.nightly_price_cents, string_agg(r.number::text, ',' ORDER BY r.number) AS rooms
            FROM room_category c LEFT JOIN room r ON r.category_code = c.code
            GROUP BY c.code ORDER BY c.code
            SQL);
    }
}
