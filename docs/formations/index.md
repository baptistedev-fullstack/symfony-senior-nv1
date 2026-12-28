# Le guide de formation

Ce niveau apprend à **choisir une architecture, à la tenir et à la défendre**. Les fiches se lisent dans l'ordre. Le code est à côté, et chaque fiche dit où le voir.

## Ce que vous saurez expliquer

- Que gagne-t-on à séparer le métier du framework, et combien cela coûte-t-il ?
- À qui appartient une interface : à celui qui l'utilise, ou à celui qui la remplit ?
- Pourquoi une réservation existe-t-elle ici en deux classes ?
- Comment empêcher une dépendance interdite, autrement que par la bonne volonté ?
- Comment prouver qu'une fausse base en mémoire se comporte comme la vraie ?
- Que se passe-t-il quand 50 personnes veulent la dernière chambre au même instant ?
- Quand cette architecture est-elle une mauvaise idée ?

## L'ordre de lecture

| Fiche | Titre | Ce qu'elle répond |
|---|---|---|
| [1](01-pourquoi-isoler-le-metier.md) | Pourquoi isoler le métier | Les trois couches, le sens des flèches, le prix à payer |
| [2](02-le-domaine.md) | Le domaine | Objets valeur, créer ou relire, temps et argent |
| [3](03-ports-et-cas-d-usage.md) | Les ports et les cas d'usage | Une interface seulement quand elle a une raison |
| [4](04-entites-separees.md) | Des entités séparées | Deux classes, un traducteur, et le champ oublié |
| [5](05-web-et-console.md) | Le web et la console | Deux entrées, une double validation, des messages |
| [6](06-regles-de-dependance.md) | Les règles de dépendance | Deptrac, et une faute à provoquer |
| [7](07-tester-une-architecture.md) | Tester une architecture | Doublures, contrats, mutation |
| [8](08-la-derniere-chambre.md) | La dernière chambre | Contrainte, interblocage, verrou, course |
| [9](09-defendre-ce-choix.md) | Défendre ce choix | Les questions d'un entretien |

Les fiches 1 à 5 suivent le code du centre vers l'extérieur. Les fiches 6 à 8 donnent les preuves. La fiche 9 reprend tout, du point de vue de quelqu'un qui n'est pas d'accord.

## Le trajet d'une réservation

Une personne envoie le formulaire. Suivez les couches : la demande entre par le web, traverse un cas d'usage, passe par le métier, puis ressort vers la base.

```mermaid
sequenceDiagram
    actor P as Personne
    box Infrastructure
        participant W as BookingController
        participant D as DoctrineBookings
    end
    box Application
        participant U as BookRoom
    end
    box Domain
        participant M as Booking
    end
    participant S as PostgreSQL

    P->>W: POST /reserver/double
    W->>U: BookingRequest
    U->>D: takenRooms(séjour), par le port Bookings
    D->>S: SELECT
    S-->>U: les chambres occupées
    U->>M: confirm(chambre 11…)
    M-->>U: une réservation, ou un refus
    U->>D: add(réservation)
    D->>S: verrouille la chambre, puis INSERT
    alt la chambre vient d'être prise
        S-->>D: contrainte non respectée
        D-->>U: RoomAlreadyTaken
        U->>U: essaie la chambre suivante
    else elle est libre
        S-->>U: enregistrée
    end
    U-->>W: la réservation
    W-->>P: 303, vers la page de la réservation
```

| Étape | Où le voir |
|---|---|
| Le contrôleur lit la saisie et construit une demande | [BookingController](../../src/Infrastructure/Web/BookingController.php), [fiche 5](05-web-et-console.md) |
| Le cas d'usage cherche une chambre libre | [BookRoom](../../src/Application/BookRoom.php), [fiche 3](03-ports-et-cas-d-usage.md) |
| Le métier applique ses règles et fige le prix | [Booking](../../src/Domain/Booking.php), [Stay](../../src/Domain/Stay.php), [fiche 2](02-le-domaine.md) |
| L'adaptateur traduit la réservation en ligne de table | [BookingTranslator](../../src/Infrastructure/Persistence/BookingTranslator.php), [fiche 4](04-entites-separees.md) |
| La base refuse un chevauchement | [DoctrineBookings](../../src/Infrastructure/Persistence/DoctrineBookings.php), [fiche 8](08-la-derniere-chambre.md) |

La commande `app:booking:create` suit le même trajet : la lecture de la saisie et la réponse changent, et la limite d'envois par heure ne vaut que pour le web.

## Le vocabulaire

| Mot | Sens ici |
|---|---|
| Métier, ou domaine | Les règles de l'hôtel, qui existeraient sans ordinateur |
| Cas d'usage | Une action qu'une personne demande : chercher, réserver, annuler |
| Port | Une interface que l'application déclare pour obtenir un service de l'extérieur |
| Adaptateur | Une classe qui relie l'extérieur à l'application : elle remplit un port, ou appelle un cas d'usage |
| Refus | Une règle du métier qui dit non. Ce n'est pas une panne |
| Record | Une ligne de table, vue par Doctrine |

## Les documents autour

| Document | Contenu |
|---|---|
| [README](../../README.md) | Démarrer, les pages, les limites |
| [arborescence.md](../arborescence.md) | Chaque dossier et fichier |
| [base-de-donnees.md](../base-de-donnees.md) | Les tables et la contrainte |
| [docker.md](../docker.md) | L'image, les services, les variables |
| [ci-cd.md](../ci-cd.md) | Les vérifications et la publication |
| [git.md](../git.md) | Les branches et les commits |
| [versions.md](../versions.md) | Paquets, images, nouveautés |
