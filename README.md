# Symfony Senior Nv1 : des réservations d'hôtel en architecture hexagonale

Seizième niveau du parcours de formation Symfony, et premier du palier Senior. Le projet réserve des chambres d'hôtel : on cherche des dates, on choisit une catégorie, on reçoit une référence qui permet de revoir et d'annuler la réservation. Les mêmes actions existent sur le web et dans la console.

L'application est volontairement petite. Le sujet est **la façon de ranger le code**. Dans une **architecture hexagonale**, les règles du métier (ici, celles de l'hôtel) sont au centre. Elles ne connaissent ni Symfony, ni la base de données, ni le web. Ce sont ces outils qui s'adaptent au métier, et non l'inverse.

```mermaid
flowchart LR
    V[Navigateur] --> W
    T[Terminal] --> C

    subgraph INF[Infrastructure : Symfony, Doctrine]
        W[Contrôleurs]
        C[Commandes]
        D[DoctrineBookings<br/>DoctrineRooms]
        R[RandomBookingReferences]

        subgraph APP[Application]
            U[Cas d'usage<br/>BookRoom, CancelBooking…]
            P([Ports<br/>Bookings, Rooms,<br/>BookingReferences])

            subgraph DOM[Domain]
                B[Booking, Stay, Money,<br/>RoomCategory, refus]
            end
        end
    end

    W --> U
    C --> U
    U --> B
    U --> P
    D -. remplit .-> P
    R -. remplit .-> P
    D --> S[(PostgreSQL)]
```

Trois affirmations, et leur preuve :

| Affirmation | Preuve |
|---|---|
| Le métier fonctionne sans framework | `composer test:domaine` teste les règles et les cas d'usage sans charger une seule classe de Symfony ou de Doctrine |
| Une dépendance dans le mauvais sens est refusée | `composer architecture` lance Deptrac, et [LayersTest](tests/Infrastructure/LayersTest.php) vérifie que chaque fichier de `src/` est dans une couche. Seule une seconde classe écrite dans `src/Kernel.php` passerait inaperçue. Une faute fait échouer la CI |
| Deux personnes n'obtiennent jamais la même chambre aux mêmes dates | Une contrainte de PostgreSQL l'interdit ([fiche 8](docs/formations/08-la-derniere-chambre.md)). [tests/verifier-course.sh](tests/verifier-course.sh) le montre : il envoie 50 demandes simultanées pour la dernière chambre : 1 acceptée, 49 refus clairs |

Commencez par [le guide de formation](docs/formations/index.md). Si vous n'avez qu'une heure, lisez [la fiche 1](docs/formations/01-pourquoi-isoler-le-metier.md), puis [la fiche 9](docs/formations/09-defendre-ce-choix.md), qui dit aussi quand ne pas faire tout cela.

## Prérequis

