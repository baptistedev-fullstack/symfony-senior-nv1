# AGENTS.md

Règles pour un assistant de code qui travaille sur ce dépôt. Le projet réserve des chambres d'hôtel avec Symfony 8.2, en architecture hexagonale. C'est un dépôt de formation : le code et la documentation doivent se lire facilement.

## Les commandes

Tout passe par l'image de développement. N'utilisez ni le PHP de la machine, ni l'outil `symfony` : la version et les extensions seraient différentes.

```bash
docker compose build app
docker compose run --rm app composer install
docker compose run --rm app composer test:domaine
docker compose run --rm app composer test
docker compose run --rm app composer qualite
docker compose run --rm app composer mutation
docker compose run --rm app php bin/console debug:autowiring clock
```

- Pendant le travail : `docker compose run --rm app vendor/bin/phpunit --filter NomDuTest`.
- Avant un commit : `composer test` et `composer qualite`, sans erreur ni dépréciation.
- Après un changement du serveur web ou de l'image : `docker build -t senior-nv1-prod .`, puis `bash tests/verifier-image.sh senior-nv1-prod`.
- `docker compose down` arrête la base de développement.

## Les couches

| Dossier | Contient | Peut utiliser |
|---|---|---|
| `src/Domain/` | Les règles de l'hôtel | PHP seulement |
| `src/Application/` | Les cas d'usage et les ports | `Domain`, `Psr\Clock\ClockInterface` |
| `src/Infrastructure/` | Web, console, Doctrine, journaux | Tout |

- [deptrac.yaml](deptrac.yaml) vérifie ces règles. N'y ajoutez pas d'exception : déplacez le code.
- Une règle de l'hôtel s'écrit dans `src/Domain/`. Un contrôleur, une commande ou un gabarit pose la question au domaine, il ne refait pas le calcul.
- Un refus est une classe sans message. Son texte est dans [RefusalMessages](src/Infrastructure/RefusalMessages.php).
- Une interface existe pour une ressource extérieure ou deux versions réelles. Un cas d'usage n'en a pas.
- Les attributs de Doctrine restent sur les classes `*Record` de `src/Infrastructure/Persistence/`.
- Si une règle est aussi écrite dans la base, un test de `tests/Contract/` compare les deux.
- Le schéma change seulement par une migration. Jamais `doctrine:schema:create` : il oublierait la contrainte `EXCLUDE`.

## Le style

- Interface, documentation, commentaires et messages de commit en français, avec les accents. Noms du code en anglais.
- Un commentaire explique un pourquoi, en une ou deux phrases. Il ne raconte pas le code.
- Une correction commence par un test qui échoue.
- Un changement ne contient que ce que la tâche demande.
- Commits : [docs/git.md](docs/git.md).

## La documentation

`tests/Docs/DocsConsistencyTest.php` compare la documentation au projet. Un fichier ajouté doit figurer dans [docs/arborescence.md](docs/arborescence.md). Un extrait de code doit être la copie exacte de sa source.

## La sécurité

- La référence d'une réservation en donne l'accès : jamais dans un journal, ni un message d'erreur.
- Ni session, ni JavaScript, ni style en ligne, ni ressource d'un autre site. La `Content-Security-Policy` de [docker/Caddyfile](docker/Caddyfile) bloque les trois derniers.
- Jamais de `.env.local` ni de clé privée dans un commit.

## En cas de doute

Lisez la version installée : `vendor/symfony/<paquet>/CHANGELOG.md`, `config/reference.php`, et les commandes `debug:` et `lint:` de la console.
