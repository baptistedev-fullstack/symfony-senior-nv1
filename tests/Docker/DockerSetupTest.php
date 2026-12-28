<?php

namespace App\Tests\Docker;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Ce qui se lit dans les fichiers, sans Docker. tests/verifier-image.sh essaie la vraie image.
 */
final class DockerSetupTest extends TestCase
{
    private const ROOT = __DIR__.'/../..';

    public function testProductionIsTheDefaultTarget(): void
    {
        preg_match_all('/^FROM \S+ AS (\w+)$/m', $this->read('Dockerfile'), $matches);

        self::assertSame(['base', 'dev', 'build', 'production'], $matches[1]);
    }

    public function testEveryExternalImageIsPinnedByDigest(): void
    {
        self::assertMatchesRegularExpression('/^FROM dunglas\/frankenphp@sha256:[0-9a-f]{64} AS base$/m', $this->read('Dockerfile'));
        self::assertMatchesRegularExpression('/grafana\/k6@sha256:[0-9a-f]{64}\b/', $this->read('tests/verifier-course.sh'));

        $database = $this->services('compose.prod.yaml')['database']['image'];
        self::assertMatchesRegularExpression('/^postgres@sha256:[0-9a-f]{64}$/', $database);
        self::assertSame($this->services('compose.yaml')['database']['image'], $database, 'La même base en développement et en production.');
    }

    public function testTheSiteStartsAfterTheMigrationsAndTheInstallation(): void
    {
        $services = $this->services('compose.prod.yaml');

        self::assertSame(['database' => ['condition' => 'service_healthy']], $services['migrate']['depends_on']);
        self::assertSame(['migrate' => ['condition' => 'service_completed_successfully']], $services['install']['depends_on']);
        self::assertSame(['install' => ['condition' => 'service_completed_successfully']], $services['app']['depends_on']);
        self::assertSame(['php', 'bin/console', 'app:hotel:install'], $services['install']['command']);
    }

    public function testEveryContainerOfTheImageIsHardened(): void
    {
        $services = $this->services('compose.prod.yaml');

        foreach (['migrate', 'install', 'app'] as $name) {
            self::assertTrue($services[$name]['read_only'], $name);
            self::assertSame(['ALL'], $services[$name]['cap_drop'], $name);
            self::assertSame(['no-new-privileges:true'], $services[$name]['security_opt'], $name);
        }
        self::assertSame(['127.0.0.1:${APP_PORT:-8080}:8080'], $services['app']['ports']);
        self::assertArrayNotHasKey('ports', $services['database']);
    }

    public function testNoLocalFileCanEnterTheImage(): void
    {
        $ignored = explode("\n", $this->read('.dockerignore'));

        foreach (['.git', '.env.local*', '.env.*.local', 'config/secrets/**/*.decrypt.private.php', 'var', 'vendor'] as $pattern) {
            self::assertContains($pattern, $ignored);
        }
    }

    private function read(string $path): string
    {
        return (string) file_get_contents(self::ROOT.'/'.$path);
    }

    /** @return array<string, array<string, mixed>> */
    private function services(string $path): array
    {
        return Yaml::parseFile(self::ROOT.'/'.$path)['services'];
    }
}
