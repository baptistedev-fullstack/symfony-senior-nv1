<?php

namespace App\Tests\Docs;

use App\Domain\Refusal\Refusal;
use App\Domain\Stay;
use App\Infrastructure\Console\InstallHotelCommand;
use App\Infrastructure\RefusalMessages;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * La documentation reste fidèle au projet : liens, extraits de code, ports, refus, couches, versions, variables et étapes de la CI
 * sont comparés à la source. Seul le test des routes démarre l'application.
 */
final class DocsConsistencyTest extends KernelTestCase
{
    private const ROOT = __DIR__.'/../..';

    private const CONCEPT_FILES = [
        '01-pourquoi-isoler-le-metier.md',
        '02-le-domaine.md',
        '03-ports-et-cas-d-usage.md',
        '04-entites-separees.md',
        '05-web-et-console.md',
        '06-regles-de-dependance.md',
        '07-tester-une-architecture.md',
        '08-la-derniere-chambre.md',
        '09-defendre-ce-choix.md',
    ];

    private const DIRECTORIES = ['.github', 'bin', 'config', 'docker', 'docs', 'infection', 'public', 'src', 'templates', 'tests', 'translations'];

    /** Cités sans être dans le dépôt : absents exprès, nom d'un paquet, propres à une machine, ou créés par une commande. */
    private const NOT_IN_THE_REPOSITORY = ['src/Entity', 'src/Services', 'infection/infection', '.env.local', '.env.local.php', 'infection/infection.log'];

    public function testRequiredDocsExist(): void
    {
        foreach (['README', 'docs/arborescence', 'docs/versions', 'docs/base-de-donnees', 'docs/docker', 'docs/ci-cd', 'docs/git', 'docs/formations/index'] as $name) {
            self::assertFileExists(self::ROOT."/$name.md");
        }
        self::assertSame(self::CONCEPT_FILES, array_map(basename(...), glob(self::ROOT.'/docs/formations/0?-*.md') ?: []));
    }

    // --- Liens, fichiers cités et extraits de code.

    public function testLinksAndAnchorsResolve(): void
    {
        $checked = 0;
        $broken = [];
        foreach ($this->markdownFiles() as $file) {
            foreach ($this->links($file) as $link) {
                ++$checked;
                [$path, $anchor] = explode('#', $link, 2) + [1 => ''];
                $target = '' === $path ? $file : \dirname($file).'/'.$path;
                if (!file_exists($target) || ('' !== $anchor && !\in_array($anchor, $this->anchors($target), true))) {
                    $broken[] = $this->fromRoot($file).' -> '.$link;
                }
            }
        }

        self::assertGreaterThan(0, $checked);
        self::assertSame([], $broken);
    }

    /** Un chemin écrit en `code`, sans lien, existe aussi. */
    public function testFilesCitedAsCodeExist(): void
    {
        $checked = 0;
        $missing = [];
        foreach ($this->markdownFiles() as $file) {
            preg_match_all('/`([^`\n]+)`/', $this->withoutFences($file), $matches);
            foreach (array_unique($matches[1]) as $code) {
                $isPath = 1 === preg_match('~^(?:'.implode('|', array_map(preg_quote(...), self::DIRECTORIES)).')/[\w./-]*$~', $code);
                $isRootFile = 1 === preg_match('~^(?:[\w.-]+\.(?:yaml|php|json|lock|md|neon|xml)|\.env[\w.]*|Dockerfile|LICENSE)$~', $code);
                if (!$isPath && !$isRootFile || \in_array($code, self::NOT_IN_THE_REPOSITORY, true)) {
                    continue;
                }
                ++$checked;
                if (!file_exists(self::ROOT.'/'.$code)) {
                    $missing[] = $this->fromRoot($file).' : '.$code;
                }
            }
        }

        self::assertGreaterThan(0, $checked);
        self::assertSame([], $missing);
    }

    public function testEveryConceptFileLinksToProjectCode(): void
    {
        foreach (self::CONCEPT_FILES as $name) {
            $links = $this->links(self::ROOT.'/docs/formations/'.$name);
            self::assertNotEmpty(preg_grep('~^\.\./\.\./(?!docs/|README)~', $links), "$name ne renvoie vers aucun fichier du projet.");
        }
    }

