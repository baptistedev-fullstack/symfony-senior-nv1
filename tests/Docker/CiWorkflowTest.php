<?php

namespace App\Tests\Docker;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

/**
 * Quatre règles de sécurité de la CI. Le reste du workflow peut changer sans toucher à ce test.
 */
final class CiWorkflowTest extends TestCase
{
    private const ROOT = __DIR__.'/../..';
    private const DIGEST = '@sha256:[0-9a-f]{64}';

    public function testPublishNeverBuildsAndChecksTheTestedImageId(): void
    {
        $publish = $this->jobs()['publish'];

        self::assertSame("github.event_name == 'push' && github.ref == 'refs/heads/main'", $publish['if']);
        self::assertEqualsCanonicalizing(['quality', 'docker'], $publish['needs']);
        self::assertSame('${{ steps.image.outputs.id }}', $this->jobs()['docker']['outputs']['image-id']);

        $check = null;
        foreach ($publish['steps'] as $index => $step) {
            $run = $step['run'] ?? '';
            self::assertDoesNotMatchRegularExpression('/\b(build|buildx|bake|compose|commit|import)\b/', $run);
            self::assertStringNotContainsString('build-push-action', $step['uses'] ?? '');
            if (str_contains($run, 'docker load')) {
                $check = $index;
            } elseif (str_contains($run, 'envoyer-image.sh')) {
                self::assertNotNull($check, 'L’image est vérifiée avant d’être envoyée.');
            }
        }
        self::assertNotNull($check);
        self::assertArrayNotHasKey('if', $publish['steps'][$check]);
        self::assertArrayNotHasKey('continue-on-error', $publish['steps'][$check]);
        self::assertSame('${{ needs.docker.outputs.image-id }}', $publish['steps'][$check]['env']['TESTED_ID']);

        $tested = 'sha256:'.str_repeat('a', 64);
        self::assertSame(0, $this->runCheck($publish['steps'][$check]['run'], $tested, $tested));
        self::assertNotSame(0, $this->runCheck($publish['steps'][$check]['run'], $tested, 'sha256:'.str_repeat('b', 64)), 'Une autre image.');
        self::assertNotSame(0, $this->runCheck($publish['steps'][$check]['run'], '', ''), 'Aucun identifiant.');
    }

    public function testOnlyPublishCanWritePackages(): void
    {
        // Un autre fichier aurait ses propres droits.
        self::assertSame(['ci.yml'], array_values(array_diff(scandir(self::ROOT.'/.github/workflows') ?: [], ['.', '..'])));
        self::assertSame(['contents' => 'read'], $this->workflow()['permissions']);

        $permissions = array_map(static fn (array $job): mixed => $job['permissions'] ?? null, $this->jobs());
        self::assertSame(['contents' => 'read', 'packages' => 'write'], $permissions['publish']);
        unset($permissions['publish']);
        self::assertSame([], array_filter($permissions, static fn (mixed $own): bool => null !== $own), 'Les autres jobs gardent les droits du workflow.');
    }

    public function testEveryActionAndImageIsPinned(): void
    {
        preg_match_all('/^\s*(?:- )?uses:\s*(.+)$/m', $this->read('.github/workflows/ci.yml'), $actions);
        self::assertNotEmpty($actions[1]);
        foreach ($actions[1] as $action) {
            self::assertMatchesRegularExpression('/^[\w.\/-]+@[0-9a-f]{40} # v\d+\.\d+\.\d+$/', $action);
        }

        $images = [];
        foreach ($this->jobs() as $job) {
            $images[] = $job['container']['image'] ?? $job['container'] ?? null;
            array_push($images, ...array_column($job['services'] ?? [], 'image'));
        }
        foreach (['compose.yaml', 'compose.prod.yaml'] as $file) {
            array_push($images, ...array_column(Yaml::parseFile(self::ROOT.'/'.$file)['services'], 'image'));
        }
        $dockerfile = $this->read('Dockerfile');
        preg_match_all('/^#\s*syntax\s*=\s*(\S+)/mi', $dockerfile, $frontends);
        preg_match_all('/^FROM (?:--\S+ )*(\S+)/m', $dockerfile, $bases);
        preg_match_all('/ AS (\S+)$/m', $dockerfile, $stages);
        array_push($images, ...$frontends[1], ...array_diff($bases[1], $stages[1]));
        foreach (glob(self::ROOT.'/tests/*.sh') ?: [] as $script) {
            preg_match_all('/\b(?:grafana\/k6|aquasec\/trivy|registry)[@:][^\s\'"]+/', (string) preg_replace('/^\s*#.*$/m', '', (string) file_get_contents($script)), $tools);
            array_push($images, ...$tools[0]);
        }

        // Les images construites ici n'ont pas d'empreinte connue d'avance.
        $external = array_filter($images, static fn (?string $image): bool => null !== $image && 'senior-nv1-dev' !== $image && !str_starts_with($image, '${IMAGE:-'));
        self::assertGreaterThanOrEqual(6, \count($external), 'Base, PostgreSQL deux fois, k6, Trivy et registre.');
        foreach ($external as $image) {
            self::assertMatchesRegularExpression('/'.self::DIGEST.'$/', $image);
        }
    }

    public function testEveryScanExceptionHasAReasonAndAnEndDate(): void
    {
        $sections = Yaml::parseFile(self::ROOT.'/.trivyignore.yaml', Yaml::PARSE_DATETIME);
        self::assertIsArray($sections);
        self::assertArrayHasKey('vulnerabilities', $sections);

        $latest = new \DateTimeImmutable('today +30 days', new \DateTimeZone('UTC'));
        foreach ($sections as $section => $exceptions) {
            foreach ($exceptions as $exception) {
                $name = $section.' : '.($exception['id'] ?? '?');
                self::assertNotSame('', trim($exception['statement'] ?? ''), "$name : la raison manque.");
                self::assertInstanceOf(\DateTimeInterface::class, $exception['expired_at'] ?? null, "$name : la date de fin manque.");
                self::assertLessThanOrEqual($latest, $exception['expired_at'], "$name : 30 jours au plus.");
            }
        }
    }

    /** Lance l'étape avec un faux Docker, dont l'image chargée a l'identifiant $loaded. */
    private function runCheck(string $script, string $tested, string $loaded): int
    {
        $docker = 'docker() { [ "$1" != image ] || printf "%s\n" "$LOADED_ID"; }'."\n";
        $process = new Process(['bash', '-eo', 'pipefail', '-c', $docker.$script], env: [
            'TESTED_ID' => $tested,
            'LOADED_ID' => $loaded,
            'IMAGE' => 'registre.example/image',
            'GITHUB_SHA' => str_repeat('c', 40),
            'RUNNER_TEMP' => '/inexistant',
        ]);

        return $process->run();
    }

    /** @return array<string, mixed> */
    private function workflow(): array
    {
        return Yaml::parse($this->read('.github/workflows/ci.yml'));
    }

    /** @return array<string, array<string, mixed>> */
    private function jobs(): array
    {
        return $this->workflow()['jobs'];
    }

    private function read(string $path): string
    {
        return (string) file_get_contents(self::ROOT.'/'.$path);
    }
}
