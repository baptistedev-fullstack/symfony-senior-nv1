<?php

namespace App\Tests\Infrastructure\Web;

use App\Tests\Support\InstalledHotel;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class HotelWebTestCase extends WebTestCase
{
    use InstalledHotel;

    protected const STAY = 'arrivee=2027-03-12&depart=2027-03-15&personnes=2';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::installHotel();
    }

    /**
     * Comme une personne : ouvre la page, remplit le nom, envoie.
     */
    protected function book(string $category = 'double', string $name = 'Ada Martin', string $stay = self::STAY): void
    {
        $this->client->request('GET', '/reserver/'.$category.'?'.$stay);
        $this->client->submitForm('Confirmer la réservation', ['reservation[nom]' => $name]);
    }

    /**
     * @return string l'adresse de la réservation créée
     */
    protected function bookAndGetAddress(string $category = 'double', string $name = 'Ada Martin'): string
    {
        $this->book($category, $name);
        self::assertResponseStatusCodeSame(303);
        $address = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#^/reservations/[2-9A-Z]{4}(-[2-9A-Z]{4}){3}$#', $address);

        return $address;
    }

    protected function page(): string
    {
        // Les montants et les dates portent des espaces insécables.
        return str_replace(["\u{00A0}", "\u{202F}"], ' ', $this->client->getCrawler()->filter('body')->text());
    }
}
