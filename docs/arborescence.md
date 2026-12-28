# L'arborescence

Chaque fichier du dépôt et son rôle, sauf les fiches, listées dans [le guide](formations/index.md), et les `.gitignore` qui gardent un dossier vide. [DocsConsistencyTest](../tests/Docs/DocsConsistencyTest.php) échoue si un autre fichier manque ici.

```text
src/
├── Domain/           les règles de l'hôtel, en PHP pur
├── Application/      les cas d'usage, et les ports dont ils ont besoin
├── Infrastructure/   le web, la console, PostgreSQL, les journaux
└── Migrations/       les changements de la base
```

Pour comprendre ce rangement, lisez [la fiche 1](formations/01-pourquoi-isoler-le-metier.md).

## `src/Domain/` : les règles

| Fichier | Rôle |
|---|---|
| [Booking.php](../src/Domain/Booking.php) | Une réservation : la confirmer, la relire, l'annuler |
| [Stay.php](../src/Domain/Stay.php) | Un séjour : les dates permises, le nombre de nuits |
| [Money.php](../src/Domain/Money.php) | Un montant en centimes |
| [RoomCategory.php](../src/Domain/RoomCategory.php) | Une catégorie : capacité et prix |
| [HotelTime.php](../src/Domain/HotelTime.php) | Le jour et l'heure à l'hôtel |

Les refus, un par règle, sans message :

| Fichier | La règle qui dit non |
|---|---|
| [Refusal.php](../src/Domain/Refusal/Refusal.php) | La classe commune à tous les refus |
| [AlreadyCancelled.php](../src/Domain/Refusal/AlreadyCancelled.php) | Déjà annulée |
| [ArrivalInPast.php](../src/Domain/Refusal/ArrivalInPast.php) | Arrivée passée |
| [ArrivalTooFar.php](../src/Domain/Refusal/ArrivalTooFar.php) | Arrivée dans plus d'un an |
| [CancellationTooLate.php](../src/Domain/Refusal/CancellationTooLate.php) | Annulation après la limite |
| [DepartureNotAfterArrival.php](../src/Domain/Refusal/DepartureNotAfterArrival.php) | Départ avant l'arrivée, ou le même jour |
| [InvalidGuestName.php](../src/Domain/Refusal/InvalidGuestName.php) | Nom trop court, trop long ou trompeur |
| [NoGuest.php](../src/Domain/Refusal/NoGuest.php) | Aucune personne |
| [StayTooLong.php](../src/Domain/Refusal/StayTooLong.php) | Séjour trop long |
| [TooManyGuests.php](../src/Domain/Refusal/TooManyGuests.php) | Trop de personnes pour la catégorie |

## `src/Application/` : les actions

| Fichier | Rôle |
|---|---|
| [SearchAvailability.php](../src/Application/SearchAvailability.php) | Chercher les catégories libres |
| [AvailableCategory.php](../src/Application/AvailableCategory.php) | Un résultat de la recherche |
| [QuoteStay.php](../src/Application/QuoteStay.php) | L'offre pour une catégorie, ou la raison du refus |
| [BookRoom.php](../src/Application/BookRoom.php) | Réserver |
| [BookingRequest.php](../src/Application/BookingRequest.php) | Ce qu'une personne demande en réservant |
| [ViewBooking.php](../src/Application/ViewBooking.php) | Relire une réservation |
| [CancelBooking.php](../src/Application/CancelBooking.php) | Annuler |
| [Port/Bookings.php](../src/Application/Port/Bookings.php) | Le port vers les réservations enregistrées |
| [Port/RoomAlreadyTaken.php](../src/Application/Port/RoomAlreadyTaken.php) | L'erreur de ce port, quand la chambre est prise |
| [Port/Rooms.php](../src/Application/Port/Rooms.php) | Le port vers les chambres |
| [Port/BookingReferences.php](../src/Application/Port/BookingReferences.php) | Le port qui donne une nouvelle référence |
| [Refusal/BookingNotFound.php](../src/Application/Refusal/BookingNotFound.php) | Référence inconnue |
| [Refusal/NoRoomLeft.php](../src/Application/Refusal/NoRoomLeft.php) | Plus de chambre libre |
| [Refusal/UnknownCategory.php](../src/Application/Refusal/UnknownCategory.php) | Catégorie inconnue |

