# 4. Des entités séparées

## Le besoin

Une **entité** Doctrine est une classe reliée à une table. D'habitude, elle porte aussi les règles. Ici, une réservation existe en deux classes :

| | [Booking](../../src/Domain/Booking.php) | [BookingRecord](../../src/Infrastructure/Persistence/BookingRecord.php) |
|---|---|---|
| Couche | Domain | Infrastructure |
| Rôle | Appliquer les règles | Décrire une ligne de table |
| Propriétés | En lecture seule, sauf l'annulation | Publiques, modifiables |
| Dates du séjour | Un objet `Stay` | Deux colonnes, `arrival` et `departure` |
| Prix | Un objet `Money` | Un entier, `totalCents` |
| Connaît Doctrine | Non | Oui, par ses attributs |

`BookingRecord` n'a aucune méthode, et c'est voulu : **une seule des deux classes décide**.

```php
#[ORM\Column]
public int $guests;

#[ORM\Column]
public int $totalCents;

// Avec fuseau : l'instant relu ne dépend pas du fuseau réglé dans PHP.
#[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
public \DateTimeImmutable $bookedAt;
```

Ce que cela permet : le domaine a la forme qui convient aux règles, et la table celle qui convient à la base. Aucune ne contraint l'autre.

## Le traducteur

[BookingTranslator](../../src/Infrastructure/Persistence/BookingTranslator.php) est le seul passage entre les deux. Une méthode par sens :

```php
public function toDomain(BookingRecord $record): Booking
{
    return Booking::restore(
        $record->reference,
        $record->room,
        $record->categoryCode,
        Stay::restore($record->arrival, $record->departure),
        $record->guestName,
        $record->guests,
        Money::ofCents($record->totalCents),
        $record->bookedAt,
        $record->cancelledAt,
    );
}
```

Il appelle `restore()`, et non `confirm()` : on relit, on ne crée pas ([fiche 2](02-le-domaine.md#créer-ou-relire)). Dans l'autre sens, `copy()` recopie chaque champ dans la ligne.

Les catégories sont plus simples : elles se lisent sans jamais être modifiées par le métier. [DoctrineRooms](../../src/Infrastructure/Persistence/DoctrineRooms.php) les traduit en une ligne, sans classe à part.

## L'adaptateur

[DoctrineBookings](../../src/Infrastructure/Persistence/DoctrineBookings.php) remplit le port `Bookings`. Enregistrer un changement montre bien les deux mondes :

```php
public function save(Booking $booking): void
{
    $manager = $this->manager();
    $record = $manager->find(BookingRecord::class, $booking->reference)
        ?? throw new \LogicException('Seule une réservation déjà ajoutée peut être enregistrée.');

    $this->translator->copy($booking, $record);
    $manager->flush();
}
```

**Une conséquence utile.** D'habitude, Doctrine surveille les entités qu'il a lues : modifier l'objet, puis appeler `flush()` n'importe où, suffit à l'enregistrer. Ici, le `Booking` rendu par `get()` n'est pas surveillé. Rien ne change en base sans `save()`. Le contrat du port le promet, et `testChangingAReturnedBookingChangesNothingUntilSaved` le vérifie dans [BookingsContract](../../tests/Contract/BookingsContract.php).

## Le champ oublié

C'est le risque propre à cette approche. Vous ajoutez une propriété à `Booking`, vous oubliez une ligne dans le traducteur. Si la colonne est obligatoire, PostgreSQL refuse la ligne. Si elle peut être vide, comme `cancelledAt`, **la valeur est perdue sans erreur**.

Trois protections, qui n'attrapent pas la même chose :

| Protection | L'oubli qu'elle voit |
|---|---|
| Le contrat : une réservation relue est égale à celle enregistrée | Un champ perdu entre l'écriture et la lecture |
| `testEveryRecordPropertyIsTranslated` | Une colonne ajoutée à `BookingRecord`, mais oubliée par le traducteur |
| `testEveryBookingPropertyIsTranslated` | Une propriété ajoutée à `Booking` avec une valeur par défaut, mais sans colonne |

Les deux derniers sont dans [BookingTranslatorTest](../../tests/Infrastructure/BookingTranslatorTest.php). Ils lisent la liste des propriétés dans la classe elle-même : l'oubli d'une propriété neuve est vu sans toucher au test. Une fois le champ traduit, il faut encore lui donner deux valeurs différentes dans les données du test : il échoue jusque-là.

**Essayez.** Retirez cette ligne de `BookingTranslator` :

```php
$record->cancelledAt = $booking->cancelledAt;
```

Puis lancez les tests qui la concernent. Ils ont besoin de la base de test : si vous ne l'avez jamais créée, lancez d'abord `docker compose run --rm app composer test:base`.

```bash
docker compose run --rm app vendor/bin/phpunit --filter 'BookingTranslator|DoctrineBookings'
```

Plusieurs échouent, dont `testABookingComesBackIdentical` :

```text
Failed asserting that two objects are equal.
-    'cancelledAt' => DateTimeImmutable Object ()
+    'cancelledAt' => null
```

Remettez le fichier en place : `git restore src/Infrastructure/Persistence/BookingTranslator.php`.

## Trouver les entités hors de `src/Entity`

Doctrine cherche d'habitude les entités dans `src/Entity`. Les nôtres sont dans `src/Infrastructure/Persistence`. DoctrineBundle sait les y trouver, avec Symfony 8.2 et ORM 3.6 au moins. Le réglage est dans [doctrine.yaml](../../config/packages/doctrine.yaml) :

```yaml
# Les entités sont hors de src/Entity, dans Infrastructure/Persistence : Doctrine les trouve à leurs attributs.
auto_discover_entities: true
```

Elle utilise les classes que Symfony a déjà parcourues dans `src/` et garde celles qui ont l'attribut d'une entité. Il n'y a donc pas de section `mappings` à écrire, avec un dossier et un préfixe d'espace de noms.

**Cette ligne n'est pas indispensable ici.** Quand ni `mappings` ni `auto_mapping` n'est réglé, DoctrineBundle active la recherche de lui-même. Ligne retirée, les trois entités sont encore trouvées (essayé). Elle apporte deux choses :

- le choix se voit, au lieu de dépendre d'un comportement par défaut ;
- si une condition manque, DoctrineBundle s'arrête avec un message qui la nomme (lu dans son code). Sans la ligne, il renoncerait à la recherche sans le dire.

Le dossier peut donc suivre l'architecture, et non l'inverse.

## À retenir

- Deux classes : l'une décide, l'autre range.
- Un seul endroit traduit, dans les deux sens.
- L'objet rendu est détaché : rien n'est enregistré sans `save()`.
- Le champ oublié est le vrai risque. Un test le cherche dans la liste des propriétés.
