# 6. Les règles de dépendance

## Le besoin

La [fiche 1](01-pourquoi-isoler-le-metier.md#le-sens-des-flèches) dit que les flèches vont vers le centre. PHP, lui, ne l'impose pas : un `use Doctrine\…` dans le domaine fonctionne très bien. Un soir pressé suffit, et la relecture peut le laisser passer.

**Deptrac** lit le code sans l'exécuter, relève quelle classe nomme quelle autre, et compare le résultat à une règle écrite.

## Lire `deptrac.yaml`

[deptrac.yaml](../../deptrac.yaml) a deux parties. La première range les classes en **couches** (`layers`), d'après leur nom complet :

```yaml
- name: Domain
  collectors: [{ type: classLike, value: '^App\\Domain\\' }]
- name: Application
  collectors: [{ type: classLike, value: '^App\\Application\\' }]
- name: Infrastructure
  collectors: [{ type: classLike, value: '^App\\(Infrastructure\\|Migrations\\|Kernel$)' }]
# La seule bibliothèque permise au cas d'usage : l'horloge standard PSR-20.
- name: Clock
  collectors: [{ type: classLike, value: '^Psr\\Clock\\' }]
```

La dernière couche, `Vendor`, rassemble tout le reste : les bibliothèques extérieures. La seconde partie, `ruleset`, dit ce que chaque couche peut utiliser :

```yaml
ruleset:
    Domain: []
    Application: [Domain, Clock]
    Infrastructure: [Domain, Application, Clock, Vendor]
```

### Le tableau des couches

| Couche | Peut utiliser |
|---|---|
| `Domain` | rien |
| `Application` | `Domain`, `Clock` |
| `Infrastructure` | `Domain`, `Application`, `Clock`, `Vendor` |

« Rien » veut dire rien d'autre que PHP et la couche elle-même.

### Deux options sévères

[composer.json](../../composer.json) définit `composer architecture` avec `--fail-on-uncovered` et `--report-uncovered`. Utiliser une classe qui n'entre dans aucune couche devient une erreur.

Il n'y a pas non plus de fichier d'exceptions. Deptrac sait en tenir un, pour adopter la règle peu à peu dans un vieux projet. Ici, le projet commence propre.

### Le trou que Deptrac laisse

Ces options ne regardent que les dépendances des classes **rangées**. Une classe hors de toute couche, que personne n'utilise, passe inaperçue. L'essai a été fait avec une classe dans un nouveau dossier `src/Services`, qui nommait Doctrine et `BookingRecord` : Deptrac a réussi, sans rien signaler. Un contrôleur est justement dans ce cas : Symfony l'appelle, mais aucune classe ne le nomme.

[LayersTest](../../tests/Infrastructure/LayersTest.php) ferme ce trou. Il lit les couches dans `deptrac.yaml` et parcourt les fichiers de `src/` : chaque classe doit être dans une couche, et une seule. Le même essai le fait échouer :

```text
Services/Faute.php : hors de toute couche
```

Il tourne avec `composer test`, donc aussi dans la [CI](../ci-cd.md#quality). `src/Kernel.php`, seul fichier à la racine de `src/`, est rangé par son nom dans `Infrastructure`.

## Provoquer une faute

Lancez d'abord le contrôle sur le code tel quel :

```bash
docker compose run --rm app composer architecture
```

`Violations` vaut 0. Regardez aussi `Allowed`, les dépendances permises : ce nombre prouve que le code a bien été lu.

Ajoutez maintenant Doctrine à [CancelBooking](../../src/Application/CancelBooking.php), comme on le ferait « juste pour cette fois » :

```php
// Exemple : une dépendance interdite, à ajouter au constructeur de CancelBooking.
private \Doctrine\ORM\EntityManagerInterface $manager,
```

Relancez la commande. Elle échoue et nomme la faute :

```text
DependsOnDisallowedLayer   App\Application\CancelBooking must not depend on Doctrine\ORM\EntityManagerInterface
                           You are depending on token that is a part of a layer that you are not allowed to depend on. (Vendor)
```

Remettez le fichier en place : `git restore src/Application/CancelBooking.php`.

Le même essai a été fait avec un attribut `#[ORM\Entity]` posé sur `Booking`, puis avec `#[AsCallable]` posé dans un cas d'usage : Deptrac refuse les deux. Un attribut est une dépendance comme une autre.

## Vérifier le vérificateur

Un contrôle toujours vert ne prouve rien : il peut être mal réglé et ne rien regarder. [tests/verifier-architecture.sh](../../tests/verifier-architecture.sh) copie donc le code dans un dossier jetable, y met trois fautes l'une après l'autre, et exige que chacune soit trouvée :

```bash
bash tests/verifier-architecture.sh
```

```text
Détecté : Domain utilise Symfony
Détecté : Domain utilise Application
Détecté : Application utilise Doctrine
Aucune faute : Deptrac réussit.
```

Le script vérifie aussi que le message cite la classe interdite. Une configuration cassée fait échouer Deptrac, elle aussi, mais ce ne serait pas une preuve.

## Ce que Deptrac ne dit pas

- **Il voit les noms, pas les intentions.** Une règle de l'hôtel recopiée dans un contrôleur ne viole aucune dépendance.
- **Il ne regarde pas à l'intérieur d'une couche.** Un contrôleur qui lit la base reste dans `Infrastructure`. [EntryPointsTest](../../tests/Infrastructure/EntryPointsTest.php) s'en charge ([fiche 5](05-web-et-console.md#ce-qui-empêche-une-entrée-de-tricher)).
- **Il ne sait pas ce qui est chargé à l'exécution.** [NoFrameworkLoadedTest](../../tests/Isolation/NoFrameworkLoadedTest.php) le vérifie autrement ([fiche 7](07-tester-une-architecture.md#sans-framework)).

## À retenir

- Une règle d'architecture qui n'est pas vérifiée finit par être oubliée.
- Une classe hors de toute couche doit être une erreur. Deptrac seul ne le garantit pas.
- Un contrôle se teste aussi, avec une faute exprès.
