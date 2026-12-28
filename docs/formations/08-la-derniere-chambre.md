# 8. La dernière chambre

Il reste une chambre. Deux personnes cliquent sur « Confirmer la réservation » au même instant. Une seule doit l'obtenir, et l'autre doit recevoir une réponse claire.

## Pourquoi vérifier ne suffit pas

[BookRoom](../../src/Application/BookRoom.php) lit les chambres occupées, choisit une chambre libre, puis enregistre. Entre la lecture et l'écriture, un instant passe :

```text
Ada    lit « 31 est libre »                     écrit
Li             lit « 31 est libre »                     écrit
```

Les deux ont lu vrai, et les deux écrivent. Cette situation s'appelle une **course** (*race condition*). Une vérification de plus en PHP ne l'empêche pas : les deux demandes sont traitées en parallèle, sans se voir. Il faut un arbitre commun. Ici, c'est la base, que toutes les demandes partagent.

## La contrainte : la base dit non

PostgreSQL sait refuser une ligne qui en **chevauche** une autre. Une contrainte `UNIQUE` ne suffirait pas : elle compare des valeurs égales, et non des périodes qui se croisent. Il faut une contrainte `EXCLUDE`, posée par la [migration](../../src/Migrations/Version20261227231325.php) :

```sql
ALTER TABLE booking ADD CONSTRAINT booking_no_overlap EXCLUDE USING gist (room WITH =, daterange(arrival, departure, '[)') WITH &&) WHERE (cancelled_at IS NULL)
```

Elle se lit ainsi : « deux lignes ne peuvent pas avoir la même chambre (`=`) et des dates qui se croisent (`&&`), sauf si elles sont annulées ».

- `'[)'` compte le jour d'arrivée, mais pas celui du départ.
- `WHERE (cancelled_at IS NULL)` ignore les annulations : la chambre redevient libre.
- L'extension `btree_gist` permet de mêler les deux comparaisons dans un même index.

**Tant que cette contrainte est en place, PostgreSQL refuse une double réservation**, quel que soit le programme qui écrit. C'est elle, la garantie. Tout ce qui suit sert à répondre proprement.

## Le problème suivant : l'interblocage

Avant d'écrire ce projet, la contrainte a été essayée seule, avec 50 demandes simultanées. Les quatre courses sans verrou se disputaient une chambre. Avec le verrou, huit se disputaient une chambre, et quatre en avaient trois de libres :

| | Contrainte seule | Contrainte et verrou |
|---|---|---|
| Courses correctes | 2 sur 4 | 12 sur 12 |
| Doubles réservations | 0 | 0 |
| Erreurs dans une course ratée | 49 erreurs 500 | aucune |
| Attente la plus longue | jusqu'à 48 s | 132 ms, et 395 ms au premier passage après un redémarrage |

Aucune double réservation, mais une course sur deux finissait en **interblocage** (*deadlock*) : chacun attend l'autre, et personne n'avance.

