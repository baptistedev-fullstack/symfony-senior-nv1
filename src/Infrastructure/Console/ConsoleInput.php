<?php

namespace App\Infrastructure\Console;

use App\Infrastructure\Formats;

/**
 * La console n'a pas de formulaire : la forme de la saisie est vérifiée ici.
 */
final class ConsoleInput
{
    public static function date(string $typed): \DateTimeImmutable
    {
        return Formats::parseDate($typed) ?? throw new InvalidInput('Date invalide : écrivez-la au format AAAA-MM-JJ.');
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
