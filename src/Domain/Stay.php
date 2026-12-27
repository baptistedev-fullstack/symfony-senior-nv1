<?php

namespace App\Domain;

use App\Domain\Refusal\ArrivalInPast;
use App\Domain\Refusal\ArrivalTooFar;
use App\Domain\Refusal\DepartureNotAfterArrival;
use App\Domain\Refusal\StayTooLong;

/**
 * Des jours sans heure, gardés à minuit UTC. Le jour du départ est libre pour une autre arrivée.
 */
final readonly class Stay
{
    private const MAX_NIGHTS = 30;

    private function __construct(
        public \DateTimeImmutable $arrival,
        public \DateTimeImmutable $departure,
    ) {
        if ($departure <= $arrival) {
            throw new DepartureNotAfterArrival();
        }
    }

    /**
     * Un séjour demandé : toutes les règles s'appliquent.
     *
     * @param \DateTimeImmutable $today le jour courant à l'hôtel, choisi par l'appelant
     */
    public static function request(\DateTimeImmutable $arrival, \DateTimeImmutable $departure, \DateTimeImmutable $today): self
    {
        $stay = self::restore($arrival, $departure);
        $today = self::day($today);

        if ($stay->nights() > self::MAX_NIGHTS) {
            throw new StayTooLong();
        }
        if ($stay->arrival < $today) {
            throw new ArrivalInPast();
        }
        if ($stay->arrival > $today->modify('+1 year')) {
            throw new ArrivalTooFar();
        }

        return $stay;
    }

    /**
     * Un séjour déjà enregistré : il a pu commencer dans le passé.
     */
    public static function restore(\DateTimeImmutable $arrival, \DateTimeImmutable $departure): self
    {
        return new self(self::day($arrival), self::day($departure));
    }

    public function nights(): int
    {
        return (int) $this->arrival->diff($this->departure)->days;
    }

    public function overlaps(self $other): bool
    {
        return $this->arrival < $other->departure && $other->arrival < $this->departure;
    }

    private static function day(\DateTimeImmutable $date): \DateTimeImmutable
    {
        // La date lue dans son propre fuseau : convertir en UTC pourrait changer de jour.
        return new \DateTimeImmutable($date->format('Y-m-d'), new \DateTimeZone('UTC'));
    }
}
