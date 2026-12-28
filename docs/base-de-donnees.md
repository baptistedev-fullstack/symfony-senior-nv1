# La base de données

PostgreSQL 16. Trois tables portent l'hôtel, deux servent à la technique.

```mermaid
erDiagram
    room_category ||--o{ room : "contient"
    room ||..o{ booking : "sans clé étrangère"
    room_category {
        varchar code PK
        varchar name
        int capacity
        int nightly_price_cents
    }
    room {
        int number PK
        varchar category_code FK
    }
    booking {
        varchar reference PK
        int room
        varchar category_code
        date arrival
        date departure
        varchar guest_name
        int guests
        int total_cents
        timestamptz booked_at
        timestamptz cancelled_at "vide si active"
    }
```

## Les tables

### `room_category`

Une catégorie de chambre, décrite par [RoomCategoryRecord](../src/Infrastructure/Persistence/RoomCategoryRecord.php). Le prix par nuit est en centimes entiers ([fiche 2](formations/02-le-domaine.md#largent)).

### `room`

Une chambre et sa catégorie, décrite par [RoomRecord](../src/Infrastructure/Persistence/RoomRecord.php). Le numéro de la porte sert de clé.

### `booking`

Une réservation, décrite par [BookingRecord](../src/Infrastructure/Persistence/BookingRecord.php).

| Colonne | Ce qu'il faut savoir |
|---|---|
| `reference` | Les 16 caractères, sans les tirets que montre l'écran |
| `room`, `category_code` | Copiés au moment de réserver, sans clé étrangère |
| `arrival`, `departure` | Des jours, sans heure |
| `total_cents` | Le prix figé : un nouveau tarif ne le change pas |
| `booked_at`, `cancelled_at` | Des instants, avec leur fuseau. `cancelled_at` est vide tant que la réservation est active |

Une réservation annulée reste dans la table : sa page continue de répondre.

### `cache_items` et `doctrine_migration_versions`

`cache_items` garde les compteurs de la limite d'envois ([cache.yaml](../config/packages/cache.yaml)). Dans la base, ils survivent au remplacement du conteneur. `doctrine_migration_versions` retient les migrations déjà jouées.

## Les chambres de l'hôtel

La commande `app:hotel:install` ([InstallHotelCommand](../src/Infrastructure/Console/InstallHotelCommand.php)) remplit les deux premières tables. Relancée, elle ajoute seulement ce qui manque et ne touche pas à un tarif modifié.

| Code | Nom | Personnes | Prix par nuit | Chambres |
|---|---|---|---|---|
| `simple` | Simple | 1 | 80 € | 1 à 4 |
| `double` | Double | 2 | 120 € | 11 à 16 |
| `familiale` | Familiale | 4 | 180 € | 21 à 23 |
| `suite` | Suite | 2 | 320 € | 31 |

Il n'y a qu'une suite : c'est elle que les tests de la course se disputent.

## La contrainte `booking_no_overlap`

Elle interdit deux séjours actifs qui se croisent dans une même chambre. Elle est écrite à la main dans la [première migration](../src/Migrations/Version20261227231325.php), car Doctrine ne connaît pas `EXCLUDE`. La [fiche 8](formations/08-la-derniere-chambre.md#la-contrainte--la-base-dit-non) l'explique mot par mot.

### Le piège des migrations

Une contrainte `EXCLUDE` s'appuie sur un **index**, une structure que la base tient à jour pour chercher vite. Doctrine voit cet index dans la base, sans le trouver dans les entités. Chaque migration générée contiendrait donc une ligne pour le supprimer :

```sql
-- Exemple : la ligne que Doctrine générerait.
DROP INDEX booking_no_overlap
```

PostgreSQL la refuse (erreur `2BP01`), car la contrainte a besoin de cet index. La protection reste, mais **la migration échoue**, et la mise à jour du site avec elle. `doctrine:schema:validate` signalerait aussi un écart à chaque fois.

`BookingRecord` déclare donc un index du même nom :

```php
#[ORM\Index(name: 'booking_no_overlap', columns: ['room'], options: ['where' => '(cancelled_at IS NULL)'])]
```

Doctrine le croit alors à sa place et n'y touche plus. Deux conséquences :

- **ne créez jamais les tables avec `doctrine:schema:create`** : vous auriez un index ordinaire, sans protection. Passez par les migrations ;
- [SchemaTest](../tests/Infrastructure/SchemaTest.php) demande à PostgreSQL lui-même si la contrainte existe.

## Pourquoi pas de clé étrangère vers la chambre

Une **clé étrangère** oblige une valeur à exister dans une autre table. `room` en a une vers `room_category`. `booking.room` n'en a pas.

- **À l'écriture, le contrôle existe déjà.** [DoctrineBookings](../src/Infrastructure/Persistence/DoctrineBookings.php) verrouille la ligne de la chambre avant d'écrire. Si elle n'existe pas, il s'arrête.
- **Rien ne supprime de chambre.** L'application n'a aucune action pour cela.

**Le coût** : une personne qui supprimerait une chambre à la main, en SQL, laisserait des réservations sans chambre, et la base ne dirait rien. Si l'hôtel devait un jour gérer ses chambres depuis le site, il faudrait ajouter cette clé.

## Les migrations

| Fichier | Ce qu'il fait |
|---|---|
| [Version20261227231325](../src/Migrations/Version20261227231325.php) | Les trois tables de l'hôtel et la contrainte |
| [Version20261227233355](../src/Migrations/Version20261227233355.php) | La table du cache |

Elles sont dans `src/Migrations/`, réglé par [doctrine_migrations.yaml](../config/packages/doctrine_migrations.yaml). Le fichier [deptrac.yaml](../deptrac.yaml) les range dans la couche `Infrastructure`.

En production, le service `migrate` les joue avant le site ([docker.md](docker.md#la-production)). `composer test:base` les joue sur la base de test, puis compare le résultat aux entités.

## Regarder dans la base

Avec le projet de développement :

```bash
docker compose exec database psql -U app -d app -c '\d booking'
```

La fin de la réponse montre la contrainte :

```text
"booking_no_overlap" EXCLUDE USING gist (room WITH =, daterange(arrival, departure, '[)'::text) WITH &&) WHERE (cancelled_at IS NULL)
```

La base de développement s'appelle `app`, celle des tests `app_test`.
