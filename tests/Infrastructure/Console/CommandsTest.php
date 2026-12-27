<?php

namespace App\Tests\Infrastructure\Console;

use App\Tests\Support\InstalledHotel;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;

final class CommandsTest extends KernelTestCase
{
    use InstalledHotel;

    private const STAY = ['arrival' => '2027-03-12', 'departure' => '2027-03-15'];

    protected function setUp(): void
    {
        self::bootKernel();
        self::installHotel();
    }

    public function testSearchThenCreateThenCancel(): void
    {
        $search = $this->command('app:rooms:search', self::STAY + ['--guests' => '2']);
        self::assertSame(0, $search->getStatusCode());
        self::assertMatchesRegularExpression('/double\s+Double\s+2\s+3\s+360,00 €/u', self::plain($search->getDisplay()));
        self::assertStringNotContainsString('simple', $search->getDisplay());

        $create = $this->command('app:booking:create', self::STAY + ['category' => 'double', 'name' => 'Ada Martin', '--guests' => '2']);
        self::assertSame(0, $create->getStatusCode());
        self::assertStringContainsString('chambre 11', $create->getDisplay());
        self::assertStringContainsString('360,00 €', self::plain($create->getDisplay()));
        self::assertMatchesRegularExpression('/[2-9A-Z]{4}(-[2-9A-Z]{4}){3}/', $create->getDisplay());
        $reference = (string) self::bookings()[0]['reference'];

        // En minuscules et sans tirets, comme on la recopie.
        $cancel = $this->command('app:booking:cancel', ['reference' => strtolower($reference)]);
        self::assertSame(0, $cancel->getStatusCode());
        self::assertStringContainsString('annulée', $cancel->getDisplay());
        self::assertNotNull(self::bookings()[0]['cancelled_at']);

        $again = $this->command('app:booking:cancel', ['reference' => implode('-', str_split($reference, 4))]);
        self::assertRefused($again, 'Cette réservation est déjà annulée');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function inexactDates(): iterable
    {
        yield 'sans zéros' => ['2027-3-12'];
        yield '30 février' => ['2027-02-30'];
        yield 'jour puis mois' => ['12/03/2027'];
        yield 'mot' => ['demain'];
        yield 'avec une heure' => ['2027-03-12 10:00'];
        yield 'octet nul' => ["2027-03-12\0"];
        yield 'saut de ligne' => ["2027-03-12\n"];
    }

    #[DataProvider('inexactDates')]
    public function testADateWithoutTheExactFormatIsRefusedInConsole(string $date): void
    {
        foreach ([['app:rooms:search', []], ['app:booking:create', ['category' => 'double', 'name' => 'Ada Martin']]] as [$name, $more]) {
            self::assertRefused($this->command($name, ['arrival' => $date, 'departure' => '2027-03-15'] + $more), 'AAAA-MM-JJ');
        }
        self::assertSame([], self::bookings());
    }

    /**
     * @return iterable<string, array{string, array<string, string>, string}>
     */
    public static function refusals(): iterable
    {
        $booking = self::STAY + ['category' => 'double', 'name' => 'Ada Martin'];
        yield 'départ avant arrivée' => ['app:rooms:search', ['arrival' => '2027-03-15', 'departure' => '2027-03-12'], 'Le départ doit être après'];
        yield 'personnes x' => ['app:rooms:search', self::STAY + ['--guests' => 'x'], 'Nombre de personnes invalide'];
        yield 'personnes -1' => ['app:rooms:search', self::STAY + ['--guests' => '-1'], 'Indiquez au moins une personne'];
        yield 'catégorie inconnue' => ['app:booking:create', ['category' => 'penthouse'] + $booking, 'n’existe pas'];
        yield 'catégorie illisible' => ['app:booking:create', ['category' => "\xFF\0"] + $booking, 'n’existe pas'];
        yield 'nom illisible' => ['app:booking:create', ['name' => "Ada \xFF"] + $booking, 'Le nom doit compter'];
        yield 'référence inconnue' => ['app:booking:cancel', ['reference' => '2222-2222-2222-2222'], 'Aucune réservation'];
        yield 'référence illisible' => ['app:booking:cancel', ['reference' => "\xFF\0"], 'Aucune réservation'];
    }

    /**
     * @param array<string, string> $input
     */
    #[DataProvider('refusals')]
    public function testARefusalGoesToTheErrorOutputWithCode1(string $name, array $input, string $message): void
    {
        self::assertRefused($this->command($name, $input), $message);
        self::assertSame([], self::bookings());
    }

    /**
     * La console journalise la ligne de commande quand elle échoue : ni la référence ni le nom.
     */
    public function testNeitherTheReferenceNorTheNameIsLogged(): void
    {
        self::assertSame(1, $this->runConsole('app:booking:cancel', '2222222222222222'));
        // Le nom abrégé de la commande doit être couvert aussi.
        self::assertSame(1, $this->runConsole('a:b:cr', '2027-03-12', '2027-03-12', 'double', 'Zoé Lefèvre'));
        self::database()->executeStatement('ALTER TABLE booking ADD CONSTRAINT broken CHECK (room < 0)');
        self::assertNotSame(0, $this->runConsole('app:booking:create', '2027-03-12', '2027-03-15', 'double', 'Zoé Lefèvre'));

        $records = self::getContainer()->get(TestHandler::class)->getRecords();
        $log = implode('', array_map(static fn (LogRecord $record): string => (new JsonFormatter())->format($record), $records));
        self::assertStringContainsString('broken', $log, 'Le journal a bien reçu l’erreur.');
        self::assertStringContainsString('exited with code', $log);
        self::assertStringNotContainsString('Lefèvre', $log);
        self::assertStringNotContainsString('2222222222222222', $log);
        self::assertDoesNotMatchRegularExpression('/[2-9A-HJKMNP-TV-Z]{16}/', $log);
    }

    /**
     * Comme en vrai : avec les événements de la console, qui journalisent.
     */
    private function runConsole(string ...$arguments): int
    {
        \assert(null !== self::$kernel);
        $application = new Application(self::$kernel);
        $application->setAutoExit(false);

        return $application->run(new ArgvInput(array_values(['bin/console', ...$arguments])), new BufferedOutput());
    }

    /**
     * @param array<string, string> $input
     */
    private function command(string $name, array $input): CommandTester
    {
        \assert(null !== self::$kernel);
        $tester = new CommandTester((new Application(self::$kernel))->find($name));
        $tester->execute($input, ['capture_stderr_separately' => true]);

        return $tester;
    }

    private static function assertRefused(CommandTester $tester, string $message): void
    {
        self::assertSame(1, $tester->getStatusCode());
        // Le bloc d'erreur va à la ligne selon la largeur du terminal.
        self::assertStringContainsString($message, (string) preg_replace('/\s+/', ' ', $tester->getErrorOutput()));
        self::assertSame('', $tester->getDisplay());
    }

    private static function plain(string $text): string
    {
        return str_replace(["\u{00A0}", "\u{202F}"], ' ', $text);
    }
}
