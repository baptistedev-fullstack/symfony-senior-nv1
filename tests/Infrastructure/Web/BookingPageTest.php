<?php

namespace App\Tests\Infrastructure\Web;

use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\DataProvider;

final class BookingPageTest extends HotelWebTestCase
{
    public function testBookThenViewThenCancel(): void
    {
        $address = $this->bookAndGetAddress();

        $this->client->followRedirect();
        self::assertStringContainsString('Double, chambre 11, du 12 mars 2027 au 15 mars 2027, 3 nuits, 360,00 €', $this->page());
        self::assertStringContainsString('Au nom de Ada Martin, 2 personnes', $this->page());
        self::assertStringContainsString('Annulation possible jusqu’au 10 mars 2027 à 15 h', $this->page());

        $this->client->submitForm('Annuler la réservation');
        self::assertResponseStatusCodeSame(303);
        self::assertResponseHeaderSame('Location', $address);
        $this->client->followRedirect();
        self::assertStringContainsString('Cette réservation est annulée', $this->page());
        self::assertSelectorNotExists('button');
        self::assertNotNull(self::bookings()[0]['cancelled_at']);
    }

    public function testBookingPagesAreNeitherIndexedNorStoredAndOpenNoSession(): void
    {
        $address = $this->bookAndGetAddress();

        foreach (['/reserver/double?'.self::STAY, $address] as $url) {
            $this->client->request('GET', $url);

            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
            self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
            self::assertSelectorExists('meta[name="robots"][content="noindex"]');
            self::assertSelectorExists('meta[name="referrer"][content="same-origin"]');
            self::assertSelectorNotExists('script');
            self::assertFalse($this->client->getResponse()->headers->has('Set-Cookie'), 'Ni session ni cookie.');
        }
    }