- Connaître Symfony, Doctrine, les tests et Docker Compose, par exemple avec le [niveau précédent](https://github.com/baptistedev-fullstack/symfony-junior-plus-plus-nv5). Ils ne sont pas réexpliqués ici.
- Docker avec Docker Compose 2.24 ou plus, `git` et `openssl`. PHP et Composer ne sont pas nécessaires : ils sont dans l'image de développement.

Les commandes sont écrites pour un terminal `bash` ou `zsh`. Sous Windows, utilisez WSL (non essayé).

## Démarrage avec l'image publiée

Une **image** est un paquet qui contient le site, son serveur web et PHP. Celle de ce projet est publiée sur GHCR, le registre d'images de GitHub : vous n'avez rien à construire.

**1. Récupérer le dépôt.**

```bash
git clone https://github.com/baptistedev-fullstack/symfony-senior-nv1.git
cd symfony-senior-nv1
```

**2. Tirer deux secrets au hasard**, dans un fichier à côté du dépôt, lisible par vous seul. Hors du dépôt, il ne peut pas être commité par erreur.

```bash
( umask 077; printf 'APP_SECRET=%s\nPOSTGRES_PASSWORD=%s\n' "$(openssl rand -hex 32)" "$(openssl rand -hex 24)" > ../hotel.env )
```

**3. Dire à Docker Compose quels fichiers lire**, pour ce terminal. Refaites cette ligne dans chaque nouveau terminal : sans elle, Compose lirait `compose.yaml`, le projet de développement.

```bash
export COMPOSE_ENV_FILES=../hotel.env COMPOSE_FILE=compose.prod.yaml
```

**4. Démarrer.**

```bash
docker pull --platform linux/amd64 ghcr.io/baptistedev-fullstack/symfony-senior-nv1:latest
docker compose up -d --wait
```

L'image n'existe que pour les processeurs `amd64` (Intel et AMD). Sur un Mac récent (Apple Silicon), l'option `--platform linux/amd64` est nécessaire : Docker exécute alors l'image en l'**émulant**, c'est-à-dire en traduisant ses instructions. Pour une image adaptée à votre machine, voir [Construire l'image soi-même](#construire-limage-soi-même).

Compose lance dans l'ordre la base, la création des tables, l'installation des chambres, puis le site.

**5. Réserver sur le web.** Ouvrez <http://127.0.0.1:8080>, choisissez des dates et une catégorie, donnez un nom. La page de la réservation affiche sa référence.

**6. Réserver dans la console.** Les dates doivent être à venir, dans un an au plus : adaptez-les.

```bash
docker compose exec app php bin/console app:rooms:search 2027-03-12 2027-03-15 --guests=2
docker compose exec app php bin/console app:booking:create 2027-03-12 2027-03-15 double "Ada Martin" --guests=2
```

```text
Réservation MVB7-6JYT-84B2-EQ3R : catégorie double, chambre 11, du 12/03/2027 au 15/03/2027, 360,00 €.
```

Votre référence sera différente, car elle est tirée au hasard. Ouvrez `http://127.0.0.1:8080/reservations/` suivi de votre référence : la réservation faite dans la console est aussi sur le web. Pour l'annuler, remplacez la référence :

```bash
docker compose exec app php bin/console app:booking:cancel MVB7-6JYT-84B2-EQ3R
```

Si le port 8080 est pris, ajoutez `APP_PORT=8090` dans `../hotel.env`, puis relancez `docker compose up -d --wait`. Les autres variables sont dans [docker.md](docs/docker.md#les-variables).

### Arrêter

```bash
docker compose down
```

Les réservations restent dans un volume : `docker compose up -d --wait` les retrouve. `docker compose down --volumes` efface tout, sans retour possible.

### Construire l'image soi-même

```bash
docker build -t senior-nv1-prod .
echo 'IMAGE=senior-nv1-prod' >> ../hotel.env
docker compose up -d --wait
```

## Démarrage pour développer

Prenez un **nouveau terminal**, sans la ligne `export` précédente. PHP tourne dans l'image de développement, et votre dossier y est monté : un fichier modifié est lu aussitôt.

```bash
docker compose build app
docker compose run --rm app composer install
docker compose run --rm app composer test:domaine
docker compose run --rm app composer test
docker compose run --rm app composer qualite
```

| Commande | Ce qu'elle fait |
|---|---|
| `composer test:domaine` | Les règles et les cas d'usage, sans framework ni base |
| `composer test` | Crée la base de test, joue les migrations, compare le schéma aux entités, puis lance la suite complète |
| `composer architecture` | Deptrac : qui a le droit d'utiliser quoi |
| `composer qualite` | Style, configuration, PHPStan, puis Deptrac |
| `composer mutation` | Infection : modifie le métier et vérifie qu'un test échoue |

Pour voir le site avec votre code, sur <http://127.0.0.1:8000> :

```bash
docker compose run --rm app php bin/console doctrine:migrations:migrate --no-interaction
docker compose run --rm app php bin/console app:hotel:install
docker compose run --rm -p 127.0.0.1:8000:80 -e SERVER_NAME=:80 app
```

La dernière commande garde le terminal : `Ctrl+C` l'arrête.

## Les pages

| Adresse | Méthodes | Rôle |
|---|---|---|
| `/` | `GET` | Chercher une chambre. Les dates sont dans l'adresse, qui peut donc se partager |
| `/reserver/{category}` | `GET`, `POST` | Voir l'offre, donner un nom, réserver |
| `/reservations/{reference}` | `GET` | Revoir une réservation |
| `/reservations/{reference}/annuler` | `POST` | L'annuler |
| `/sante/vivant` | `GET`, `HEAD` | PHP répond |
| `/sante/pret` | `GET`, `HEAD` | La base répond aussi |

## Les règles de l'hôtel

- On réserve une **catégorie**. L'hôtel attribue la chambre libre au plus petit numéro.
- Un séjour dure de 1 à 30 nuits. L'arrivée est aujourd'hui au plus tôt, dans un an au plus tard. « Aujourd'hui » est le jour à Paris.
- Le jour du départ est libre pour une autre arrivée.
- Le prix total est figé à la réservation : un nouveau tarif ne le change pas.
- On annule jusqu'à 15 h, heure de Paris, deux jours avant l'arrivée. Une réservation annulée libère sa chambre.

## Limites connues

**Le choix d'architecture**

- **Pour un projet de cette taille, une application Symfony classique suffirait.** L'architecture est ici le sujet, pas une nécessité. Voir [la fiche 9](docs/formations/09-defendre-ce-choix.md#quand-sen-passer).

**L'application**

- **Une personne peut bloquer des chambres**, car il n'y a ni compte ni paiement. La limite de 10 envois du formulaire par heure et par adresse IP ne fait que la freiner. La console n'a pas de limite.
- **Cette limite n'est pas exacte.** Des envois simultanés lisent le même compteur et peuvent la dépasser. En IPv6, toutes les adresses d'un même réseau `/64` partagent un compteur, car une personne en dispose souvent d'un entier : des voisins de réseau peuvent donc se gêner.
- **Un envoi refusé compte aussi dans la limite**, même s'il vient d'un autre site. Une page piégée peut donc épuiser les 10 envois d'un visiteur, qui ne pourra plus réserver pendant une heure au plus. Elle ne peut pas réserver à sa place.
- **Quiconque a la référence peut voir et annuler la réservation.** Elle est tirée au hasard, impossible à deviner en pratique. Ne la partagez pas.
- **Deux annulations vraiment simultanées peuvent réussir toutes les deux.** Le résultat est le même, la réservation est annulée, mais la seconde personne ne lit pas « déjà annulée ». Voir [la fiche 8](docs/formations/08-la-derniere-chambre.md#ce-qui-nest-pas-protégé).

**L'image et la CI**

- **Après un redémarrage de la base, des visiteurs peuvent voir une erreur 500.** `/sante/pret` répond déjà « ok », mais chaque worker peut encore échouer une fois, puis se répare seul. Voir [docker.md](docs/docker.md#si-la-base-redémarre).
- **`amd64` seulement.** Sur un Mac récent, il faut `--platform linux/amd64`.
- **Le scan de failles ne voit pas PHP.** PHP est compilé dans l'image de base, et Trivy, l'outil de scan, ne le reconnaît pas. Une faille de PHP ne serait donc pas signalée. Voir [ci-cd.md](docs/ci-cd.md#ce-que-le-scan-ne-voit-pas).
- **Un commit de `main` peut rester sans image `sha-…`**, si plusieurs arrivent de près. Voir [ci-cd.md](docs/ci-cd.md#latest-et-sha-).

**Hors sujet à ce niveau** : paiement, comptes, emails, plusieurs hôtels, administration des chambres, tarifs variables, modification d'un séjour, API.

## Documentation

| Document | Contenu |
|---|---|
| [Le guide](docs/formations/index.md) | L'ordre de lecture et le trajet d'une réservation |
| [1. Pourquoi isoler le métier](docs/formations/01-pourquoi-isoler-le-metier.md) | Ce qu'on gagne, ce qu'on paie, le sens des flèches |
| [2. Le domaine](docs/formations/02-le-domaine.md) | Objets valeur, règles, temps et argent |
| [3. Les ports et les cas d'usage](docs/formations/03-ports-et-cas-d-usage.md) | À qui appartient une interface, et quand s'en passer |
| [4. Des entités séparées](docs/formations/04-entites-separees.md) | Le métier d'un côté, la ligne en base de l'autre, un traducteur entre les deux |
| [5. Le web et la console](docs/formations/05-web-et-console.md) | Deux entrées, les mêmes cas d'usage |
| [6. Les règles de dépendance](docs/formations/06-regles-de-dependance.md) | Lire `deptrac.yaml`, provoquer une faute |
| [7. Tester une architecture](docs/formations/07-tester-une-architecture.md) | Sans framework, par contrat, par mutation |
| [8. La dernière chambre](docs/formations/08-la-derniere-chambre.md) | Contrainte, interblocage, verrou, course |
| [9. Défendre ce choix](docs/formations/09-defendre-ce-choix.md) | Les questions d'un entretien, et leurs réponses |
| [arborescence.md](docs/arborescence.md) | Chaque dossier et fichier |
| [base-de-donnees.md](docs/base-de-donnees.md) | Les tables, la contrainte, les migrations |
| [docker.md](docs/docker.md) | L'image, les services, les variables |
| [ci-cd.md](docs/ci-cd.md) | Les vérifications et la publication |
| [git.md](docs/git.md) | Les branches, les commits, ce qui n'est jamais commité |
| [versions.md](docs/versions.md) | Paquets, images, nouveautés |

## Navigation dans le parcours

- Niveau précédent : [symfony-junior-plus-plus-nv5](https://github.com/baptistedev-fullstack/symfony-junior-plus-plus-nv5), un raccourcisseur d'URL livré et surveillé.
- Niveau suivant : [symfony-senior-nv2](https://github.com/baptistedev-fullstack/symfony-senior-nv2), un suivi de dépenses en CQRS.

## Licence

MIT, voir [LICENSE](LICENSE).
