<?php

namespace App\Tests\Infrastructure\Web;

use PHPUnit\Framework\Attributes\DataProvider;

final class SearchPageTest extends HotelWebTestCase
{
    public function testTheEmptyPageOnlyShowsTheForm(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('label[for="arrivee"]');
        self::assertSelectorExists('input#personnes[value="1"]');
        self::assertSelectorNotExists('table');
        self::assertSelectorNotExists('script');
        self::assertSame(['arrivee', 'depart', 'personnes'], $this->client->getCrawler()->filter('main input')->extract(['name']));
        self::assertFalse($this->client->getResponse()->headers->has('Set-Cookie'), 'Ni session ni cookie.');
    }

    public function testASearchListsTheFreeCategoriesWithTheirTotal(): void
    {
        $this->client->request('GET', '/?'.self::STAY);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Double 2 pers. 3 nuits 360,00 €', $this->page());
        self::assertStringContainsString('Familiale 4 pers. 3 nuits 540,00 €', $this->page());
        self::assertStringNotContainsString('Simple', $this->page(), 'Trop petite pour deux.');

        $this->client->clickLink('Réserver');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('360,00 €', $this->page());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badSearches(): iterable
    {
        $tail = '&depart=2027-03-15&personnes=2';
        yield 'arrivée abc' => ['arrivee=abc'.$tail, 'Date d’arrivée invalide'];
        yield '30 février' => ['arrivee=2027-02-30'.$tail, 'Date d’arrivée invalide'];
        yield 'tableau' => ['arrivee[]='.$tail, 'Date d’arrivée invalide'];
        yield 'octet nul' => ['arrivee=%00'.$tail, 'Date d’arrivée invalide'];
        yield 'date suivie de lettres' => ['arrivee=2027-03-12abc'.$tail, 'Date d’arrivée invalide'];
        yield 'jour avec une lettre' => ['arrivee=2027-03-1x2'.$tail, 'Date d’arrivée invalide'];
        yield 'date avec une heure' => ['arrivee=2027-03-12%2023:00'.$tail, 'Date d’arrivée invalide'];
        yield 'date avec une suite' => ['arrivee=2027-03-12/05/01'.$tail, 'Date d’arrivée invalide'];
        yield 'date sans zéros' => ['arrivee=2027-3-12'.$tail, 'Date d’arrivée invalide'];
        yield 'date entre espaces' => ['arrivee=%202027-03-12'.$tail, 'Date d’arrivée invalide'];
        yield 'départ suivi de lettres' => ['arrivee=2027-03-12&depart=2027-03-15abc&personnes=2', 'Date de départ invalide'];
        yield 'personnes suivies de lettres' => ['arrivee=2027-03-12&depart=2027-03-15&personnes=2abc', 'Nombre de personnes invalide'];
        yield 'UTF-8 invalide' => ['arrivee=%FF%FE'.$tail, 'Date d’arrivée invalide'];
        yield 'année démesurée' => ['arrivee=999999999-01-01'.$tail, 'Date d’arrivée invalide'];
        yield 'arrivée absente' => ['depart=2027-03-15&personnes=2', 'Indiquez la date d’arrivée'];
        yield 'personnes -1' => ['arrivee=2027-03-12&depart=2027-03-15&personnes=-1', 'Indiquez au moins une personne'];
        yield 'personnes x' => ['arrivee=2027-03-12&depart=2027-03-15&personnes=x', 'Nombre de personnes invalide'];
        yield 'personnes 2.5' => ['arrivee=2027-03-12&depart=2027-03-15&personnes=2.5', 'Nombre de personnes invalide'];
        yield 'personnes démesurées' => ['arrivee=2027-03-12&depart=2027-03-15&personnes=99999999999999999999', 'Nombre de personnes invalide'];
        yield 'personnes en tableau' => ['arrivee=2027-03-12&depart=2027-03-15&personnes[a]=1', 'Nombre de personnes invalide'];
        yield 'personnes octet nul' => ['arrivee=2027-03-12&depart=2027-03-15&personnes=%00', 'Indiquez le nombre de personnes'];
        yield 'départ avant arrivée' => ['arrivee=2027-03-15&depart=2027-03-12&personnes=2', 'Le départ doit être après l’arrivée'];
        yield 'arrivée passée' => ['arrivee=2027-02-28&depart=2027-03-02&personnes=2', 'L’arrivée ne peut pas être dans le passé'];
        yield 'trop long' => ['arrivee=2027-03-12&depart=2027-05-12&personnes=2', 'Un séjour compte 30 nuits au plus'];
        yield 'trop loin' => ['arrivee=2029-03-12&depart=2029-03-15&personnes=2', 'L’arrivée doit être dans un an au plus tard'];
    }

    #[DataProvider('badSearches')]
    public function testABadSearchExplainsItself(string $query, string $expectedMessage): void
    {
        $this->client->request('GET', '/?'.$query);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString($expectedMessage, $this->page());
        self::assertSelectorNotExists('table');
    }

    /**
     * Des noms que le générateur d'adresses de Symfony comprend à sa façon.
     *
     * @return iterable<string, array{string}>
     */
    public static function reservedParameters(): iterable
    {
        yield '_query texte' => ['_query=x'];
        yield '_query tableau' => ['_query[personnes]=4'];
        yield '_fragment' => ['_fragment[]=x'];
        yield '_locale' => ['_locale[]=x'];
        yield 'category' => ['category[]=x'];
        yield 'paramètre inconnu' => ['utm_source=x'];
    }

    #[DataProvider('reservedParameters')]
    public function testAnAddedParameterNeverReachesTheLinks(string $added): void
    {
        $this->client->request('GET', '/?'.self::STAY.'&'.$added);

        self::assertResponseIsSuccessful();
        self::assertSame('/reserver/double?'.self::STAY, $this->client->getCrawler()->selectLink('Réserver')->first()->attr('href'));
    }

    public function testTheTableKeepsItsStructureOnASmallScreen(): void
    {
        $this->client->request('GET', '/?'.self::STAY);

        // Sur petit écran, la feuille de style change « display » : les rôles explicites gardent le tableau.
        foreach (['table[role="table"]', 'thead[role="rowgroup"]', 'tbody[role="rowgroup"] tr[role="row"] th[role="rowheader"]', 'th[role="columnheader"]', 'td[role="cell"]'] as $selector) {
            self::assertSelectorExists($selector);
        }
        self::assertSelectorNotExists('tr:not([role]), th:not([role]), td:not([role])');
    }

    public function testAnErrorIsTiedToItsFieldAndTheInputIsKept(): void
    {
        $this->client->request('GET', '/?arrivee=2027-03-15&depart=2027-03-12&personnes=2');

        self::assertSelectorExists('input#depart[aria-describedby="depart_error1"][aria-invalid="true"][value="2027-03-12"]');
        self::assertSelectorTextContains('#depart_error1', 'Le départ doit être après l’arrivée');
        self::assertSelectorExists('input#arrivee[value="2027-03-15"]');
    }
}