## `src/Infrastructure/` : la technique

| Fichier | Rôle |
|---|---|
| [Web/SearchController.php](../src/Infrastructure/Web/SearchController.php) | La page de recherche |
| [Web/BookingController.php](../src/Infrastructure/Web/BookingController.php) | Réserver, revoir, annuler |
| [Web/HealthController.php](../src/Infrastructure/Web/HealthController.php) | Les deux adresses de santé |
| [Web/HostPattern.php](../src/Infrastructure/Web/HostPattern.php) | L'hôte accepté, tiré de `DEFAULT_URI` |
| [Web/Form/SearchType.php](../src/Infrastructure/Web/Form/SearchType.php) | Le formulaire de recherche |
| [Web/Form/BookingType.php](../src/Infrastructure/Web/Form/BookingType.php) | Le formulaire de réservation |
| [Console/SearchRoomsCommand.php](../src/Infrastructure/Console/SearchRoomsCommand.php) | `app:rooms:search` |
| [Console/CreateBookingCommand.php](../src/Infrastructure/Console/CreateBookingCommand.php) | `app:booking:create` |
| [Console/CancelBookingCommand.php](../src/Infrastructure/Console/CancelBookingCommand.php) | `app:booking:cancel` |
| [Console/InstallHotelCommand.php](../src/Infrastructure/Console/InstallHotelCommand.php) | `app:hotel:install` |
| [Console/ConsoleInput.php](../src/Infrastructure/Console/ConsoleInput.php) | Lit les dates et le nombre de personnes tapés en console |
| [Console/InvalidInput.php](../src/Infrastructure/Console/InvalidInput.php) | Une saisie illisible en console |
| [Persistence/DoctrineBookings.php](../src/Infrastructure/Persistence/DoctrineBookings.php) | Remplit le port `Bookings` |
| [Persistence/DoctrineRooms.php](../src/Infrastructure/Persistence/DoctrineRooms.php) | Remplit le port `Rooms` |
| [Persistence/BookingTranslator.php](../src/Infrastructure/Persistence/BookingTranslator.php) | Traduit entre `Booking` et `BookingRecord` |
| [Persistence/BookingRecord.php](../src/Infrastructure/Persistence/BookingRecord.php) | Une ligne de la table `booking` |
| [Persistence/RoomRecord.php](../src/Infrastructure/Persistence/RoomRecord.php) | Une ligne de la table `room` |
| [Persistence/RoomCategoryRecord.php](../src/Infrastructure/Persistence/RoomCategoryRecord.php) | Une ligne de la table `room_category` |
| [Logging/RedactSecrets.php](../src/Infrastructure/Logging/RedactSecrets.php) | Masque la référence et le nom dans les journaux |
| [Formats.php](../src/Infrastructure/Formats.php) | Lit et écrit les dates et les références |
| [RandomBookingReferences.php](../src/Infrastructure/RandomBookingReferences.php) | Tire une référence au hasard |
| [RefusalMessages.php](../src/Infrastructure/RefusalMessages.php) | Le message français de chaque refus |

## Le reste de `src/`

| Fichier | Rôle |
|---|---|
| [Kernel.php](../src/Kernel.php) | Le noyau de Symfony |
| [Migrations/Version20261227231325.php](../src/Migrations/Version20261227231325.php) | Les tables de l'hôtel et la contrainte |
| [Migrations/Version20261227233355.php](../src/Migrations/Version20261227233355.php) | La table du cache |

## `templates/` et `public/` : les pages

| Fichier | Rôle |
|---|---|
| [base.html.twig](../templates/base.html.twig) | Le cadre commun |
| [search.html.twig](../templates/search.html.twig) | La recherche et ses résultats |
| [book.html.twig](../templates/book.html.twig) | L'offre et le formulaire |
| [booking.html.twig](../templates/booking.html.twig) | Une réservation |
| [error.html.twig](../templates/bundles/TwigBundle/Exception/error.html.twig) | Une erreur |
| [error404.html.twig](../templates/bundles/TwigBundle/Exception/error404.html.twig) | Page inconnue |
| [error429.html.twig](../templates/bundles/TwigBundle/Exception/error429.html.twig) | Trop d'envois |
| [public/index.php](../public/index.php) | Le point d'entrée du web |
| [public/style.css](../public/style.css) | Le style |

