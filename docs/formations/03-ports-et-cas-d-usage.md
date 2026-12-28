# 3. Les ports et les cas d'usage

## Un cas d'usage

Un **cas d'usage** est une action que quelqu'un demande à l'application. Chacun est une classe de [src/Application](../../src/Application), avec, en plus du constructeur, une seule méthode publique, `__invoke()`, qui permet de l'appeler comme une fonction.

### Les cas d'usage

| Classe | Ce qu'elle fait |
|---|---|
| [SearchAvailability](../../src/Application/SearchAvailability.php) | Les catégories assez grandes qui ont encore une chambre libre |
| [QuoteStay](../../src/Application/QuoteStay.php) | L'offre pour une catégorie choisie, ou la raison précise d'un refus |
| [BookRoom](../../src/Application/BookRoom.php) | Réserver |
| [ViewBooking](../../src/Application/ViewBooking.php) | Relire une réservation |
| [CancelBooking](../../src/Application/CancelBooking.php) | Annuler |

Un cas d'usage **organise**, il ne décide pas. Même « cette chambre est-elle assez grande ? » est une question posée à [RoomCategory](../../src/Domain/RoomCategory.php). `BookRoom` demande l'heure, les chambres et les réservations. Les règles, elles, sont dans le domaine :

```php
$free = array_diff($this->rooms->numbersIn($category->code), $this->bookings->takenRooms($stay));
foreach ($free as $room) {
    $booking = Booking::confirm($this->references->next(), $room, $category, $stay, $request->guestName, $request->guests, $now);

    try {
        $this->bookings->add($booking);

        return $booking;
    } catch (RoomAlreadyTaken) {
        // Quelqu'un a été plus rapide : on essaie la chambre suivante.
    }
}

throw new NoRoomLeft();
```

### Pourquoi QuoteStay existe

La page « Réserver » doit afficher le prix **avant** l'envoi du formulaire. La recherche le connaît déjà. Mais quand une catégorie manque dans ses résultats, elle ne dit pas pourquoi : inconnue, trop petite, ou complète ? Ces trois cas demandent trois messages différents.

Sans cas d'usage, le contrôleur aurait dû lire le port `Rooms` et comparer lui-même la capacité : une règle du métier serait entrée dans le web. `QuoteStay` s'en charge. Il réutilise `SearchAvailability` pour les dates et les chambres libres, puis nomme le refus :

```php
$category = $this->rooms->category($categoryCode) ?? throw new UnknownCategory();
// La recherche vérifie d'abord les dates et le nombre de personnes.
$available = ($this->search)($arrival, $departure, $guests);
$category->checkCapacityFor($guests);
```

Trois noms désignent ici la même idée : `QuoteStay` est l'action, [AvailableCategory](../../src/Application/AvailableCategory.php) l'objet qu'elle rend, et `offer` le nom de cet objet dans les gabarits et la console.

L'offre affichée ne réserve rien. Entre la lecture de la page et l'envoi, la chambre peut partir : `BookRoom` revérifie tout.

## Un port

Un **port** est une interface que l'application déclare pour demander un service à l'extérieur. L'**adaptateur** est la classe qui le rend.

### Les ports du projet

| Port | Méthodes | L'extérieur | Adaptateur | Dans les tests |
|---|---|---|---|---|
| [Bookings](../../src/Application/Port/Bookings.php) | `add`, `save`, `get`, `takenRooms` | La base | [DoctrineBookings](../../src/Infrastructure/Persistence/DoctrineBookings.php) | [InMemoryBookings](../../tests/Support/Memory/InMemoryBookings.php) |
| [Rooms](../../src/Application/Port/Rooms.php) | `categories`, `category`, `numbersIn` | La base | [DoctrineRooms](../../src/Infrastructure/Persistence/DoctrineRooms.php) | [InMemoryRooms](../../tests/Support/Memory/InMemoryRooms.php) |
| [BookingReferences](../../src/Application/Port/BookingReferences.php) | `next` | Le hasard | [RandomBookingReferences](../../src/Infrastructure/RandomBookingReferences.php) | [SequentialReferences](../../tests/Support/Memory/SequentialReferences.php) |

