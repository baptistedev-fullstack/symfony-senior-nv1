# 1. Pourquoi isoler le métier

## Le besoin

« Un séjour dure 30 nuits au plus. » Cette règle est celle de l'hôtel. Elle existait avant le site, et elle resterait vraie si le site changeait de framework.

Dans une application Symfony habituelle, une telle règle peut se trouver dans un contrôleur, un formulaire, une entité Doctrine ou une requête. Pour la relire, il faut savoir où chercher. Pour la tester, il faut souvent démarrer le framework et une base.

L'**architecture hexagonale** répond à ce problème. Alistair Cockburn l'a décrite sous le nom de [« Ports and Adapters »](https://alistair.cockburn.us/hexagonal-architecture) (« ports et adaptateurs »). L'idée tient en une phrase : **le métier est au centre et ne connaît pas ce qui l'entoure**. L'hexagone n'est qu'un dessin : le nombre de côtés n'a pas de sens.

## Les trois couches

| Couche | Ce qu'elle contient | Un exemple |
|---|---|---|
| [src/Domain](../../src/Domain) | Les règles de l'hôtel | [Stay](../../src/Domain/Stay.php) : un séjour, et ce qui le rend valable |
| [src/Application](../../src/Application) | Les actions possibles, et ce dont elles ont besoin | [CancelBooking](../../src/Application/CancelBooking.php) : trouver, annuler, enregistrer |
| [src/Infrastructure](../../src/Infrastructure) | Tout ce qui touche à une technique : web, console, base | [DoctrineBookings](../../src/Infrastructure/Persistence/DoctrineBookings.php) : écrit dans PostgreSQL |

Voici un cas d'usage entier, tiré de `src/Application/CancelBooking.php`. Il se lit comme une phrase, et rien n'y parle de SQL ni de HTTP :

```php
public function __invoke(string $reference): Booking
{
    $booking = $this->bookings->get($reference) ?? throw new BookingNotFound();
    $booking->cancel($this->clock->now());
    $this->bookings->save($booking);

    return $booking;
}
```

## Le sens des flèches

Une classe **dépend** d'une autre quand elle la nomme. La règle de toute l'architecture : **les flèches vont vers le centre**.

```text
Infrastructure ──> Application ──> Domain
```

- `Domain` ne nomme que PHP et lui-même.
- `Application` nomme `Domain`, et une seule interface extérieure, l'horloge standard ([fiche 3](03-ports-et-cas-d-usage.md#lhorloge-un-port-déjà-écrit)).
- `Infrastructure` peut tout nommer.

Une question se pose aussitôt. Pour enregistrer une réservation, l'application a besoin de la base, qui est dehors. La flèche irait vers l'extérieur. La solution est l'**inversion de dépendance** : l'application déclare une interface, `Bookings`, qui dit ce qu'il lui faut. L'infrastructure écrit une classe qui la remplit.

```text
À l'exécution :      BookRoom ──appelle──> DoctrineBookings
Dans le code :       BookRoom ──nomme──> Bookings <──nomme── DoctrineBookings
```

L'appel va vers l'extérieur, mais la dépendance va vers le centre. C'est tout le mécanisme, et la [fiche 3](03-ports-et-cas-d-usage.md) le détaille.

## Ce qu'on gagne

| Gain | Dans ce projet |
|---|---|
| Des règles faciles à trouver | Les règles sur les dates du séjour sont dans [Stay](../../src/Domain/Stay.php) |
| Des tests très rapides | Les tests du métier et des cas d'usage tournent en moins d'un dixième de seconde, sans base (mesuré, démarrage du conteneur non compté) |
| Plusieurs entrées sans copier | Le web et la console appellent [BookRoom](../../src/Application/BookRoom.php) ; [SameResultTest](../../tests/Infrastructure/SameResultTest.php) compare leurs résultats |
| Une technique remplaçable | [InMemoryBookings](../../tests/Support/Memory/InMemoryBookings.php) remplace PostgreSQL dans les tests, sans toucher au métier |

Le dernier gain est souvent mal vendu. Changer de base de données n'est pas prévu ici. Ce qui sert tous les jours, c'est de pouvoir **la remplacer dans un test**.

## Ce qu'on paie

- **Plus de fichiers.** Une réservation existe en deux classes, [Booking](../../src/Domain/Booking.php) et [BookingRecord](../../src/Infrastructure/Persistence/BookingRecord.php), et un traducteur les relie.
- **Des erreurs nouvelles.** Un champ oublié par le traducteur peut être perdu en silence. Il faut des tests exprès ([fiche 4](04-entites-separees.md#le-champ-oublié)).
- **Moins d'aide du framework.** Pas d'entité reliée à un formulaire, ni de contrainte de validation posée sur le métier.
- **Un apprentissage.** Une personne qui arrive dans l'équipe doit comprendre le rangement avant d'être utile.

Ce prix se justifie quand les règles sont nombreuses et vivent longtemps. Pour cet hôtel, une application classique suffirait. La [fiche 9](09-defendre-ce-choix.md#quand-sen-passer) en discute.

## Les bons noms ne suffisent pas

Trois dossiers bien nommés ne font pas une architecture hexagonale. Deux erreurs courantes :

- les règles restent dans les contrôleurs, et `Domain` ne contient que des objets vides ;
- chaque classe reçoit une interface « au cas où », sans raison à donner.

Contre la première, regardez ce que le [contrôleur](../../src/Infrastructure/Web/BookingController.php) ne fait pas : ni calcul de prix, ni comparaison de dates. Contre la seconde, comptez les ports du projet : il y en a trois, et chacun touche une ressource extérieure.

## À retenir

- Le métier au centre, la technique autour, les flèches vers le centre.
- L'inversion de dépendance permet d'appeler l'extérieur sans le nommer.
- On gagne des règles lisibles et testables. On paie en fichiers et en traduction.
- Un rangement que rien ne vérifie se perd : voir la [fiche 6](06-regles-de-dependance.md).
