# Docker

Deux fichiers Compose, pour deux usages :

| Fichier | Usage | Code |
|---|---|---|
| [compose.yaml](../compose.yaml) | Développer, et lancer la CI | Votre dossier, monté dans le conteneur |
| [compose.prod.yaml](../compose.prod.yaml) | Lancer l'image publiée | Celui de l'image |

Leurs projets Compose ont deux noms, `senior-nv1` et `senior-nv1-prod` : ils ne partagent ni conteneur ni volume.

## L'image

Le [Dockerfile](../Dockerfile) a quatre étapes (*stages*). Chacune part d'une autre et n'emporte que ce qu'il lui faut.

| Étape | Rôle |
|---|---|
| `base` | FrankenPHP et les extensions PHP `intl`, `pdo_pgsql` et `opcache` |
| `dev` | Avec Composer et `pcov`, qui mesure la couverture. Sans le code |
| `build` | Installe les dépendances de production et prépare le cache |
| `production` | Reçoit seulement `/app` de l'étape `build` |

Sans option, `docker build` construit la dernière : `production`. Elle pèse environ 760 Mo, dont 38 pour le site. Le reste vient de PHP et du système.

**Ce que l'image ne contient pas** : Composer, les tests, Deptrac, la documentation, Git et les fichiers `.env` du dépôt. [.dockerignore](../.dockerignore) écarte d'avance les fichiers locaux.

**Aucun secret n'est copié dans l'image.** Ils arrivent au démarrage, par les variables. Le cache est préparé avec des valeurs factices et reconnaissables. [verifier-image.sh](../tests/verifier-image.sh) prouve qu'il n'en reste aucune.

### Le mode worker

FrankenPHP garde ici l'application chargée en mémoire entre deux requêtes : c'est le **mode worker**. Le démarrage de Symfony n'est payé qu'une fois. En échange, un service vit longtemps et ne doit rien retenir d'une requête à l'autre. Les cas d'usage sont `readonly` : ils n'ont rien à retenir.