    public function testAFullCategoryIs409AndSuggestsANewSearch(): void
    {
        // La suite n'a qu'une chambre.
        $this->client->request('GET', '/reserver/suite?'.self::STAY);
        $form = $this->client->getCrawler()->selectButton('Confirmer la réservation')->form(['reservation[nom]' => 'Li Wei']);
        $this->bookAndGetAddress('suite');

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('Il n’y a plus de chambre libre', $this->page());
        self::assertStringContainsString('nouvelle recherche aux mêmes dates', $this->page());
        self::assertSelectorExists('input#reservation_nom[value="Li Wei"]');
        self::assertCount(1, self::bookings());

        $this->client->clickLink('Chercher aux mêmes dates');
        self::assertSelectorExists('input#arrivee[value="2027-03-12"]');

        $this->client->request('GET', '/reserver/suite?'.self::STAY);
        self::assertResponseStatusCodeSame(409);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badNames(): iterable
    {
        yield 'trop court' => ['A', 'Le nom doit compter de 2 à 100 caractères'];
        yield 'octet nul' => ["Ada\0Martin", 'Le nom doit compter de 2 à 100 caractères'];
        yield 'UTF-8 invalide' => ["Ada \xFF", 'Le nom doit compter de 2 à 100 caractères'];
        yield 'vide' => ['', 'Indiquez votre nom'];
    }

    #[DataProvider('badNames')]
    public function testARefusedNameIsExplainedNextToItsField(string $name, string $message): void
    {
        $this->client->request('POST', '/reserver/double?'.self::STAY, ['reservation' => ['nom' => $name, '_token' => 'csrf-token']], server: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('input#reservation_nom[aria-describedby="reservation_nom_error1"]');
        self::assertSelectorTextContains('#reservation_nom_error1', $message);
        self::assertSame([], self::bookings());
    }

    public function testARefusedStayOffersANewSearch(): void
    {
        $this->client->request('GET', '/reserver/double?arrivee=abc&depart=2027-03-15&personnes=2');

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Date d’arrivée invalide', $this->page());
        self::assertSelectorExists('form[action="/"] input#depart[value="2027-03-15"]');
        self::assertSelectorNotExists('#reservation_nom');

        $this->client->request('GET', '/reserver/simple?'.self::STAY);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('trop de personnes', $this->page());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function inexactDates(): iterable
    {
        yield 'lettres après' => ['2027-03-12abc'];
        yield 'lettre dans le jour' => ['2027-03-1x2'];
        yield 'avec une heure' => ['2027-03-12%2023:00'];
        yield 'sans zéros' => ['2027-3-12'];
    }

    #[DataProvider('inexactDates')]
    public function testAnInexactDateBooksNothing(string $date): void
    {
        $url = '/reserver/double?arrivee='.$date.'&depart=2027-03-15&personnes=2';

        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Date d’arrivée invalide', $this->page());

        $this->client->request('POST', $url, ['reservation' => ['nom' => 'Ada Martin', '_token' => 'csrf-token']], server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([], self::bookings());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function refusedPagesWithAddedParameters(): iterable
    {
        foreach (['_query=x', '_query[personnes]=4', '_fragment[]=x', '_locale[]=x'] as $added) {
            yield 'trop petite, '.$added => ['/reserver/simple?'.self::STAY.'&'.$added, 422];
            yield 'complète, '.$added => ['/reserver/suite?'.self::STAY.'&'.$added, 409];
        }
    }

    #[DataProvider('refusedPagesWithAddedParameters')]
    public function testAnAddedParameterNeverReachesTheLinkToANewSearch(string $url, int $status): void
    {
        $this->bookAndGetAddress('suite');

        $this->client->request('GET', $url);

        self::assertResponseStatusCodeSame($status);
        self::assertSame('/?'.self::STAY, $this->client->getCrawler()->selectLink('Chercher aux mêmes dates')->attr('href'));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function addressPairs(): iterable
    {
        yield 'même /64' => ['2001:db8:1:2::1', '2001:db8:1:2:ffff:ffff:ffff:ffff', true];
        yield 'deux /64' => ['2001:db8:1:2::1', '2001:db8:1:3::1', false];
        yield 'IPv4 entière' => ['192.0.2.7', '192.0.2.8', false];
        yield 'IPv4 écrite en IPv6' => ['192.0.2.7', '::ffff:192.0.2.7', true];
        yield 'deux IPv4 écrites en IPv6' => ['::ffff:192.0.2.7', '::ffff:192.0.2.8', false];
    }

    #[DataProvider('addressPairs')]
    public function testTheLimitFollowsTheNetworkOfTheVisitor(string $first, string $second, bool $shared): void
    {
        $url = '/reserver/double?'.self::STAY;
        for ($i = 0; $i < 10; ++$i) {
            $this->client->request('POST', $url, server: ['REMOTE_ADDR' => $first]);
            self::assertResponseIsSuccessful();
        }

        $this->client->request('POST', $url, server: ['REMOTE_ADDR' => $second]);

        self::assertResponseStatusCodeSame($shared ? 429 : 200);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unknownAddresses(): iterable
    {
        yield 'catégorie inconnue' => ['GET', '/reserver/penthouse?'.self::STAY];
        yield 'catégorie inconnue, envoi' => ['POST', '/reserver/penthouse?'.self::STAY];
        yield 'catégorie octet nul' => ['GET', '/reserver/double%00?'.self::STAY];
        yield 'catégorie UTF-8 invalide' => ['GET', '/reserver/%FF?'.self::STAY];
        yield 'référence inconnue' => ['GET', '/reservations/2222-2222-2222-2222'];
        yield 'référence mal formée' => ['GET', '/reservations/abc'];
        yield 'référence octet nul' => ['GET', '/reservations/2222222222222%00'];
        yield 'référence UTF-8 invalide' => ['GET', '/reservations/%FF%FE'];
        yield 'annulation octet nul' => ['POST', '/reservations/%00/annuler'];
        yield 'annulation inconnue' => ['POST', '/reservations/2222222222222222/annuler'];
    }

    #[DataProvider('unknownAddresses')]
    public function testAnUnknownAddressIs404(string $method, string $url): void
    {
        $this->client->request($method, $url, ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseStatusCodeSame(404);
    }

    public function testAReferenceTypedInLowercaseWithoutDashesIsFound(): void
    {
        $address = $this->bookAndGetAddress();

        $this->client->request('GET', '/reservations/'.strtolower(str_replace('-', '', basename($address))));

        self::assertResponseIsSuccessful();
    }

    public function testTheEleventhBookingIs429(): void
    {
        for ($i = 0; $i < 12; ++$i) {
            $this->client->request('GET', '/reserver/double?'.self::STAY);
            self::assertResponseIsSuccessful('Les affichages ne comptent pas.');
        }

        // Des refus aussi comptent : ce sont des envois.
        for ($i = 0; $i < 10; ++$i) {
            $this->client->request('POST', '/reserver/double?'.self::STAY);
            self::assertResponseIsSuccessful();
        }
        $this->client->request('POST', '/reserver/double?'.self::STAY);
        self::assertResponseStatusCodeSame(429);

        $this->client->request('POST', '/reserver/simple?'.self::STAY);
        self::assertResponseStatusCodeSame(429, 'La limite vaut par adresse IP, pas par page.');

        $this->client->request('POST', '/reserver/double?'.self::STAY, server: ['REMOTE_ADDR' => '192.0.2.7']);
        self::assertResponseIsSuccessful('Une autre adresse IP a son propre compte.');
    }

    /**
     * La base refuse l'annulation avec un message qui cite toute la ligne : la référence et le nom.
     */
    public function testTheReferenceIsNotLogged(): void
    {
        $address = $this->bookAndGetAddress(name: 'Zoé Lefèvre');
        $reference = str_replace('-', '', basename($address));
        // L'envoi du formulaire porte le nom : il a lui aussi son journal.
        $this->assertNothingSecretIn($this->log(), $reference);

        // Une autre méthode sur la même adresse : le routeur cite alors l'adresse dans son erreur.
        $this->client->request('GET', $address.'/annuler');
        self::assertResponseStatusCodeSame(405);
        $this->assertNothingSecretIn($this->log(), $reference);

        $this->client->request('GET', $address);
        self::database()->executeStatement('ALTER TABLE booking ADD CONSTRAINT broken CHECK (cancelled_at IS NULL)');
        $this->client->submitForm('Annuler la réservation');

        self::assertResponseStatusCodeSame(500);
        $log = $this->log();
        self::assertStringContainsString('broken', $log, 'Le journal a bien reçu l’erreur.');
        self::assertStringContainsString('Matched route', $log);
        self::assertStringContainsString('/reservations/…', $log);
        self::assertStringContainsString('"function":"save"', $log, 'La pile d’appels aide à déboguer.');
        $this->assertNothingSecretIn($log, $reference);
    }

    private function log(): string
    {
        $records = self::getContainer()->get(TestHandler::class)->getRecords();
        self::assertNotEmpty($records);

        return implode('', array_map(static fn (LogRecord $record): string => (new JsonFormatter())->format($record), $records));
    }

    private function assertNothingSecretIn(string $log, string $reference): void
    {
        foreach ([$reference, implode('-', str_split($reference, 4)), 'Lefèvre'] as $secret) {
            self::assertStringNotContainsStringIgnoringCase($secret, $log);
        }
    }
}
