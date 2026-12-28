# 2. Le domaine

Le **domaine** est le code qui porte les règles de l'hôtel. Il est dans [src/Domain](../../src/Domain) et n'utilise que PHP.

## Un objet valeur

Un **objet valeur** est défini par ce qu'il contient, et non par une identité. Deux billets de dix euros se valent. Deux réservations du même jour, non : chacune a sa référence.

| Classe | Ce qu'elle représente | Objet valeur ? |
|---|---|---|
| [Stay](../../src/Domain/Stay.php) | Une arrivée et un départ | Oui |
| [Money](../../src/Domain/Money.php) | Un montant | Oui |
| [RoomCategory](../../src/Domain/RoomCategory.php) | Une catégorie : capacité, prix par nuit | Oui, ici : on la lit sans jamais la modifier |
| [Booking](../../src/Domain/Booking.php) | Une réservation, qui peut être annulée | Non : elle a une référence et elle change |

Les trois premières classes sont `readonly` : une fois l'objet créé, rien ne change. On peut donc le partager sans crainte.

**L'intérêt : une valeur fausse est refusée dès sa création.** Le constructeur de `Stay` refuse un départ qui ne suit pas l'arrivée. Une méthode qui reçoit un `Stay` n'a donc rien à revérifier. Avec deux dates séparées, chaque méthode devrait se méfier.

Cela ne vaut que pour les règles écrites. `RoomCategory` accepterait une capacité négative : ses valeurs viennent de l'installation de l'hôtel, pas d'une saisie, et rien ne les contrôle. Si l'hôtel devenait modifiable depuis le site, ce serait la première règle à ajouter.

Le séjour sait aussi répondre à des questions :

```php
public function overlaps(self $other): bool
{
    return $this->arrival < $other->departure && $other->arrival < $this->departure;
}
```

Les deux `<` stricts portent une règle : le jour du départ est libre pour une autre arrivée.

### Une règle écrite trois fois

**Le site n'appelle jamais `overlaps()`.** Seuls les tests et la version en mémoire s'en servent. En production, la même règle est réécrite deux fois, dans la langue de la base :

| Où | Rôle |
|---|---|
| `Stay::overlaps()` | Dit la règle en PHP. Sert de référence aux tests |
| La requête de `takenRooms()`, dans [DoctrineBookings](../../src/Infrastructure/Persistence/DoctrineBookings.php) | Trouve les chambres occupées |
| La contrainte `EXCLUDE`, dans la [migration](../../src/Migrations/Version20261227231325.php) | Refuse un chevauchement, même entre deux demandes simultanées |

Pourquoi ne pas appeler `overlaps()` partout ? Il faudrait charger toutes les réservations en PHP pour en garder quelques-unes : la base sait filtrer avant d'envoyer. Et même ainsi, deux demandes simultanées pourraient lire « libre » ensemble. Seule la base voit les deux.

Le coût : changer la règle demande de changer les trois écritures. Un test surveille leur accord, `testEveryWritingOfTheOverlapRuleAgrees` de [BookingsContract](../../tests/Contract/BookingsContract.php). Il place un séjour de neuf façons par rapport à une réservation : avant, après, à cheval, dedans, autour, jour du départ compris. Les trois écritures doivent donner la même réponse.

## Les refus

Quand une règle dit non, le métier lève une exception qui porte le nom de la règle. Voici celles d'un séjour demandé, dans `Stay` :

```php
if ($stay->nights() > self::MAX_NIGHTS) {
    throw new StayTooLong();
}
if ($stay->arrival < $today) {
    throw new ArrivalInPast();
}
if ($stay->arrival > $today->modify('+1 year')) {
    throw new ArrivalTooFar();
}
```