Le [niveau précédent](https://github.com/baptistedev-fullstack/symfony-junior-plus-plus-nv5) compare ce mode au mode classique. Pour revenir au mode classique, donnez une valeur vide à `FRANKENPHP_CONFIG`.

## La production

Quatre services, dans l'ordre où ils démarrent :

| Service | Rôle | Attend |
|---|---|---|
| `database` | PostgreSQL. Aucun port ouvert vers la machine | |
| `migrate` | Joue les migrations, puis s'arrête | Que la base réponde |
| `install` | Ajoute les chambres, puis s'arrête | Que `migrate` ait réussi |
| `app` | Le site, sur le port 8080 de votre machine seulement | Que `install` ait réussi |

Si une migration échoue, le site ne démarre pas. Il ne la joue pas lui-même : deux conteneurs lancés ensemble migreraient en même temps.

## Les protections du conteneur

Si une faille permettait d'exécuter du code dans le conteneur, ces réglages en limiteraient les effets :

| Réglage | Effet |
|---|---|
| Utilisateur 10001 | Le site ne tourne pas en `root`, le compte qui peut tout |
| `read_only: true` | Le disque du conteneur ne s'écrit pas |
| `tmpfs` | Quatre dossiers en mémoire, où le site peut écrire |
| `cap_drop: [ALL]` | Aucun droit spécial du système |
| `no-new-privileges` | Un programme ne peut pas en gagner en se lançant |

## Les variables

Ce que lit `compose.prod.yaml`, depuis le fichier `../hotel.env` du [README](../README.md#démarrage-avec-limage-publiée) ou depuis le terminal :

| Variable | Valeur par défaut | Rôle |
|---|---|---|
| `APP_SECRET` | **obligatoire** | Le secret de Symfony, 32 octets au moins : `openssl rand -hex 32` |
| `POSTGRES_PASSWORD` | **obligatoire** | Le mot de passe de la base, en lettres et chiffres : `openssl rand -hex 24` |
| `IMAGE` | `ghcr.io/baptistedev-fullstack/symfony-senior-nv1:latest` | L'image à lancer |
| `APP_PORT` | `8080` | Le port sur votre machine |
| `SITE_URL` | `http://127.0.0.1:${APP_PORT:-8080}` | L'adresse publique du site. Tout autre hôte est refusé, sauf les deux adresses locales |
| `SYMFONY_TRUSTED_PROXIES` | aucune | L'adresse du proxy, obligatoire si `SITE_URL` est en `https` |
| `BOOKING_LIMIT` | `10` | Envois du formulaire par heure et par adresse IP |
| `PROD_DATABASE_URL` | `postgresql://app:${POSTGRES_PASSWORD}@database:5432/app?serverVersion=16&charset=utf8` | L'adresse complète de la base |
| `FRANKENPHP_CONFIG` | `worker ./public/index.php` | Le mode worker. Vide : le mode classique |

**Pourquoi `PROD_DATABASE_URL` et non `DATABASE_URL` ?** Sans `COMPOSE_ENV_FILES`, Compose lit le fichier `.env` du dépôt, qui contient l'adresse de la base de développement. Un autre nom évite la confusion. Même raison pour `SITE_URL`, qui devient `DEFAULT_URI` dans le conteneur.

**Le mot de passe de la base est retenu à la première création du volume.** Le changer ensuite dans le fichier empêche le site de se connecter.

## Le refus de démarrer

Avant le serveur, [entrypoint.sh](../docker/entrypoint.sh) lance [verifier-environnement.php](../docker/verifier-environnement.php). S'il manque une valeur, ou si elle est dangereuse, le conteneur s'arrête avec le code 1 et une phrase par problème :

```bash
docker run --rm --platform linux/amd64 ghcr.io/baptistedev-fullstack/symfony-senior-nv1:latest
```

```text
Démarrage refusé, l’environnement du conteneur n’est pas bon.
  - APP_SECRET : est absente ou vide.
  - DATABASE_URL : est absente ou vide.
  - DEFAULT_URI : est absente ou vide.
```

Mieux vaut un site qui ne démarre pas qu'un site mal réglé. Le script refuse aussi un secret écrit dans le dépôt, car il est public. Il ne répète jamais une valeur : elle finirait dans les journaux.

## L'hôte est contrôlé

Le site n'écoute que sur votre machine (`127.0.0.1`). On pourrait croire que cela suffit. Non : **votre navigateur est aussi sur votre machine**, et il ouvre des pages venues d'ailleurs.

L'attaque s'appelle le ***DNS rebinding***, ou « changement d'adresse ». Le DNS est l'annuaire qui donne l'adresse d'un nom.

1. Vous ouvrez une page piégée, sur `pirate.example:8080`, le même port que votre site.
2. Son auteur change l'annuaire : `pirate.example` désigne maintenant `127.0.0.1`.
3. Pour le navigateur, rien n'a changé : même nom, donc même site. La page a le droit de lire les réponses.
4. Ces réponses viennent maintenant de votre site d'hôtel.

La protection contre les formulaires d'un autre site n'y voit rien : l'origine annoncée et l'hôte demandé portent le même nom, `pirate.example`. La page pourrait donc aussi réserver.

Le navigateur écrit dans l'en-tête `Host` le nom qu'il croit visiter. [framework.yaml](../config/packages/framework.yaml) n'accepte que celui de `SITE_URL` et les deux adresses locales :

```yaml
trusted_hosts: ['%env(host_pattern:DEFAULT_URI)%', '^127\.0\.0\.1$', '^localhost$']
```

Tout autre nom reçoit une erreur 400. Pour voir la différence :

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8080/sante/pret
curl -s -o /dev/null -w '%{http_code}\n' -H 'Host: pirate.example' http://127.0.0.1:8080/sante/pret
```

La première ligne répond `200`, la seconde `400`.

- **Un site servi sous deux noms** doit déclarer le second dans `config/packages/framework.yaml` : `SITE_URL` n'en porte qu'un.
- **Les fichiers de `public/`, comme `style.css`, répondent à tous les hôtes.** Caddy les sert sans passer par Symfony. Ils sont publics, il n'y a rien à y lire.

## Derrière un proxy HTTPS

Le conteneur ne parle que HTTP. Sur internet, un **proxy** se place devant lui : il reçoit les visiteurs en HTTPS et transmet leurs demandes. Pour le conteneur, toutes viennent alors de l'adresse du proxy.

- `SITE_URL` donne l'adresse publique, en `https://`.
- `SYMFONY_TRUSTED_PROXIES` donne l'adresse ou le sous-réseau exact du proxy. Symfony croit alors ses en-têtes `X-Forwarded-For` (l'adresse du visiteur), `X-Forwarded-Proto` et `X-Forwarded-Port`.

Sans la seconde, **le conteneur refuse de démarrer** si l'adresse est en `https` : tous les visiteurs partageraient une seule limite d'envois. Il refuse aussi un sous-réseau `/0`, qui ferait confiance à tout le monde : chacun pourrait alors s'inventer une adresse IP.

Le proxy doit faire deux choses, que le conteneur ne peut pas vérifier :

- **transmettre l'en-tête `Host` tel quel** : un autre nom serait refusé par une erreur 400 ;
- **remplacer** les en-têtes `X-Forwarded-*` reçus du visiteur, et non les compléter.

**Pourquoi `X-Forwarded-Host` est-il ignoré ?** Certains proxys y écrivent l'hôte d'origine. Si Symfony le croyait, il le contrôlerait à la place de `Host`. Or une page piégée peut écrire cet en-tête elle-même, si le proxy le laisse passer.

## Les journaux

```bash
docker compose logs app
```

Le [Caddyfile](../docker/Caddyfile) et [RedactSecrets](../src/Infrastructure/Logging/RedactSecrets.php) masquent la référence, le nom, l'adresse IP et les paramètres de l'adresse avant l'écriture :

```text
"uri":"/reservations/…"
```

Le Caddyfile couvre ce qu'écrit le serveur, `RedactSecrets` ce qu'écrit Symfony. Les deux sont nécessaires.

## La santé du site

| Adresse | Question | Qui la pose |
|---|---|---|
| `/sante/vivant` | PHP répond-il ? | Docker, toutes les dix secondes (`HEALTHCHECK`) |
| `/sante/pret` | La base répond-elle aussi ? | Vous, ou un outil de surveillance |

Docker ne pose que la première. Si la base tombe, le site n'est pas malade : le relancer ne réparerait rien.

### Si la base redémarre

Chaque worker garde sa connexion à la base. Quand la base redémarre, ces connexions sont mortes, et un worker ne l'apprend qu'en répondant à un visiteur : il donne une erreur 500, puis ouvre une nouvelle connexion. **Chaque worker peut donc échouer, une seule fois**, parfois bien après le redémarrage.

`/sante/pret` répond « ok » avant la fin de ces erreurs. Cette page essaie une seconde fois avec une connexion neuve, ce que les autres pages ne font pas.

Mesuré avec 16 workers, dont 9 avaient une connexion ouverte : `/sante/pret` répond « ok », puis 7 recherches sur 240 donnent une erreur 500. C'est une limite acceptée, car un redémarrage est rare. Pour l'éviter après un redémarrage prévu, relancez aussi le site : `docker compose restart app`. Le [niveau précédent](https://github.com/baptistedev-fullstack/symfony-junior-plus-plus-nv5/blob/main/docs/formations/03-classique-ou-worker.md) montre un nouvel essai sur une page choisie.

## Le développement

Dans [compose.yaml](../compose.yaml), PHP vient de l'étape `dev`. Toute commande passe par lui :

```bash
docker compose run --rm app php bin/console app:rooms:search 2027-03-12 2027-03-15 --guests=2
```

`--rm` supprime le conteneur à la fin. La base, elle, continue de tourner : `docker compose down` l'arrête. Docker lui choisit un port libre sur votre machine, que donne `docker compose port database 5432`.
