<?php

namespace App\Infrastructure;

use App\Application\Refusal\BookingNotFound;
use App\Domain\Money;

/**
 * Ce que le web et la console lisent et écrivent de la même façon.
 */
final class Formats
{
    /** Un code de catégorie possible. Le reste n'atteint pas la base, qui refuserait certains octets. */
    public const CATEGORY_CODE = '[a-z0-9-]{1,32}';

    /**
     * XXXX-XXXX-XXXX-XXXX, plus facile à recopier.
     */
    public static function reference(string $reference): string
    {
        return implode('-', str_split($reference, 4));
    }

    /**
     * La référence telle que gardée, à partir de celle recopiée, avec ou sans tirets, en toute casse.
     */
    public static function parseReference(string $typed): string
    {
        $reference = strtoupper(str_replace('-', '', $typed));
        if (1 !== preg_match('/^[A-Z0-9]{16}$/D', $reference)) {
            throw new BookingNotFound();
        }

        return $reference;
    }

    public static function euros(Money $money): string
    {
        return (string) (new \NumberFormatter('fr_FR', \NumberFormatter::CURRENCY))->formatCurrency($money->cents / 100, 'EUR');
    }
}