## `config/` : les réglages

| Fichier | Rôle |
|---|---|
| [services.yaml](../config/services.yaml) | Relie chaque port à son adaptateur |
| [bundles.php](../config/bundles.php) | Les extensions de Symfony actives |
| [routes.yaml](../config/routes.yaml) | Où trouver les routes |
| [routes/framework.yaml](../config/routes/framework.yaml) | Les pages d'erreur, en développement |
| [preload.php](../config/preload.php) | Préchargement de PHP, posé par Symfony, inutilisé ici |
| [reference.php](../config/reference.php) | Toutes les options possibles, généré par Symfony |
| [schema.json](../config/schema.json) | Les mêmes options, pour l'aide de l'éditeur |
| [cache.yaml](../config/packages/cache.yaml) | Le cache, dans PostgreSQL |
| [csrf.yaml](../config/packages/csrf.yaml) | La protection des formulaires, sans session |
| [doctrine.yaml](../config/packages/doctrine.yaml) | La base, et la recherche des entités |
| [doctrine_migrations.yaml](../config/packages/doctrine_migrations.yaml) | Le dossier des migrations |
| [framework.yaml](../config/packages/framework.yaml) | Le cœur de Symfony |
| [monolog.yaml](../config/packages/monolog.yaml) | Les journaux |
| [rate_limiter.yaml](../config/packages/rate_limiter.yaml) | La limite d'envois |
| [routing.yaml](../config/packages/routing.yaml) | L'adresse publique du site |
| [translation.yaml](../config/packages/translation.yaml) | Le français |
| [twig.yaml](../config/packages/twig.yaml) | Les pages |
| [validator.yaml](../config/packages/validator.yaml) | La validation |

## `tests/`