    /**
     * Un extrait PHP, YAML ou SQL est copié d'un fichier que la même page met en lien. Une ligne « … » marque une coupe. Ce qui
     * n'est pas dans le projet commence par « Exemple ».
     */
    public function testCodeExcerptsAreCopiedFromTheSource(): void
    {
        $checked = 0;
        foreach ($this->markdownFiles() as $file) {
            $sources = [];
            foreach ($this->links($file) as $link) {
                $path = \dirname($file).'/'.strtok($link, '#');
                if (is_file($path) && !str_ends_with($path, '.md')) {
                    $sources[] = self::squash((string) file_get_contents($path));
                }
            }

            preg_match_all('/^```(?:php|yaml|sql)\n(.*?)^```/ms', self::contents($file), $excerpts);
            foreach ($excerpts[1] as $excerpt) {
                if (1 === preg_match('~^(?://|#|--) Exemple~', $excerpt)) {
                    continue;
                }
                $parts = array_map(self::squash(...), preg_split('~^\s*(?://|#|--) …$~m', $excerpt) ?: []);
                $found = array_filter($sources, static fn (string $source): bool => array_all($parts, static fn (string $part): bool => str_contains($source, $part)));
                self::assertNotEmpty($found, $this->fromRoot($file)." : extrait absent des fichiers en lien.\n".$excerpt);
                ++$checked;
            }
        }

        self::assertGreaterThan(10, $checked);
    }

