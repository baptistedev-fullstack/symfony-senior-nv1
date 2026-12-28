<?php

namespace App\Application;

use App\Application\Port\Rooms;
use App\Application\Refusal\NoRoomLeft;
use App\Application\Refusal\UnknownCategory;

/**
 * L'offre pour une catégorie choisie. La recherche seule ne dit pas pourquoi une catégorie manque :
 * inconnue, trop petite ou complète.
 */
final readonly class QuoteStay
{
    public function __construct(
        private Rooms $rooms,
        private SearchAvailability $search,
    ) {
    }

    public function __invoke(string $categoryCode, \DateTimeImmutable $arrival, \DateTimeImmutable $departure, int $guests): AvailableCategory
    {
        $category = $this->rooms->category($categoryCode) ?? throw new UnknownCategory();
        // La recherche vérifie d'abord les dates et le nombre de personnes.
        $available = ($this->search)($arrival, $departure, $guests);
        $category->checkCapacityFor($guests);

        foreach ($available as $offer) {
            if ($offer->category->code === $category->code) {
                return $offer;
            }
        }

        throw new NoRoomLeft();
    }
}
