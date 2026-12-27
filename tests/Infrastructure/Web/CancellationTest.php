<?php

namespace App\Tests\Infrastructure\Web;

use PHPUnit\Framework\Attributes\DataProvider;

final class CancellationTest extends HotelWebTestCase
{
    public function testCancellingTwiceSaysSo(): void
    {
        $this->bookAndGetAddress();
        $this->client->followRedirect();
        $form = $this->client->getCrawler()->selectButton('Annuler la réservation')->form();

        $this->client->submit($form);
        self::assertResponseStatusCodeSame(303);
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Cette réservation est déjà annulée', $this->page());
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
    }

    public function testCancellingTooLateSaysSo(): void
    {
        $address = $this->bookAndGetAddress();
        // Une seconde après la limite : 15 h à Paris, le 10 mars.
        self::mockTime(new \DateTimeImmutable('2027-03-10 14:00:01', new \DateTimeZone('UTC')));
        $this->client->request('GET', $address);

        $this->client->submitForm('Annuler la réservation');

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Il est trop tard pour annuler', $this->page());
        self::assertNull(self::bookings()[0]['cancelled_at']);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function foreignRequests(): iterable
    {
        yield 'Origin étranger' => [['HTTP_ORIGIN' => 'https://pirate.example']];
        yield 'Origin nul' => [['HTTP_ORIGIN' => 'null']];
        yield 'ni Origin ni Referer' => [[]];
        yield 'Sec-Fetch-Site d’un autre site' => [['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_ORIGIN' => 'http://localhost']];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('foreignRequests')]
    public function testAPostFromAnotherSiteIsRefused(array $headers): void
    {
        $address = $this->bookAndGetAddress();
        // Sans historique, le client n'ajoute pas de Referer.
        $this->client->getHistory()->clear();

        $this->client->request('POST', $address.'/annuler', ['_token' => 'csrf-token'], server: $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Demande refusée', $this->page());
        self::assertNull($this->client->getRequest()->headers->get('Referer'));
        self::assertNull(self::bookings()[0]['cancelled_at']);

        $this->client->getHistory()->clear();
        $this->client->request('POST', '/reserver/double?'.self::STAY, ['reservation' => ['nom' => 'Li Wei', '_token' => 'csrf-token']], server: $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('CSRF', $this->page());
        self::assertNull($this->client->getRequest()->headers->get('Referer'));
        self::assertCount(1, self::bookings());
    }

    public function testAPostFromTheSiteIsAccepted(): void
    {
        $address = $this->bookAndGetAddress();
        $this->client->getHistory()->clear();

        $this->client->request('POST', $address.'/annuler', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseStatusCodeSame(303);
    }
}
