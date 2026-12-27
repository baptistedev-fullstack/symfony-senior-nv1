<?php

namespace App\Domain;

/**
 * L'heure à l'hôtel, quel que soit le fuseau du serveur.
 */
final class HotelTime
{
    public const TIMEZONE = 'Europe/Paris';

    /**
     * Le jour courant à l'hôtel, à minuit.
     */
    public static function today(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->setTimezone(new \DateTimeZone(self::TIMEZONE))->setTime(0, 0);
    }

    /**
     * L'instant où il est cette heure à l'hôtel, le jour donné.
     */
    public static function on(\DateTimeImmutable $day, int $hour): \DateTimeImmutable
    {
        return (new \DateTimeImmutable($day->format('Y-m-d'), new \DateTimeZone(self::TIMEZONE)))->setTime($hour, 0);
    }
}