La cause est décrite dans [le code source de PostgreSQL](https://github.com/postgres/postgres/blob/REL_16_STABLE/src/backend/executor/execIndexing.c). Pour une contrainte `EXCLUDE`, il écrit d'abord la ligne, puis cherche les conflits. Deux demandes écrivent donc toutes les deux, se trouvent l'une l'autre, et chacune attend que l'autre finisse. PostgreSQL le remarque et arrête l'une d'elles, avec l'erreur `40P01`.

## Le verrou : une demande à la fois

Pour qu'elles ne s'attendent plus en rond, les demandes font la queue **avant** d'écrire. [DoctrineBookings](../../src/Infrastructure/Persistence/DoctrineBookings.php) verrouille la ligne de la chambre :

```php
$locked = $manager->getConnection()->fetchOne('SELECT number FROM room WHERE number = ? FOR UPDATE', [$room]);
```

`FOR UPDATE` veut dire « je réserve cette ligne jusqu'à la fin de ma transaction ». La demande suivante, pour la même chambre, attend ici. Une **transaction** est une suite d'ordres que la base applique en entier ou pas du tout. Le verrou et l'écriture sont dans la même :

```php
$this->manager()->wrapInTransaction(function (EntityManagerInterface $manager) use ($booking, $record): void {
    $this->lockRoom($manager, $booking->room);
    $manager->persist($record);
});
```

Deux personnes qui veulent deux chambres différentes ne s'attendent pas : chaque chambre a son verrou.

**Alors, à quoi sert encore la contrainte ?** Le verrou fait attendre, il ne vérifie rien. Quand la deuxième demande passe, c'est la contrainte qui la refuse. Et elle protège aussi d'un autre programme qui écrirait dans la table sans prendre le verrou.

## Traduire le refus

PostgreSQL répond avec le code `23P01`. L'adaptateur le transforme en `RoomAlreadyTaken`, une erreur du port :

```php
} catch (DriverException $error) {
    if (self::EXCLUSION_VIOLATION !== $error->getSQLState()) {
        throw $error;
    }

    // Doctrine a fermé son EntityManager : il en faut un neuf pour essayer une autre chambre.
    $this->registry->resetManager();

    throw new RoomAlreadyTaken(previous: $error);
}
```

Deux points à remarquer :

- toute autre erreur est relancée telle quelle : une base arrêtée n'est pas une chambre prise ;
- après une erreur pendant l'écriture, Doctrine ferme son `EntityManager`, l'objet qui parle à la base. Sans `resetManager()`, l'essai suivant échouerait.

`BookRoom` essaie alors la chambre libre suivante. Quand il n'y en a plus, la réponse est `NoRoomLeft`, avec le statut 409.

## Prouver qu'une course a eu lieu

C'est la partie la plus délicate. Un test de concurrence peut réussir **parce que rien ne s'est croisé** : si la première demande finit avant que la deuxième commence, tout va bien, même avec un code faux.

### Le test PHPUnit

[LastRoomRaceTest](../../tests/Infrastructure/LastRoomRaceTest.php) lance huit processus. Une barrière les retient tous après la lecture : ils ont tous vu la chambre libre, et aucun n'a écrit. Le test vérifie qu'ils attendent bien, puis ouvre la barrière.

Le verrou a son propre test, `testARequestWaitsForItsTurnOnTheRoom` : le test tient lui-même la chambre et vérifie qu'une demande attend. Pourquoi deux ? Retirez `FOR UPDATE` et lancez-les plusieurs fois (avec la base de test, créée par `docker compose run --rm app composer test:base`) :

```bash
docker compose run --rm app vendor/bin/phpunit --filter LastRoomRaceTest
```

Lors de l'essai, sur cinq lancements, la course a échoué quatre fois et réussi une fois. Le test du verrou a échoué cinq fois sur cinq. **Un défaut de concurrence n'apparaît pas à chaque fois** : il faut un test qui ne dépende pas du hasard. Remettez le fichier : `git restore src/Infrastructure/Persistence/DoctrineBookings.php`.

### La vraie image, avec k6

**k6** est un outil qui simule beaucoup de visiteurs. [tests/charge/derniere-chambre.js](../../tests/charge/derniere-chambre.js) en crée 50, qui ouvrent le formulaire puis l'envoient ensemble. [tests/verifier-course.sh](../../tests/verifier-course.sh) lance l'image de production et joue cinq courses :

```bash
docker build -t senior-nv1-prod .
bash tests/verifier-course.sh senior-nv1-prod
```

```text
OK : course 1 : 1 acceptée, 49 refus, 0 autre, maximum 295 ms
…
OK : une seule réservation par date : 5 dates, 5 réservations
OK : interblocages dans le journal de PostgreSQL : 0
OK : 75 demandes refusées par la contrainte, la course a eu lieu
```

Ces chiffres viennent d'un Mac M3, avec 16 workers. Un **worker** est une copie de l'application qui traite une demande à la fois. Dans FrankenPHP, ce sont des fils d'exécution (*threads*) d'un même processus.

**La session qui retient les écritures.** Une première version envoyait simplement les 50 demandes. Avec `FOR UPDATE` retiré exprès, elle ne voyait le défaut qu'une fois sur trois. Les premières demandes finissaient en quelques millisecondes, et les suivantes trouvaient déjà la chambre prise.

Le script ouvre donc une session PostgreSQL à part, qui provoque l'embouteillage :

1. elle pose sur la table `booking` un verrou `SHARE`, qui laisse lire mais retient les écritures ;
2. les demandes lisent « libre », puis s'accumulent ;
3. elle compte celles qui sont **sur le point d'écrire**. Avec le verrou de la chambre, il y en a une seule : les autres attendent leur tour derrière. Sans lui, elles y sont toutes, 16 lors de l'essai ;
4. si le compte n'est pas 1, le script échoue. Sinon, elle relâche tout, et la course part.

Avec cette session, le défaut a été trouvé aux trois essais, dès la première course. Le temps maximum affiché comprend cette attente, provoquée d'environ 0,2 seconde. Sans elle, la demande la plus lente a pris de 32 à 75 ms.

**La preuve finale est dans la dernière ligne.** Le script compte dans le journal de PostgreSQL les refus de la contrainte. S'il n'y en a aucun, les demandes sont passées l'une après l'autre : le script échoue, car il n'aurait rien prouvé.

## Ce qui n'est pas protégé

- **Deux annulations vraiment simultanées** peuvent réussir toutes les deux (déduit du code). [CancelBooking](../../src/Application/CancelBooking.php) lit, vérifie, puis écrit, sans verrou. L'état final est le même et la chambre est libre. Seule différence : la seconde personne ne lit pas « déjà annulée ». Un verrou de plus coûterait plus qu'il n'apporte.
- **La limite d'envois** lit son compteur sans verrou. Une rafale simultanée peut la dépasser ([rate_limiter.yaml](../../config/packages/rate_limiter.yaml)). Elle ne fait que freiner : c'est accepté.

Protéger ou non se décide en regardant ce que coûte l'erreur. Une double réservation laisse quelqu'un dehors. Une double annulation ne gêne personne.

## À retenir

- Lire puis écrire laisse un trou. Il faut un arbitre commun pour le fermer. Un verrou partagé hors de la base ferait aussi attendre, mais la contrainte protège même d'un code qui oublie le verrou.
- La contrainte garantit, le verrou met de l'ordre, l'adaptateur traduit.
- Un test de concurrence doit prouver que la course a eu lieu.
- Pour savoir si un test voit un défaut, mettez le défaut.