| Fichier | Ce qu'il vérifie |
|---|---|
| [Domain/BookingTest.php](../tests/Domain/BookingTest.php) | Confirmer, relire, annuler |
| [Domain/StayTest.php](../tests/Domain/StayTest.php) | Les dates et leurs limites |
| [Domain/MoneyTest.php](../tests/Domain/MoneyTest.php) | Les montants |
| [Domain/RoomCategoryTest.php](../tests/Domain/RoomCategoryTest.php) | La capacité et le prix |
| [Domain/HotelTimeTest.php](../tests/Domain/HotelTimeTest.php) | Le jour à Paris |
| [Application/BookRoomTest.php](../tests/Application/BookRoomTest.php) | Réserver, avec une base en mémoire |
| [Application/CancelBookingTest.php](../tests/Application/CancelBookingTest.php) | Annuler |
| [Application/QuoteStayTest.php](../tests/Application/QuoteStayTest.php) | L'offre et ses refus |
| [Application/SearchAvailabilityTest.php](../tests/Application/SearchAvailabilityTest.php) | La recherche |
| [Isolation/NoFrameworkLoadedTest.php](../tests/Isolation/NoFrameworkLoadedTest.php) | Le métier ne charge aucun framework |
| [Contract/BookingsContract.php](../tests/Contract/BookingsContract.php) | Les tests communs à toute version de `Bookings` |
| [Contract/InMemoryBookingsTest.php](../tests/Contract/InMemoryBookingsTest.php) | Les mêmes, en mémoire |
| [Contract/DoctrineBookingsTest.php](../tests/Contract/DoctrineBookingsTest.php) | Les mêmes, avec PostgreSQL |
| [Contract/RoomsContract.php](../tests/Contract/RoomsContract.php) | Les tests communs à toute version de `Rooms` |
| [Contract/InMemoryRoomsTest.php](../tests/Contract/InMemoryRoomsTest.php) | Les mêmes, en mémoire |
| [Contract/DoctrineRoomsTest.php](../tests/Contract/DoctrineRoomsTest.php) | Les mêmes, avec PostgreSQL |
| [Infrastructure/BookingTranslatorTest.php](../tests/Infrastructure/BookingTranslatorTest.php) | Aucun champ oublié |
| [Infrastructure/EntryPointsTest.php](../tests/Infrastructure/EntryPointsTest.php) | Une entrée passe par un cas d'usage |
| [Infrastructure/LayersTest.php](../tests/Infrastructure/LayersTest.php) | Chaque classe de `src/` est dans une couche |
| [Infrastructure/SameResultTest.php](../tests/Infrastructure/SameResultTest.php) | Le web et la console font la même réservation |
| [Infrastructure/LastRoomRaceTest.php](../tests/Infrastructure/LastRoomRaceTest.php) | La course et le verrou |
| [Infrastructure/SchemaTest.php](../tests/Infrastructure/SchemaTest.php) | La contrainte existe dans PostgreSQL |
| [Infrastructure/RefusalMessagesTest.php](../tests/Infrastructure/RefusalMessagesTest.php) | Chaque refus a son message |
| [Infrastructure/RandomBookingReferencesTest.php](../tests/Infrastructure/RandomBookingReferencesTest.php) | Les références tirées au hasard |
| [Infrastructure/InstallHotelCommandTest.php](../tests/Infrastructure/InstallHotelCommandTest.php) | L'installation, même relancée |
| [Infrastructure/UseCasesInContainerTest.php](../tests/Infrastructure/UseCasesInContainerTest.php) | Symfony relie les ports aux vrais adaptateurs |
| [Infrastructure/Console/CommandsTest.php](../tests/Infrastructure/Console/CommandsTest.php) | Les commandes |
| [Infrastructure/Logging/RedactSecretsTest.php](../tests/Infrastructure/Logging/RedactSecretsTest.php) | Les journaux masqués |
| [Infrastructure/Web/HotelWebTestCase.php](../tests/Infrastructure/Web/HotelWebTestCase.php) | La base commune des tests de pages |
| [Infrastructure/Web/SearchPageTest.php](../tests/Infrastructure/Web/SearchPageTest.php) | La recherche |
| [Infrastructure/Web/BookingPageTest.php](../tests/Infrastructure/Web/BookingPageTest.php) | La réservation et sa limite |
| [Infrastructure/Web/CancellationTest.php](../tests/Infrastructure/Web/CancellationTest.php) | L'annulation et la protection CSRF |
| [Infrastructure/Web/ErrorPagesTest.php](../tests/Infrastructure/Web/ErrorPagesTest.php) | Les pages d'erreur |
| [Infrastructure/Web/HealthTest.php](../tests/Infrastructure/Web/HealthTest.php) | Les adresses de santé |
| [Infrastructure/Web/TrustedHostsTest.php](../tests/Infrastructure/Web/TrustedHostsTest.php) | Le refus d'un hôte étranger |
| [Docker/DockerSetupTest.php](../tests/Docker/DockerSetupTest.php) | Les réglages de Docker |
| [Docker/VerifyEnvironmentTest.php](../tests/Docker/VerifyEnvironmentTest.php) | Le refus de démarrer |
| [Docker/CiWorkflowTest.php](../tests/Docker/CiWorkflowTest.php) | Les règles de la CI |
| [Docs/DocsConsistencyTest.php](../tests/Docs/DocsConsistencyTest.php) | Cette documentation correspond au code |

Les outils des tests :

| Fichier | Rôle |
|---|---|
| [bootstrap.php](../tests/bootstrap.php) | Le démarrage de la suite complète |
| [Support/InstalledHotel.php](../tests/Support/InstalledHotel.php) | Un hôtel installé pour un test |
| [Support/Memory/InMemoryBookings.php](../tests/Support/Memory/InMemoryBookings.php) | Des réservations en mémoire |
| [Support/Memory/InMemoryRooms.php](../tests/Support/Memory/InMemoryRooms.php) | Des chambres en mémoire |
| [Support/Memory/SequentialReferences.php](../tests/Support/Memory/SequentialReferences.php) | Des références prévisibles |
| [Support/Memory/FixedClock.php](../tests/Support/Memory/FixedClock.php) | Une horloge arrêtée |
| [Support/Race/BookingsBehindBarrier.php](../tests/Support/Race/BookingsBehindBarrier.php) | Retient chaque demande avant l'écriture |
| [Support/Race/book-the-suite.php](../tests/Support/Race/book-the-suite.php) | Une demande, dans son propre processus |