    /** docs/arborescence.md a un lien vers chaque fichier du dépôt ; les fiches ont leur liste dans le guide. */
    public function testEveryFileIsInTheTree(): void
    {
        $linked = array_map(fn (string $link): string => $this->fromRoot(self::ROOT.'/docs/'.strtok($link, '#')), $this->links(self::ROOT.'/docs/arborescence.md'));

        $files = array_filter(glob(self::ROOT.'/{,.}*', \GLOB_BRACE) ?: [], is_file(...));
        foreach (self::DIRECTORIES as $directory) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT.'/'.$directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $files[] = $file->getPathname();
            }
        }
        // Ce que Git ignore, dont les copies « nom 2.php » d'iCloud, et les .gitignore qui gardent un dossier vide.
        $elsewhere = '~^public/bundles/|^docs/(?:formations/|arborescence\.md$)|^\.env\..*local|^\.php-cs-fixer\.(?:php|cache)$|^phpunit\.xml$|^\.deptrac\.cache$|^infection/infection\.log$|(?:^|/)\.DS_Store$|/\.gitignore$| \d+(?:\.\w+)*$~';
        $files = array_filter(array_map($this->fromRoot(...), $files), static fn (string $path): bool => 1 !== preg_match($elsewhere, $path));

        self::assertContains('.github/workflows/ci.yml', $files);
        self::assertSame([], array_values(array_diff($files, $linked)), 'Fichiers absents de docs/arborescence.md.');
    }

    // --- Ce qu'un lecteur ne doit pas trouver.

    public function testDocsHideWhatOnlyMattersToTheAuthor(): void
    {
        $patterns = [
            '~/Users/|/private/tmp~' => 'un chemin de la machine',
            '/bapti(?!stedev-)/i' => 'le nom de la personne',
            '/\b(?:Tasks? ?\d+|Rulings?|task-\d+)\b/i' => 'un mot du chantier',
            '/\.(?:php|js|twig|yaml|yml|sh|md):\d+|#L\d+|\blignes? \d+\b/iu' => 'un numéro de ligne',
            '/\b\d+ (?:tests?|assertions?)\b/iu' => 'un nombre de tests, vite périmé',
            '/\x{2014}/u' => 'un tiret long',
            // Senior-Nv3 n'existe pas encore : son nom, sans lien.
            '~github\.com/[\w-]+/symfony-senior-nv3~' => 'un lien mort',
        ];

        $found = [];
        foreach ($this->markdownFiles() as $file) {
            foreach ($patterns as $pattern => $label) {
                if (1 === preg_match($pattern, $this->withoutFences($file), $match)) {
                    $found[] = \sprintf('%s : %s (« %s »)', $this->fromRoot($file), $label, $match[0]);
                }
            }
        }

        self::assertSame([], $found);
    }

    // --- L'architecture.

    /** Fiche 3 : chaque port et ses méthodes. */
    public function testPortsTableMatchesTheInterfaces(): void
    {
        $expected = [];
        foreach (glob(self::ROOT.'/src/Application/Port/*.php') ?: [] as $file) {
            $class = 'App\\Application\\Port\\'.basename($file, '.php');
            if (interface_exists($class)) {
                $methods = array_map(static fn (\ReflectionMethod $method): string => '`'.$method->getName().'`', (new \ReflectionClass($class))->getMethods());
                $expected[basename($file, '.php')] = implode(', ', $methods);
            }
        }
        self::assertNotEmpty($expected);

        self::assertSameTable($expected, $this->table('docs/formations/03-ports-et-cas-d-usage.md', 'Les ports du projet'));
    }

    /** Fiche 3 : chaque cas d'usage, une classe de Application que l'on appelle. */
    public function testUseCasesTableMatchesTheClasses(): void
    {
        $expected = [];
        foreach (glob(self::ROOT.'/src/Application/*.php') ?: [] as $file) {
            if (method_exists('App\\Application\\'.basename($file, '.php'), '__invoke')) {
                $expected[] = basename($file, '.php');
            }
        }
        self::assertNotEmpty($expected);

        self::assertEqualsCanonicalizing($expected, array_keys($this->table('docs/formations/03-ports-et-cas-d-usage.md', 'Les cas d\'usage')));
    }

    /** Fiche 5 : chaque refus et son message exact. */
    public function testRefusalsTableMatchesTheMessages(): void
    {
        $expected = [];
        foreach (['Domain', 'Application'] as $layer) {
            foreach (glob(self::ROOT."/src/$layer/Refusal/*.php") ?: [] as $file) {
                $class = "App\\$layer\\Refusal\\".basename($file, '.php');
                if (Refusal::class !== $class) {
                    $refusal = new $class();
                    self::assertInstanceOf(Refusal::class, $refusal);
                    $expected[basename($file, '.php')] = RefusalMessages::for($refusal);
                }
            }
        }
        self::assertNotEmpty($expected);

        self::assertSameTable($expected, $this->table('docs/formations/05-web-et-console.md', 'La liste des refus'));
    }

    /** Fiche 6 : ce que chaque couche peut utiliser. */
    public function testLayersTableMatchesDeptrac(): void
    {
        $expected = array_map(
            static fn (array $allowed): string => [] === $allowed ? 'rien' : '`'.implode('`, `', $allowed).'`',
            $this->yaml('deptrac.yaml')['deptrac']['ruleset'],
        );

        self::assertSameTable($expected, $this->table('docs/formations/06-regles-de-dependance.md', 'Le tableau des couches'));
    }

    // --- Ce que fait l'application.

    public function testRoutesTableMatchesTheRouter(): void
    {
        $expected = [];
        foreach (self::getContainer()->get('router')->getRouteCollection() as $name => $route) {
            if (!str_starts_with((string) $name, '_')) {
                $expected[] = \sprintf('| `%s` | `%s` |', $route->getPath(), implode('`, `', $route->getMethods()));
            }
        }
        preg_match_all('/^\| `\/[^`]*` \| [^|]+ \|/m', $this->read('README.md'), $rows);

        self::assertNotEmpty($expected);
        self::assertEqualsCanonicalizing($expected, $rows[0]);
    }

    public function testRoomsTableMatchesTheInstallation(): void
    {
        $expected = [];
        foreach ((new \ReflectionClassConstant(InstallHotelCommand::class, 'HOTEL'))->getValue() as [$code, $name, $capacity, $cents, $first, $last]) {
            $expected[] = \sprintf('| `%s` | %s | %d | %d € | %s |', $code, $name, $capacity, $cents / 100, $first === $last ? $first : "$first à $last");
        }
        preg_match_all('/^\| `\w+` \| \w+ \| \d.*$/m', $this->read('docs/base-de-donnees.md'), $rows);

        self::assertSame($expected, $rows[0]);
    }

    public function testFiguresMatchTheSettings(): void
    {
        $readme = $this->read('README.md');
        self::assertStringContainsString((new \ReflectionClassConstant(Stay::class, 'MAX_NIGHTS'))->getValue().' nuits', $readme);
        self::assertStringContainsString(self::firstMatch('/^BOOKING_LIMIT=(\d+)$/m', $this->read('.env')).' envois du formulaire par heure', $readme);

        $testing = $this->read('docs/formations/07-tester-une-architecture.md');
        self::assertStringContainsString(self::firstMatch('/minMsi: (\d+)/', $this->read('infection/infection.json5')).' %', $testing);
        self::assertStringContainsString(self::firstMatch('/couverture\.xml (\d+)$/m', $this->read('.github/workflows/ci.yml')).' %', $this->read('docs/ci-cd.md'));
    }

    // --- Versions et images.

    public function testVersionsMatchTheLockFile(): void
    {
        $versions = $this->read('docs/versions.md');
        $composer = json_decode($this->read('composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        $lock = json_decode($this->read('composer.lock'), true, flags: \JSON_THROW_ON_ERROR);
        $locked = array_column([...$lock['packages'], ...$lock['packages-dev']], 'version', 'name');

        $expected = [];
        foreach (array_keys([...$composer['require'], ...$composer['require-dev']]) as $package) {
            if (str_contains($package, '/')) {
                $expected[$package] = $locked[$package];
            }
        }
        preg_match_all('/^\| `([\w.-]+\/[\w.-]+)` \| ([^|]+) \|/m', $versions, $rows);
        self::assertSameTable($expected, array_combine($rows[1], $rows[2]));

        $dockerfile = $this->read('Dockerfile');
        self::assertStringContainsString('| FrankenPHP | '.self::firstMatch('/dunglas\/frankenphp:([\d.]+)-php/', $dockerfile).' |', $versions);
        self::assertStringContainsString('| PHP | '.self::firstMatch('/\(PHP ([\d.]+)\)/', $dockerfile).' |', $versions);
        self::assertStringContainsString('| Symfony | '.$composer['extra']['symfony']['require'].' |', $versions);
    }

    public function testPinnedImagesAndActionsAreListed(): void
    {
        $versions = $this->read('docs/versions.md');
        $digests = [];
        foreach (['Dockerfile', 'compose.yaml', 'compose.prod.yaml', ...array_map($this->fromRoot(...), glob(self::ROOT.'/tests/*.sh') ?: [])] as $file) {
            $content = $this->read($file);
            preg_match_all('/([\w\/-]+)@sha256:([0-9a-f]{12})/', $content, $images, \PREG_SET_ORDER);
            foreach ($images as [, $name, $digest]) {
                // L'étiquette est en commentaire, sur la ligne qui précède l'empreinte.
                $tag = self::firstMatch('~# (?:Étiquette correspondante : )?'.preg_quote($name, '~').':([\w.-]+).*\n.*@sha256:'.$digest.'~', $content);
                // La même image sert à deux fichiers Compose : chacun doit porter la même étiquette.
                self::assertSame($digests[$digest] ?? "$name:$tag", "$name:$tag", $file);
                $digests[$digest] = "$name:$tag";
            }
        }
        preg_match_all('/^\| `([^`]+)` \| `([0-9a-f]{12})` \|/m', $versions, $rows);
        self::assertSameTable($digests, array_combine($rows[2], $rows[1]));

        preg_match_all('/uses: ([\w\/-]+)@[0-9a-f]{40} # (v[\d.]+)/', $this->read('.github/workflows/ci.yml'), $actions, \PREG_SET_ORDER);
        self::assertNotEmpty($actions);
        foreach ($actions as [, $action, $version]) {
            self::assertStringContainsString("`$action` $version", $versions);
        }
    }

    /** « Nouveau » ou « plus ancien » : la version où le journal du paquet annonce l'élément pour la première fois. */
    public function testVersionsOfTheNoveltiesMatchTheChangelogs(): void
    {
        $versions = $this->read('docs/versions.md');
        foreach ([
            ['`cache:`', 'Cache', 'cache', 'Add `CacheBundle`'],
            ['`rate_limiter:`', 'RateLimiter', 'rate-limiter', 'Add `RateLimiterBundle`'],
            ['`router:`', 'Routing', 'routing', 'Add `RouterBundle`'],
            ['`#[AsCallable]`', 'DependencyInjection', 'dependency-injection', 'Add `#[AsCallable]`'],
            ['`#[RateLimit]`', 'HttpKernel', 'http-kernel', 'Add `#[RateLimit]`'],
            ['jetons CSRF', 'FrameworkBundle', 'framework-bundle', 'Add `framework.csrf_protection.stateless_token_ids`'],
        ] as [$element, $component, $package, $announcement]) {
            $since = null;
            foreach (explode("\n", $this->read("vendor/symfony/$package/CHANGELOG.md")) as $line) {
                if (1 === preg_match('/^\d+\.\d+$/', $line)) {
                    $since = $line;
                }
                if (str_starts_with($line, " * $announcement")) {
                    break;
                }
            }
            self::assertStringStartsWith(" * $announcement", $line, "$package : annonce introuvable.");
            self::assertMatchesRegularExpression('/^\|.*'.preg_quote($element, '/').".*\\| $component $since \\|/m", $versions, $element);
        }
    }

    // --- Docker, commandes et CI.

    /** Les variables que lit compose.prod.yaml, avec leur valeur par défaut. */
    public function testComposeVariablesMatchTheFile(): void
    {
        $file = (string) preg_replace('/^\s*#.*$/m', '', $this->read('compose.prod.yaml'));
        $expected = ['SYMFONY_TRUSTED_PROXIES' => 'aucune'];
        preg_match_all('/\$\{([A-Z_]+)(:?[-?])((?:[^{}]|\$\{[^{}]*\})*)\}/', $file, $variables, \PREG_SET_ORDER);
        foreach ($variables as [, $name, $operator, $value]) {
            $expected[$name] = ':?' === $operator ? '**obligatoire**' : "`$value`";
        }
        self::assertArrayHasKey('APP_SECRET', $expected);

        self::assertSameTable($expected, $this->table('docs/docker.md', 'Les variables'));
    }

    public function testServicesTableMatchesTheFile(): void
    {
        self::assertSame(array_keys($this->yaml('compose.prod.yaml')['services']), array_keys($this->table('docs/docker.md', 'La production')));
    }

    /** Une commande citée existe : scripts de Composer, commandes du projet, scripts de vérification. */
    public function testCitedCommandsExist(): void
    {
        $all = implode("\n", array_map(self::contents(...), $this->markdownFiles()));

        preg_match_all('/composer ((?:test|mutation|qualite|architecture)[\w:]*)/', $all, $scripts);
        self::assertNotEmpty($scripts[1]);
        self::assertSame([], array_diff($scripts[1], array_keys(json_decode($this->read('composer.json'), true)['scripts'])));

        preg_match_all('/\bapp:[a-z]+:[a-z]+/', $all, $commands);
        preg_match_all('/name: \'(app:[a-z:]+)\'/', implode("\n", array_map(self::contents(...), glob(self::ROOT.'/src/Infrastructure/Console/*Command.php') ?: [])), $existing);
        self::assertEqualsCanonicalizing($existing[1], array_unique($commands[0]));

        preg_match_all('~bash (tests/[\w-]+\.sh)~', $all, $checks);
        self::assertNotEmpty($checks[1]);
        foreach ($checks[1] as $script) {
            self::assertFileExists(self::ROOT.'/'.$script);
        }
    }

    public function testStepsOfTheCiAreListed(): void
    {
        foreach ($this->yaml('.github/workflows/ci.yml')['jobs'] as $job => $settings) {
            preg_match_all('/^\| (?!Étape \||-)([^|]+) \| [^|]+ \|$/m', $this->section('docs/ci-cd.md', "`$job`"), $rows);
            self::assertSame(array_column($settings['steps'], 'name'), $rows[1], $job);
        }

        preg_match_all('/^echo \'== (.+)\'$/m', $this->read('tests/verifier-image.sh'), $titles);
        self::assertNotEmpty($titles[1]);
        foreach ($titles[1] as $title) {
            self::assertStringContainsString("| $title |", $this->read('docs/ci-cd.md'));
        }
    }

    /** Une mauvaise adresse enverrait vers l'image d'un autre niveau. */
    public function testReadmeStartsWithThePublishedImage(): void
    {
        $image = self::firstMatch('/\$\{IMAGE:-([^}]+)\}/', $this->read('compose.prod.yaml'));
        $start = $this->section('README.md', 'Démarrage avec l\'image publiée');
        $previous = -1;
        foreach (['git clone', 'openssl rand', 'export COMPOSE_ENV_FILES', "docker pull --platform linux/amd64 $image", 'docker compose up -d --wait', 'http://127.0.0.1:8080', 'app:booking:create'] as $step) {
            $position = strpos($start, $step);
            self::assertIsInt($position, "Le démarrage doit contenir « $step ».");
            self::assertGreaterThan($previous, $position, "« $step » vient trop tôt.");
            $previous = $position;
        }
    }

    // --- Outils.

    /**
     * Les lignes du premier tableau de la section : première colonne, sans lien ni accents graves, puis la deuxième.
     *
     * @return array<string, string>
     */
    private function table(string $file, string $title): array
    {
        preg_match_all('/^\| (?:\[`?|`)([\w-]+)`?(?:\]\([^)]+\))? \| (.+?) \|/m', $this->section($file, $title), $rows);

        return array_combine($rows[1], $rows[2]);
    }

    /**
     * @param array<string, string> $expected
     * @param array<string, string> $actual
     */
    private static function assertSameTable(array $expected, array $actual): void
    {
        ksort($expected);
        ksort($actual);
        self::assertSame($expected, $actual);
    }

    /** Le texte d'un titre jusqu'au titre suivant de même niveau ou plus haut. */
    private function section(string $file, string $title): string
    {
        // Les commentaires « # » des blocs de code ne sont pas des titres.
        $level = 0;
        $fence = false;
        $text = '';
        foreach (explode("\n", $this->read($file)) as $line) {
            $fence = str_starts_with($line, '```') ? !$fence : $fence;
            if (!$fence && 1 === preg_match('/^(#+) (.+)$/', $line, $heading)) {
                if (0 === $level && $heading[2] === $title) {
                    $level = \strlen($heading[1]);
                    continue;
                }
                if ($level > 0 && \strlen($heading[1]) <= $level) {
                    break;
                }
            }
            $text .= 0 === $level ? '' : $line."\n";
        }
        self::assertGreaterThan(0, $level, "$file : « $title » introuvable.");

        return $text;
    }

    private static function firstMatch(string $pattern, string $subject): string
    {
        self::assertSame(1, preg_match($pattern, $subject, $match), "Introuvable : $pattern");

        return $match[1];
    }

    /** @return list<string> */
    private function markdownFiles(): array
    {
        $files = [self::ROOT.'/README.md', self::ROOT.'/AGENTS.md', ...glob(self::ROOT.'/docs/*.md') ?: [], ...glob(self::ROOT.'/docs/formations/*.md') ?: []];

        return array_values(array_filter($files, static fn (string $file): bool => 1 !== preg_match('/ \d+\.md$/', $file)));
    }

    /**
     * Les cibles des liens vers le dépôt, sans les adresses https.
     *
     * @return list<string>
     */
    private function links(string $file): array
    {
        preg_match_all('/\]\(([^)\s]+)\)/', $this->withoutFences($file), $matches);

        return array_values(array_filter($matches[1], static fn (string $target): bool => !str_contains($target, '://')));
    }

    /**
     * Les ancres que GitHub donne aux titres : minuscules, ponctuation retirée, espaces en tirets.
     *
     * @return list<string>
     */
    private function anchors(string $file): array
    {
        preg_match_all('/^#{1,6} +(.+)$/m', $this->withoutFences($file), $matches);

        return array_map(static fn (string $heading): string => str_replace(' ', '-', (string) preg_replace('/[^\p{L}\p{M}\p{N}_ -]/u', '', mb_strtolower(trim($heading)))), $matches[1]);
    }

    private function withoutFences(string $file): string
    {
        return (string) preg_replace('/^ *```.*?^ *```/ms', '', self::contents($file));
    }

    /** Sans les espaces, qui changent avec le retrait. */
    private static function squash(string $code): string
    {
        return (string) preg_replace('/\s+/', '', $code);
    }

    private function fromRoot(string $file): string
    {
        return substr(realpath($file) ?: $file, \strlen((string) realpath(self::ROOT)) + 1);
    }

    /** @return array<string, mixed> */
    private function yaml(string $file): array
    {
        return Yaml::parse($this->read($file));
    }

    private function read(string $file): string
    {
        return self::contents(self::ROOT.'/'.$file);
    }

    private static function contents(string $path): string
    {
        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
