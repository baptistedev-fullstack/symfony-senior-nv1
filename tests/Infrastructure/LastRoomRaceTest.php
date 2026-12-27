<?php

namespace App\Tests\Infrastructure;

use App\Application\Refusal\NoRoomLeft;
use App\Tests\Support\Race\BookingsBehindBarrier;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Process\Process;

/**
 * Les autres processus ne voient que ce qui est vraiment enregistré : pas de transaction de test ici,
 * donc un nettoyage à la main.
 */
#[SkipDatabaseRollback]
final class LastRoomRaceTest extends KernelTestCase
{
    private const PEOPLE = 8;

    private Connection $connection;

    /** @var list<Process> */
    private array $people = [];

    protected function setUp(): void
    {
        $this->connection = self::getContainer()->get(Connection::class);
        // Un essai tué en pleine course a pu laisser des lignes.
        $this->removeTheSuite();
        $this->connection->executeStatement("INSERT INTO room_category (code, name, capacity, nightly_price_cents) VALUES ('suite', 'Suite', 2, 32000)");
        $this->connection->executeStatement("INSERT INTO room (number, category_code) VALUES (31, 'suite')");
    }

    protected function tearDown(): void
    {
        foreach ($this->people as $person) {
            $person->stop(0);
        }
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        $this->connection->executeStatement('SELECT pg_advisory_unlock_all()');
        $this->removeTheSuite();
        $this->connection->close();

        parent::tearDown();
    }

    public function testSimultaneousRequestsForTheLastRoom(): void
    {
        $this->connection->executeStatement('SELECT pg_advisory_lock(?)', [BookingsBehindBarrier::BARRIER]);
        for ($i = 0; $i < self::PEOPLE; ++$i) {
            $this->startAPerson();
        }

        // Toutes ont vu la chambre 31 libre, et aucune n'a encore écrit : la course est réelle.
        $this->waitUntilThisConnectionBlocks(self::PEOPLE);
        self::assertSame(0, $this->countBookings());
        $this->connection->executeStatement('SELECT pg_advisory_unlock(?)', [BookingsBehindBarrier::BARRIER]);

        $results = [];
        $errors = '';
        foreach ($this->people as $person) {
            $person->wait();
            $results[] = $person->getOutput();
            $errors .= $person->getErrorOutput();
        }
        $results = array_count_values($results);
        ksort($results);

        self::assertSame([NoRoomLeft::class => self::PEOPLE - 1, 'réservé' => 1], $results, $errors);
        self::assertSame(1, $this->countBookings());
    }

    /**
     * Sans FOR UPDATE, la course ne finit en interblocage que de temps en temps. Ici, son absence se voit à chaque fois.
     */
    public function testARequestWaitsForItsTurnOnTheRoom(): void
    {
        $this->connection->beginTransaction();
        $this->connection->executeStatement('SELECT number FROM room WHERE number = 31 FOR UPDATE');
        $person = $this->startAPerson();

        $this->waitUntilThisConnectionBlocks(1);
        $this->connection->commit();
        $person->wait();

        self::assertSame('réservé', $person->getOutput(), $person->getErrorOutput());
    }

    private function startAPerson(): Process
    {
        $person = new Process([\PHP_BINARY, \dirname(__DIR__).'/Support/Race/book-the-suite.php'], env: ['APP_ENV' => 'test'], timeout: 60);
        $person->start();

        return $this->people[] = $person;
    }

    /**
     * PostgreSQL dit lui-même quelles connexions attendent un verrou tenu par celle-ci. Lu dans pg_locks,
     * car pg_stat_activity reste figé pendant une transaction.
     */
    private function waitUntilThisConnectionBlocks(int $expected): void
    {
        $deadline = microtime(true) + 30;
        do {
            $blocked = $this->connection->fetchOne('SELECT COUNT(DISTINCT pid) FROM pg_locks WHERE NOT granted AND pg_backend_pid() = ANY(pg_blocking_pids(pid))');
            if ($expected === $blocked) {
                return;
            }
            foreach ($this->people as $person) {
                if (!$person->isRunning()) {
                    self::fail('Une demande a fini sans attendre : '.$person->getOutput().$person->getErrorOutput());
                }
            }
            usleep(20_000);
        } while (microtime(true) < $deadline);

        self::fail(\sprintf('%d demandes en attente au lieu de %d.', $blocked, $expected));
    }

    private function countBookings(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM booking WHERE room = 31');
    }

    private function removeTheSuite(): void
    {
        $this->connection->executeStatement('DELETE FROM booking WHERE room = 31');
        $this->connection->executeStatement('DELETE FROM room WHERE number = 31');
        $this->connection->executeStatement("DELETE FROM room_category WHERE code = 'suite'");
    }
}