### À qui appartient un port ?

**À celui qui s'en sert.** `Bookings` est dans `Application`, pas à côté de Doctrine. Ses méthodes parlent la langue du cas d'usage : « les chambres occupées pendant ce séjour », et non « exécute cette requête ». Si l'interface était dans l'infrastructure, l'application devrait la nommer, et la flèche irait vers l'extérieur.

Un port dit aussi ce qui peut mal se passer, avec ses propres mots :

```php
/**
 * @throws RoomAlreadyTaken quand un séjour non annulé occupe déjà la chambre à ces dates
 */
public function add(Booking $booking): void;
```

[RoomAlreadyTaken](../../src/Application/Port/RoomAlreadyTaken.php) est rangée avec le port, et non avec les refus. Ce n'est pas une réponse à la personne : une autre chambre peut convenir. L'adaptateur traduit le code d'erreur de PostgreSQL : le cas d'usage n'a pas à le connaître.

### Une interface seulement quand elle a une raison

La règle du projet : une interface existe s'il y a une **ressource extérieure** ou **deux versions réelles**. Les trois ports remplissent les deux conditions.

## Pas d'interface pour les entrées

Certains livres distinguent les ports de **sortie** (vers la base) et les ports d'**entrée** (depuis le web). Un port d'entrée serait ici une interface `BookRoomInterface`, remplie par `BookRoom`.

Ce projet n'en a pas. Le contrôleur nomme directement [BookRoom](../../src/Application/BookRoom.php) :

- la flèche va déjà vers le centre : il n'y a rien à inverser ;
- il n'y aurait qu'une seule version, donc l'interface répéterait la signature de la classe ;
- la classe est `final readonly` et courte : elle est son propre contrat.

Si une seconde version apparaît un jour, l'interface s'ajoutera à ce moment-là.

## L'horloge, un port déjà écrit

L'heure est une ressource extérieure. Un port `Clock` serait logique, mais il existe déjà : **PSR-20** est une norme de la communauté PHP, avec une interface, `Psr\Clock\ClockInterface`, et une méthode, `now()`. Elle ne vient d'aucun framework. En écrire une autre n'apporterait rien.

- En production, Symfony fournit l'horloge.
- Dans les tests du métier, [FixedClock](../../tests/Support/Memory/FixedClock.php) donne l'heure choisie par le test. Le `MockClock` de Symfony aurait marché, mais il aurait chargé Symfony.

Les cas d'usage lisent l'horloge, et la page d'une réservation aussi, pour savoir si l'annulation est encore permise. Le domaine, lui, ne la connaît pas : il reçoit un instant en argument ([fiche 2](02-le-domaine.md#un-objet-qui-se-protège)).

## Qui relie un port à son adaptateur ?

Symfony, dans [config/services.yaml](../../config/services.yaml). Le choix est écrit à un seul endroit :

```yaml
# Chaque port et l'adaptateur qui le remplit. L'horloge PSR-20 est déjà fournie par Symfony.
App\Application\Port\Bookings: '@App\Infrastructure\Persistence\DoctrineBookings'
App\Application\Port\Rooms: '@App\Infrastructure\Persistence\DoctrineRooms'
App\Application\Port\BookingReferences: '@App\Infrastructure\RandomBookingReferences'
```

Quand une interface n'a qu'une classe dans `src/`, Symfony sait la relier seul. L'écrire montre le choix à la personne qui lit.

Les objets du domaine ne sont pas des services : ils naissent dans le code, au fil des demandes. Le même fichier exclut donc `src/Domain/`.

## À retenir

- Un cas d'usage organise. Le domaine décide.
- Un port appartient à l'application et parle sa langue, erreurs comprises.
- Pas d'interface sans ressource extérieure ni seconde version.
- Une norme comme PSR-20 vaut mieux qu'un port de plus.
