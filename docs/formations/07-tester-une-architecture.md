# 7. Tester une architecture

L'architecture promet des tests simples. Cette fiche montre lesquels, et comment savoir s'ils valent quelque chose.

## Sans framework

Les tests du métier et des cas d'usage ont leur propre configuration, [phpunit.domain.xml](../../phpunit.domain.xml). Aucune extension, aucun noyau Symfony, aucune base.

```bash
docker compose run --rm --no-deps app composer test:domaine
```

`--no-deps` veut dire « sans démarrer la base » : la commande réussit quand même.

[NoFrameworkLoadedTest](../../tests/Isolation/NoFrameworkLoadedTest.php) charge toutes les classes de `Domain` et d'`Application`, puis demande à PHP la liste des classes connues. Aucune ne doit commencer par `Symfony\` ou `Doctrine\` :

```php
$framework = preg_grep('/^(Symfony|Doctrine)\\\\/', [...get_declared_classes(), ...get_declared_interfaces(), ...get_declared_traits()]);

self::assertSame([], array_values((array) $framework));
```

Ce test n'a de sens que dans cette configuration : la suite complète charge le framework. Il en est donc exclu dans [phpunit.dist.xml](../../phpunit.dist.xml).

## Des doublures écrites à la main

Une **doublure** remplace un adaptateur pendant un test. Celles du projet sont dans `tests/Support/Memory/`. Ce sont de vraies classes, courtes, qui remplissent les ports :

| Doublure | Ce qu'elle remplace |
|---|---|
| [InMemoryBookings](../../tests/Support/Memory/InMemoryBookings.php) | La table des réservations, par un tableau PHP |
| [InMemoryRooms](../../tests/Support/Memory/InMemoryRooms.php) | Le catalogue des chambres |
| [SequentialReferences](../../tests/Support/Memory/SequentialReferences.php) | Le hasard, par `REF-1`, `REF-2`… |
| [FixedClock](../../tests/Support/Memory/FixedClock.php) | L'heure |

Pourquoi pas les doublures générées par PHPUnit (`createMock`) ? Elles répondent ce que le test leur dicte. `InMemoryBookings`, elle, **se comporte** comme un stockage : elle refuse deux séjours qui se croisent. [BookRoomTest](../../tests/Application/BookRoomTest.php) peut donc vérifier un résultat, et non une suite d'appels.

## Le contrat : la doublure dit-elle vrai ?

Une doublure qui se comporte autrement que la vraie base donne des tests verts et un site cassé. La réponse est le **test de contrat** : les mêmes tests, lancés sur les deux versions.

[BookingsContract](../../tests/Contract/BookingsContract.php) est un trait, un morceau de classe à inclure. Il contient les tests et une méthode à remplir :

```php
abstract private function bookings(): Bookings;
```

- [InMemoryBookingsTest](../../tests/Contract/InMemoryBookingsTest.php) y répond par la version en mémoire ;
- [DoctrineBookingsTest](../../tests/Contract/DoctrineBookingsTest.php) y répond par PostgreSQL.

Le contrat surveille aussi la règle des séjours qui se croisent, écrite en PHP et dans la base ([fiche 2](02-le-domaine.md#une-règle-écrite-trois-fois)).

Le port `Rooms` a le sien, [RoomsContract](../../tests/Contract/RoomsContract.php).

Le test PostgreSQL ajoute ses propres cas. Le plus important : Doctrine garde en mémoire les lignes déjà lues, donc relire tout de suite ne prouve pas que la base a la bonne valeur. `testABookingIsReadBackFromTheDatabase` vide cette mémoire avant de relire.

**Ce que le contrat ne couvre pas** : la concurrence. Un tableau PHP n'a qu'un utilisateur à la fois. La course a ses propres tests ([fiche 8](08-la-derniere-chambre.md)).

## La mutation : les tests servent-ils ?

La **couverture** dit quelles lignes ont été exécutées par les tests, pas si une erreur serait vue. Un test sans vérification couvre du code et ne prouve rien.

Le **test de mutation** répond mieux. L'outil, **Infection**, modifie le métier (un `>` devient `>=`, un `return` disparaît), puis lance les tests. Chaque version modifiée est un **mutant** :

- un test échoue : le mutant est **tué**, la règle est protégée ;
- tout reste vert : le mutant **survit**, et personne n'aurait vu ce bug.

```bash
docker compose run --rm --no-deps app composer mutation
```

Le **MSI** est la part des mutants détectés. Mesuré ici : 99 %, en une quinzaine de secondes. La CI exige au moins 70 % ([infection.json5](../../infection/infection.json5)). Infection ne touche que `Domain` et `Application`, où sont les règles, avec les tests rapides.

### Lire un mutant survivant

Il en reste un, et la commande l'affiche :

```text
Domain/Stay.php    [M] CastInt

-        return (int) $this->arrival->diff($this->departure)->days;
+        return $this->arrival->diff($this->departure)->days;
```

Lisez-le comme une question : « si j'enlève ce `(int)`, qui s'en aperçoit ? » Ici, personne, et c'est normal. PHP annonce que `days` vaut un entier **ou** `false`, mais `false` n'arrive que pour un intervalle qui ne vient pas de `diff()`. Le `(int)` rassure PHPStan, l'outil qui vérifie les types. Le résultat est le même avec ou sans lui : c'est un **mutant équivalent**, et aucun test ne pourrait le tuer.

C'est pourquoi viser 100 % n'a pas de sens.

### Un survivant qui compte

Dans [StayTest](../../tests/Domain/StayTest.php), retirez les deux cas à la limite, puis relancez la mutation :

```php
yield '30 nuits' => ['2027-06-20', '2027-07-20', null];
yield '31 nuits' => ['2027-06-20', '2027-07-21', StayTooLong::class];
```

Un nouveau survivant apparaît :

```text
-        if ($stay->nights() > self::MAX_NIGHTS) {
+        if ($stay->nights() >= self::MAX_NIGHTS) {
```

Celui-là est un vrai manque : un séjour de 30 nuits, permis, serait refusé sans qu'un test le voie. La couverture, elle, n'aurait pas bougé pour cette ligne : elle est exécutée par tous les autres cas. Remettez le fichier : `git restore tests/Domain/StayTest.php`.

Trois réponses possibles devant un survivant : écrire le test qui manque, simplifier un code inutile, ou accepter un mutant équivalent.

## La carte des tests

| Dossier | Ce qu'il prouve | Vitesse |
|---|---|---|
| `tests/Domain/`, `tests/Application/` | Les règles et leur enchaînement | Très rapide |
| `tests/Contract/` | Mémoire et PostgreSQL se comportent pareil | Rapide |
| `tests/Infrastructure/` | Les pages, les commandes, les journaux, la course, les couches | Plus lente |
| [verifier-image.sh](../../tests/verifier-image.sh), [verifier-course.sh](../../tests/verifier-course.sh) | La vraie image, avec de vraies demandes | Mesuré : 12 et 20 secondes |

## À retenir

- Un métier isolé se teste sans rien démarrer, et un test vérifie qu'il est isolé.
- Une doublure a besoin d'un contrat, sinon elle peut mentir.
- La couverture dit ce qui est exécuté, la mutation dit ce qui est vérifié.
- Un survivant est une question, pas toujours un défaut.
