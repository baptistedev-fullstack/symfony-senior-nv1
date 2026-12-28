# 9. Défendre ce choix

Une architecture se choisit, donc elle se discute. Voici les questions qu'un entretien ou une revue peut poser, avec des réponses tirées de ce projet.

## « C'est beaucoup de fichiers pour réserver une chambre »

Oui. Pour cet hôtel, une application Symfony classique suffirait. Ce dépôt montre la méthode sur un exemple assez petit pour être lu en entier.

La vraie question est : **où sont les difficultés de votre projet ?** Si elles sont dans les règles, les isoler aide. Si elles sont dans l'affichage ou les échanges avec d'autres systèmes, cela aide moins.

## « Vous changerez vraiment de base de données ? »

Ce n'est pas prévu, et ce n'est pas l'argument. Le port sert dès aujourd'hui, car il a déjà deux versions : PostgreSQL pour le site, un tableau PHP pour les tests ([fiche 7](07-tester-une-architecture.md#des-doublures-écrites-à-la-main)).

D'ailleurs, changer de base coûterait cher ici : la garantie contre la double réservation repose sur une contrainte propre à PostgreSQL ([fiche 8](08-la-derniere-chambre.md)). Le port cache cette dépendance au métier, il ne la supprime pas.

## « Votre règle la plus importante est en SQL, pas dans le domaine »

C'est vrai. `Stay::overlaps()` dit quand deux séjours se croisent, mais le site ne l'appelle jamais : elle sert aux tests et à la version en mémoire. En production, la règle est réécrite dans la requête de [DoctrineBookings](../../src/Infrastructure/Persistence/DoctrineBookings.php) et dans la contrainte `EXCLUDE`.

C'est un choix, pour deux raisons. Filtrer en PHP obligerait à charger toutes les réservations. Et seule la base peut départager deux demandes simultanées ([fiche 8](08-la-derniere-chambre.md)).

Le risque est qu'une écriture change sans les autres. [BookingsContract](../../tests/Contract/BookingsContract.php) les compare sur neuf positions de séjour, jour du départ compris ([fiche 2](02-le-domaine.md#une-règle-écrite-trois-fois)). Il ne les réunit pas : une nouvelle règle s'écrit toujours trois fois.

L'isolation a donc une limite : une règle qui porte sur **toutes** les réservations à la fois finit souvent dans la base. Celles qui portent sur une seule réservation restent dans le domaine.

## « Pourquoi pas des attributs Doctrine dans le domaine ? »

C'est ce que montre la documentation de Symfony, et c'est défendable : une seule classe, pas de traducteur, pas de champ oublié.

```php
// Exemple : ce que le projet ne fait pas.
#[ORM\Entity]
final class Booking
{
    #[ORM\Id]
    #[ORM\Column(length: 16)]
    public readonly string $reference;
}
```

Un attribut n'est lu que si on le demande : les tests du domaine tourneraient quand même sans Doctrine (déduit du fonctionnement de PHP). Le vrai coût est ailleurs :

- le domaine nomme Doctrine, et la règle « `Domain` n'utilise que PHP » devient « sauf Doctrine ». Une exception en appelle une autre. Ici, Deptrac refuse cet attribut (essayé) ;
- la forme de la classe suit les besoins de la table ;
- l'objet est surveillé par Doctrine : un `flush()` ailleurs enregistre un changement en cours.

Si votre équipe accepte ces trois points, prenez les attributs.

## « Et le mapping XML ? »

C'est la solution du milieu. Le **mapping** est la correspondance entre une classe et une table. Doctrine sait le lire dans un fichier XML, à la place des attributs ([documentation](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/xml-mapping.html)). Le domaine reste du PHP pur, sans seconde classe ni traducteur :

```xml
<!-- Exemple : Booking.orm.xml, absent du projet. -->
<entity name="App\Domain\Booking" table="booking">
    <id name="reference" length="16"/>
    <field name="room" type="integer"/>
    <embedded name="stay" class="App\Domain\Stay" use-column-prefix="false"/>
    <embedded name="total" class="App\Domain\Money" column-prefix="total_"/>
    <!-- … -->
</entity>
```

`<embedded>` range un objet valeur dans les colonnes de la table qui le contient.

Cette solution a été essayée dans une copie jetable du projet, avec les mêmes versions. `Booking`, `Stay` et `Money` ont été enregistrés, relus et annulés **sans changer une ligne** de [src/Domain](../../src/Domain). Le constructeur privé et les propriétés `readonly` n'ont pas gêné.

Le coût : trois fichiers XML, un pour chacune de ces classes, et une section `mappings` dans [doctrine.yaml](../../config/packages/doctrine.yaml) pour dire où ils sont. Chaque champ y est nommé, loin de la classe.

| | Attributs dans le domaine | Mapping XML | Classes séparées (ce projet) |
|---|---|---|---|
| Le domaine nomme Doctrine | Oui | Non | Non |
| Classes par concept | Une | Une | Deux, et un traducteur |
| Objet surveillé par Doctrine | Oui | Oui | Non |
| La table peut avoir une autre forme | Un peu | Un peu | Entièrement |
| Risque propre | Le métier se plie à la base | Un champ oublié dans le fichier XML | Un champ oublié par le traducteur |

**Pourquoi des classes séparées ici ?** Pour montrer l'isolation complète, et ses coûts. Dans un vrai projet, le mapping XML est souvent un bon compromis.

## « Symfony 8.2 a `#[AsCallable]` : pourquoi ne pas l'utiliser ? »

`#[AsCallable]` se pose sur une méthode publique d'un service. La méthode devient elle-même un service ([documentation](https://symfony.com/doc/8.2/service_container/autowiring.html#registering-methods-as-services)). Avec l'option `lazy` et une interface qui n'a **qu'une méthode**, Symfony fabrique un objet qui remplit cette interface en appelant la méthode :

```php
// Exemple : essayé, puis écarté.
final readonly class RandomBookingReferences
{
    #[AsCallable(id: 'app.references', lazy: BookingReferences::class)]
    public function draw(): string
    {
        // …
    }
}
```

Il faut encore relier le port au service `app.references` dans [services.yaml](../../config/services.yaml). L'essai fonctionne : `BookingReferences` est rempli sans le mot `implements`.

Le projet garde pourtant [`implements`](../../src/Infrastructure/RandomBookingReferences.php) :

- PHP et PHPStan vérifient `implements` en lisant la classe. Ici, le lien n'existe qu'une fois l'application assemblée par Symfony ;
- l'éditeur sait aller d'une interface à ses classes ;
- `Bookings` et `Rooms` ont plusieurs méthodes, donc l'attribut ne s'y applique pas ;
- dans `Application`, il ferait dépendre les cas d'usage de Symfony. Deptrac le refuse (essayé).

L'attribut a son usage : exposer plusieurs méthodes d'une même classe, par exemple un export CSV et un export TSV. C'est l'exemple de la documentation.

## « Pourquoi pas d'interface sur les cas d'usage ? »

Une interface à une seule version répète la signature de la classe. La flèche va déjà vers le centre ([fiche 3](03-ports-et-cas-d-usage.md#pas-dinterface-pour-les-entrées)).

## « La règle est vérifiée deux fois ? »

Non : le formulaire vérifie que la saisie est lisible, le domaine vérifie qu'elle est permise. La console n'a pas de formulaire ([fiche 5](05-web-et-console.md#une-double-validation)).

## « Où sont vos transactions ? »

Une **transaction** est une suite d'écritures que la base applique en entier ou pas du tout. Elle est ici dans l'adaptateur, dans [DoctrineBookings](../../src/Infrastructure/Persistence/DoctrineBookings.php) : `add()` y met le verrou de la chambre et l'écriture. [BookRoom](../../src/Application/BookRoom.php) n'en sait rien.

Cela suffit, car **chaque cas d'usage n'écrit qu'une réservation**. Avec son séjour et son prix, elle forme un **agrégat** : un groupe d'objets qui s'enregistre d'un bloc. Et quand `BookRoom` essaie une autre chambre, chaque essai a sa propre transaction : un refus n'en laisse rien.

**Ce qui changerait avec deux agrégats.** Imaginez qu'il faille aussi enregistrer une facture, par un second port. Chaque adaptateur validerait sa part seul. Si la facture échouait, la réservation resterait. Il faudrait alors (déduit, non essayé ici) :

- soit une transaction autour du cas d'usage entier, ouverte par l'infrastructure ou demandée par un port. L'essai de la chambre suivante serait à revoir : après une erreur, PostgreSQL refuse la suite de la transaction, sauf retour à un point de sauvegarde ;
- soit accepter un délai : enregistrer la réservation, puis créer la facture après, avec de nouveaux essais en cas d'échec. L'intention (« facture à créer ») s'enregistre alors dans la même transaction que la réservation, dans une table à part : c'est le modèle *outbox*. Sans lui, un arrêt du site entre les deux perdrait la facture sans laisser de trace.

La bonne question vient avant : ces deux choses doivent-elles vraiment changer au même instant ?

## « Une clé étrangère manque entre la réservation et la chambre »

C'est voulu. Le verrou lit la ligne de la chambre avant d'écrire : une chambre absente arrête la réservation. L'application ne supprime jamais de chambre. Le risque restant, et la discussion complète, sont dans [base-de-donnees.md](../base-de-donnees.md#pourquoi-pas-de-clé-étrangère-vers-la-chambre).

## « N'est-ce pas du DDD ? Du CQRS ? »

Ce sont trois idées différentes, souvent vues ensemble :

- l'**architecture hexagonale** dit où va le code, et dans quel sens vont les dépendances ;
- le **DDD** (*Domain-Driven Design*, conception guidée par le métier) dit comment modeler le métier avec ceux qui le connaissent. Ce projet lui emprunte les objets valeur ;
- le **CQRS** sépare les lectures des écritures. Ce projet ne le fait pas : le même port `Bookings` sert aux deux.

On peut prendre l'une sans les autres.

## Quand s'en passer

| Situation | Ce qui convient souvent mieux |
|---|---|
| Une application qui affiche et modifie des tables, avec peu de règles | Symfony classique : contrôleurs, formulaires, entités |
| Un prototype, dont on ignore s'il vivra | Le plus simple, quitte à le refaire |
| Une équipe qui découvre Symfony | D'abord le framework, tel que sa documentation l'enseigne |
| Une date de livraison très proche | Isoler seulement la règle la plus difficile |

La dernière ligne mérite qu'on s'y arrête : **ce n'est pas tout ou rien**. Une classe comme [Stay](../../src/Domain/Stay.php) a sa place dans une application classique. Elle n'a besoin ni de ports ni de couches, et elle apporte déjà l'essentiel : des règles réunies, et testées sans rien démarrer.

Les signes qui poussent, à l'inverse, vers cette architecture :

- la même règle est écrite à deux endroits, et les deux versions divergent sans qu'un test le voie ;
- tester une règle demande de démarrer une base ;
- plusieurs entrées (web, console, API, file de messages) font la même chose ;
- le métier change souvent, et doit vivre des années.

## Une réponse en trente secondes

> « Les règles de l'hôtel sont dans des classes PHP sans dépendance. Des cas d'usage les enchaînent et déclarent, par des interfaces, ce dont ils ont besoin. Symfony et Doctrine remplissent ces interfaces, à l'extérieur. J'y gagne des tests rapides et deux entrées, web et console, sans copier de règle. J'y perds en simplicité : deux classes par réservation et un traducteur. Un outil vérifie le sens des dépendances à chaque changement. Pour une application avec peu de règles, je ne le ferais pas. »

## À retenir

- Un choix d'architecture se défend par ses coûts autant que par ses gains.
- Le mapping XML isole déjà le domaine, avec moins de code.
- Une nouveauté du framework s'évalue : utile ailleurs ne veut pas dire utile ici.
- Savoir dire « pas pour ce projet » fait partie de la réponse.