Toutes ces classes étendent [Refusal](../../src/Domain/Refusal/Refusal.php). **Aucune n'a de message.** Le métier dit *quelle* règle refuse ; la façon de l'expliquer, en français et à l'écran, est un travail de l'infrastructure ([fiche 5](05-web-et-console.md#la-liste-des-refus)).

Un refus n'est pas un bug. `Money` lève `InvalidArgumentException` pour un montant négatif : aucune saisie ne devrait y mener, donc c'est une erreur du programme.

## Créer ou relire

Le constructeur de `Booking` est privé. Il y a deux façons d'obtenir une réservation :

| Méthode | Quand | Ce qu'elle vérifie |
|---|---|---|
| `confirm()` | Une personne réserve | La capacité et le nom. Elle calcule et fige le prix |
| `restore()` | On relit une réservation enregistrée | Aucune règle de création |

Pourquoi deux ? Une réservation faite l'an dernier a une arrivée passée. Si la relecture appliquait les règles d'une demande, elle serait refusée, et l'hôtel ne pourrait plus la lire. De même, si le tarif change, la relecture doit garder l'ancien total et non le recalculer.

`Stay` suit la même idée, avec `request()` et `restore()`. Une seule règle vaut dans les deux cas, dans le constructeur : le départ suit l'arrivée. Sans elle, l'objet n'aurait aucun sens.

Le test `testRestoreKeepsTheStoredValuesWithoutApplyingTheRulesAgain` de [BookingTest](../../tests/Domain/BookingTest.php) le prouve.

## Un objet qui se protège

Une réservation change d'une seule façon : elle s'annule. `cancelledAt` se lit partout, mais ne s'écrit que dans la classe :

```php
public private(set) ?\DateTimeImmutable $cancelledAt,
```

`public private(set)` existe depuis PHP 8.4. Il évite d'écrire un accesseur (`getCancelledAt()`) pour chaque propriété. Pour annuler une réservation, le reste du code passe donc par `cancel()`, et ses règles :

```php
public function cancel(\DateTimeImmutable $now): void
{
    if ($this->isCancelled()) {
        throw new AlreadyCancelled();
    }

    if ($this->isTooLateToCancel($now)) {
        throw new CancellationTooLate();
    }

    $this->cancelledAt = self::instant($now);
}
```

La page de la réservation pose la même question, `isTooLateToCancel()`, pour montrer le bouton ou non. La limite n'est donc comparée qu'à un seul endroit.

L'heure arrive **en argument**. Le métier ne la demande pas à l'ordinateur : sinon, un test sur « trop tard » devrait attendre le bon jour.

## Le temps

Trois pièges, et la réponse du projet.

**1. Un jour n'est pas un instant.** « Le 12 mars » n'a pas d'heure. `Stay` garde donc des jours, à minuit UTC. Le nombre de nuits reste juste quand on change d'heure pendant le séjour, car UTC n'a pas d'heure d'été.

**2. « Aujourd'hui » dépend du lieu.** Le 14 juin à 22 h 30 UTC, il est déjà 0 h 30 le 15 à Paris. Une arrivée le 14 est donc dans le passé, même si le serveur vit encore le 14. [HotelTime](../../src/Domain/HotelTime.php) donne le jour de l'hôtel :

```php
public static function today(\DateTimeImmutable $now): \DateTimeImmutable
{
    return $now->setTimezone(new \DateTimeZone(self::TIMEZONE))->setTime(0, 0);
}
```

**3. Deux jours ne font pas toujours 48 heures.** L'annulation est permise jusqu'à 15 h, heure de Paris, deux jours avant l'arrivée. Pour une arrivée le 29 mars 2027, la limite est le 27 mars à 15 h. Or Paris avance ses horloges dans la nuit du 27 au 28. Partir du 29 à 15 h et retirer 48 heures donnerait donc le 27 à 14 h : une heure trop tôt. Le code recule plutôt de deux jours, puis pose l'heure :

```php
// L'heure est posée dans le fuseau de l'hôtel : retirer 48 heures serait faux au changement d'heure.
return self::instant(HotelTime::on($this->stay->arrival->modify('-2 days'), 15));
```

## L'argent

[Money](../../src/Domain/Money.php) garde des **centimes entiers**. Un nombre à virgule n'est pas exact en informatique : en PHP, `0.1 + 0.2 === 0.3` est faux. Un entier, lui, ne s'arrondit pas.

Le prix se calcule à un seul endroit, [RoomCategory](../../src/Domain/RoomCategory.php) :

```php
public function priceFor(Stay $stay): Money
{
    return $this->nightlyPrice->times($stay->nights());
}
```

La recherche et la réservation l'utilisent toutes les deux : le prix affiché et le prix payé suivent la même règle.

## Le nom, un exemple de vraie règle

« Un nom de 2 à 100 caractères » paraît simple. [Booking](../../src/Domain/Booking.php) refuse aussi les caractères invisibles et ceux qui inversent le sens d'écriture : ils tromperaient la personne à l'accueil. Il en garde deux, utiles à certaines écritures. Les cas sont listés dans [BookingTest](../../tests/Domain/BookingTest.php).

## À retenir

- Un objet valeur vérifie ses règles à sa création : ensuite, on peut lui faire confiance.
- Un refus porte le nom de la règle, sans message.
- Créer applique les règles. Relire ne les rejoue pas.
- L'heure se reçoit en argument, un jour n'est pas un instant, l'argent est un entier.
