# Git

Les bases (commit, branche, index, pull request) sont dans [la fiche du premier niveau](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/08-git.md). Voici ce qui est propre à ce projet.

## Les branches

| Branche | Rôle |
|---|---|
| `main` | Doit rester en état de marche. Une arrivée publie une image si la CI réussit ([ci-cd.md](ci-cd.md)) |
| `feat/reservations-hotel` | La construction de ce niveau |

Une branche sert à un seul sujet, et rejoint `main` par une pull request, une fois la CI verte.

## Les messages de commit

Ils suivent la convention [Conventional Commits](https://www.conventionalcommits.org/fr/v1.0.0/) : un type, deux points, puis ce que fait le changement.

| Type | Usage | Exemple tiré de l'historique |
|---|---|---|
| `feat` | Une fonction de plus | `feat: ajoute les cas d'usage et leurs ports` |
| `fix` | Une correction | `fix: refuse les dates inexactes et les paramètres ajoutés à l'adresse` |
| `refactor` | Le code change, pas le comportement | `refactor: réunit le prix et l'heure de l'hôtel dans le domaine` |
| `ci` | Les vérifications automatiques | `ci: vérifie l'architecture, la mutation, la course et les failles de l'image` |
| `docs` | La documentation | `docs: ajoute la documentation de formation` |

## Lire l'histoire du projet

```bash
git log --oneline --reverse
```

L'ordre des commits suit l'architecture, du centre vers l'extérieur :

1. les règles, sans aucun framework ;
2. les cas d'usage et leurs ports, testés avec une base en mémoire ;
3. PostgreSQL ;
4. le web et la console ;
5. l'image, la course et la CI.

C'est un effet concret de l'isolation : **les règles étaient écrites et testées avant que la base existe**. Pour voir le projet à ce moment-là, cherchez le commit des cas d'usage :

```bash
git log --oneline --grep="et leurs ports"
```

Puis `git switch --detach` suivi de son identifiant, et `git switch main` pour revenir.

## Ce qui n'est jamais commité

| Fichier | Pourquoi |
|---|---|
| `.env.local` et ses variantes | Vos valeurs personnelles |
| `config/secrets/**/*.decrypt.private.php` | Une clé qui ouvre les secrets chiffrés de Symfony. Le projet n'en a pas, mais la règle est là |
| `vendor/`, `var/` | Ils se refont avec une commande |
| `hotel.env` | Les secrets de production. Le [README](../README.md#démarrage-avec-limage-publiée) le crée hors du dépôt |

Les règles sont dans [.gitignore](../.gitignore). Les fichiers [.env](../.env), [.env.dev](../.env.dev) et [.env.test](../.env.test) sont commités : ils ne contiennent que des valeurs de développement, donc publiques. L'image de production refuse leurs valeurs de `APP_SECRET` ([docker.md](docker.md#le-refus-de-démarrer)).

Un secret commité par erreur reste dans l'historique, même supprimé ensuite. Il faut le remplacer, pas seulement l'effacer.
