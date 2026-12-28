<?php

namespace App\Infrastructure\Logging;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * La référence donne accès à la réservation et le nom est personnel : ni l'une ni l'autre au journal.
 * Ils y arriveraient par l'adresse de la page, par la ligne de commande et par les erreurs de la base.
 */
#[AsMonologProcessor]
final readonly class RedactSecrets
{
    private const PATTERNS = [
        // PostgreSQL recopie la ligne refusée, nom compris.
        '/DETAIL:.*/s' => 'DETAIL: …',
        // Le site lit les adresses encodées (%2F pour une barre), mais n'en écrit aucune : le chemin entier est masqué.
        '#(https?://[^/\s"]+)?/[^\s"]*%[0-9a-f]{2}[^\s"]*#i' => '$1/…',
        // Tout ce qui suit dans l'adresse, même une référence mal recopiée.
        '#(/reservations/)[^/?\#\s"]+#i' => '$1…',
        // Les tirets sont acceptés n'importe où.
        '/(?<![0-9A-Z])(?:[2-9A-HJKMNP-TV-Z]-*){15}[2-9A-HJKMNP-TV-Z](?![0-9A-Z])/i' => '…',
    ];

    public function __invoke(LogRecord $record): LogRecord
    {
        $context = $record->context;
        // La ligne de commande porte la référence et le nom : seul son premier mot reste.
        if (\is_string($context['command'] ?? null)) {
            $context['command'] = explode(' ', $context['command'])[0];
        }
        if (isset($context['route_parameters']['reference'])) {
            $context['route_parameters']['reference'] = '…';
        }

        return $record->with(message: self::redact($record->message), context: array_map(self::clean(...), $context));
    }

    private static function clean(mixed $value): mixed
    {
        return match (true) {
            \is_string($value) => self::redact($value),
            \is_array($value) => array_map(self::clean(...), $value),
            // Monolog reconnaît les 404 et 405 à la classe de l'exception.
            $value instanceof HttpExceptionInterface => new HttpException($value->getStatusCode(), self::redact($value->getMessage())),
            $value instanceof \Throwable => [
                'class' => $value::class,
                'message' => self::redact($value->getMessage()),
                'file' => $value->getFile().':'.$value->getLine(),
                // Les arguments sont retirés : ils portent le nom et la référence.
                'trace' => array_map(
                    static fn (array $frame): array => array_intersect_key($frame, ['file' => 0, 'line' => 0, 'class' => 0, 'function' => 0]),
                    $value->getTrace(),
                ),
                'previous' => self::clean($value->getPrevious()),
            ],
            $value instanceof \Stringable => self::redact((string) $value),
            default => $value,
        };
    }

    private static function redact(string $text): string
    {
        return (string) preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text);
    }
}
