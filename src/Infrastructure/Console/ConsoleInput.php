<?php

namespace App\Infrastructure\Console;

/**
 * La console n'a pas de formulaire : la forme de la saisie est vérifiée ici.
 */
final class ConsoleInput
{
    /**
     * AAAA-MM-JJ exactement : PHP seul ferait du 30 février le 2 mars.
     */
    public static function date(string $typed): \DateTimeImmutable
    {
        $date = 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/D', $typed)
            ? \DateTimeImmutable::createFromFormat('!Y-m-d', $typed, new \DateTimeZone('UTC'))
            : false;
        if (false === $date || $date->format('Y-m-d') !== $typed) {
            throw new InvalidInput('Date invalide : écrivez-la au format AAAA-MM-JJ.');
        }

        return $date;
    }

    public static function guests(string $typed): int
    {
        $guests = filter_var($typed, \FILTER_VALIDATE_INT);
        if (false === $guests) {
            throw new InvalidInput('Nombre de personnes invalide : écrivez un nombre entier.');
        }

        return $guests;
    }
}
