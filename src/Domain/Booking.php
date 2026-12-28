<?php

namespace App\Domain;

use App\Domain\Refusal\AlreadyCancelled;
use App\Domain\Refusal\CancellationTooLate;
use App\Domain\Refusal\InvalidGuestName;

final class Booking
{
    private function __construct(
        public readonly string $reference,
        public readonly int $room,
        public readonly string $categoryCode,
        public readonly Stay $stay,
        public readonly string $guestName,
        public readonly int $guests,
        public readonly Money $total,
        public readonly \DateTimeImmutable $bookedAt,
        public private(set) ?\DateTimeImmutable $cancelledAt,
    ) {
    }

    public static function confirm(
        string $reference,
        int $room,
        RoomCategory $category,
        Stay $stay,
        string $guestName,
        int $guests,
        \DateTimeImmutable $now,
    ): self {
        $category->checkCapacityFor($guests);

        return new self(
            $reference,
            $room,
            $category->code,
            $stay,
            self::guestName($guestName),
            $guests,
            // Le total est figé ici : un changement de tarif ne le modifie plus.
            $category->priceFor($stay),
            self::instant($now),
            null,
        );
    }

    /**
     * Relit une réservation enregistrée, sans rejouer les règles de sa création.
     */
    public static function restore(
        string $reference,
        int $room,
        string $categoryCode,
        Stay $stay,
        string $guestName,
        int $guests,
        Money $total,
        \DateTimeImmutable $bookedAt,
        ?\DateTimeImmutable $cancelledAt,
    ): self {
        return new self(
            $reference,
            $room,
            $categoryCode,
            $stay,
            $guestName,
            $guests,
            $total,
            self::instant($bookedAt),
            null === $cancelledAt ? null : self::instant($cancelledAt),
        );
    }

    public function cancel(\DateTimeImmutable $now): void
    {
        if ($this->isCancelled()) {
            throw new AlreadyCancelled();
        }

        if ($this->isTooLateToCancel($now)) {
            throw new CancellationTooLate();
        }

        $this->cancelledAt = self::instant($now);
    }

    public function isTooLateToCancel(\DateTimeImmutable $now): bool
    {
        return self::instant($now) > $this->cancellationDeadline();
    }

    public function isCancelled(): bool
    {
        return null !== $this->cancelledAt;
    }

    /**
     * Dernier instant permis : 15 h à Paris, deux jours avant l'arrivée.
     */
    public function cancellationDeadline(): \DateTimeImmutable
    {
        // L'heure est posée dans le fuseau de l'hôtel : retirer 48 heures serait faux au changement d'heure.
        return self::instant(HotelTime::on($this->stay->arrival->modify('-2 days'), 15));
    }

    private static function guestName(string $name): string
    {
        if (!mb_check_encoding($name, 'UTF-8')) {
            throw new InvalidGuestName();
        }

        $name = mb_trim($name);
        // Ni caractère de contrôle (Cc), que la base ne saurait pas tous enregistrer, ni séparateur de
        // ligne (Zl) ou de paragraphe (Zp) : un nom tient sur une ligne.
        if (1 !== preg_match('/^[^\p{Cc}\p{Zl}\p{Zp}]{2,100}$/u', $name)) {
            throw new InvalidGuestName();
        }
        // Les caractères de format (Cf) masquent du texte ou en inversent le sens. Seuls les liants
        // U+200C et U+200D sont gardés : certaines écritures en ont besoin.
        if (1 === preg_match('/[^\P{Cf}\x{200C}\x{200D}]/u', $name)) {
            throw new InvalidGuestName();
        }
        // Au moins une lettre, un chiffre, un signe ou un symbole, hors ceux qui s'affichent en blanc.
        if (1 !== preg_match('/(?![\x{115F}\x{1160}\x{2800}\x{3164}\x{FFA0}])[\p{L}\p{N}\p{P}\p{S}]/u', $name)) {
            throw new InvalidGuestName();
        }

        return $name;
    }

    private static function instant(\DateTimeImmutable $time): \DateTimeImmutable
    {
        return $time->setTimezone(new \DateTimeZone('UTC'))->setMicrosecond(0);
    }
}