Les scripts, lancés contre la vraie image ou les vrais outils ([ci-cd.md](ci-cd.md)) :

| Fichier | Rôle |
|---|---|
| [commun.sh](../tests/commun.sh) | Les fonctions partagées |
| [verifier-architecture.sh](../tests/verifier-architecture.sh) | Deptrac détecte trois fautes |
| [verifier-image.sh](../tests/verifier-image.sh) | L'image, du démarrage aux journaux |
| [verifier-course.sh](../tests/verifier-course.sh) | 50 demandes pour une chambre |
| [charge/derniere-chambre.js](../tests/charge/derniere-chambre.js) | Le scénario k6 de cette course |
| [scanner-image.sh](../tests/scanner-image.sh) | Les failles connues |
| [envoyer-image.sh](../tests/envoyer-image.sh) | L'envoi, en trois essais |
| [verifier-envoi.sh](../tests/verifier-envoi.sh) | Essaie cet envoi avec un registre local |
| [verifier-couverture.php](../tests/verifier-couverture.php) | La couverture minimale |

## Docker et CI

| Fichier | Rôle |
|---|---|
| [Dockerfile](../Dockerfile) | Les images de développement et de production |
| [compose.yaml](../compose.yaml) | Développer |
| [compose.prod.yaml](../compose.prod.yaml) | Lancer l'image publiée |
| [.dockerignore](../.dockerignore) | Ce qui n'entre pas dans la construction |
| [docker/Caddyfile](../docker/Caddyfile) | Le serveur web : port, en-têtes, journaux |
| [docker/entrypoint.sh](../docker/entrypoint.sh) | Le démarrage du conteneur |
| [docker/verifier-environnement.php](../docker/verifier-environnement.php) | Refuse un mauvais réglage |
| [docker/php-prod.ini](../docker/php-prod.ini) | PHP en production |
| [.github/workflows/ci.yml](../.github/workflows/ci.yml) | La CI et la publication |
| [.trivyignore.yaml](../.trivyignore.yaml) | Les failles acceptées pour un temps : aucune |

## La racine

| Fichier | Rôle |
|---|---|
| [README.md](../README.md) | Le point de départ |
| [LICENSE](../LICENSE) | La licence MIT |
| [AGENTS.md](../AGENTS.md) | Les règles du projet pour les assistants de code |
| [composer.json](../composer.json) | Les paquets et les commandes `composer …` |
| [composer.lock](../composer.lock) | Les versions exactes |
| [symfony.lock](../symfony.lock) | Les recettes installées |
| [deptrac.yaml](../deptrac.yaml) | Les règles de dépendance |
| [phpstan.dist.neon](../phpstan.dist.neon) | L'analyse des types |
| [phpunit.dist.xml](../phpunit.dist.xml) | La suite complète |
| [phpunit.domain.xml](../phpunit.domain.xml) | Les tests sans framework |
| [infection/infection.json5](../infection/infection.json5) | Le test de mutation |
| [infection/phpunit.xml](../infection/phpunit.xml) | Les tests qu'il lance |
| [.php-cs-fixer.dist.php](../.php-cs-fixer.dist.php) | Le style du code |
| [.editorconfig](../.editorconfig) | Les réglages de l'éditeur |
| [.symfony.local.yaml](../.symfony.local.yaml) | L'outil `symfony`, non utilisé ici |
| [.gitignore](../.gitignore) | Ce que Git ignore |
| [.env](../.env) | Les valeurs par défaut |
| [.env.dev](../.env.dev) | Celles du développement |
| [.env.test](../.env.test) | Celles des tests |
| [bin/console](../bin/console) | Les commandes de Symfony |
| [bin/phpunit](../bin/phpunit) | Un lanceur de PHPUnit |

## `docs/`

| Fichier | Rôle |
|---|---|
| [formations/index.md](formations/index.md) | Le guide, et la liste des fiches |
| [base-de-donnees.md](base-de-donnees.md) | Les tables et la contrainte |
| [docker.md](docker.md) | L'image, les services, les variables |
| [ci-cd.md](ci-cd.md) | Les vérifications et la publication |
| [git.md](git.md) | Les branches et les commits |
| [versions.md](versions.md) | Paquets, images, nouveautés |
