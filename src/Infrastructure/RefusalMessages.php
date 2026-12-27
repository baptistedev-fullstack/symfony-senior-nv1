<?php

namespace App\Infrastructure;

use App\Application\Refusal\BookingNotFound;
use App\Application\Refusal\NoRoomLeft;
use App\Application\Refusal\UnknownCategory;
use App\Domain\Refusal\AlreadyCancelled;
use App\Domain\Refusal\ArrivalInPast;
use App\Domain\Refusal\ArrivalTooFar;
use App\Domain\Refusal\CancellationTooLate;
use App\Domain\Refusal\DepartureNotAfterArrival;
use App\Domain\Refusal\InvalidGuestName;
use App\Domain\Refusal\NoGuest;
use App\Domain\Refusal\StayTooLong;
use App\Domain\Refusal\TooManyGuests;

/**
 * Le métier dit quel refus ; les entrées (web, console) disent comment l'expliquer.
 */
final class RefusalMessages
{
    public static function for(\Throwable $refusal): string
    {
        return match ($refusal::class) {
            AlreadyCancelled::class => 'Cette réservation est déjà annulée.',
            ArrivalInPast::class => 'L’arrivée ne peut pas être dans le passé.',
            ArrivalTooFar::class => 'L’arrivée doit être dans un an au plus tard.',
            CancellationTooLate::class => 'Il est trop tard pour annuler : la limite était à 15 h, heure de Paris, deux jours avant l’arrivée.',
            DepartureNotAfterArrival::class => 'Le départ doit être après l’arrivée.',
            InvalidGuestName::class => 'Le nom doit compter de 2 à 100 caractères, sur une ligne et sans caractère invisible.',
            NoGuest::class => 'Indiquez au moins une personne.',
            StayTooLong::class => 'Un séjour compte 30 nuits au plus.',
            TooManyGuests::class => 'Il y a trop de personnes pour cette catégorie de chambre.',
            BookingNotFound::class => 'Aucune réservation ne porte cette référence.',
            NoRoomLeft::class => 'Il n’y a plus de chambre libre dans cette catégorie à ces dates. Lancez une nouvelle recherche aux mêmes dates.',
            UnknownCategory::class => 'Cette catégorie de chambre n’existe pas.',
            // Ce n'est pas un refus : une panne ne doit pas devenir un message rassurant.
            default => throw $refusal,
        };
    }
}
