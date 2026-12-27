<?php

namespace App\Tests\Contract;

use App\Application\Port\Rooms;
use App\Domain\Money;
use App\Domain\RoomCategory;

/**
 * Ce que tout adaptateur de Rooms doit faire, une fois le catalogue() chargé à sa façon.
 */
trait RoomsContract
{
    abstract private function rooms(): Rooms;

    /**
     * Volontairement dans le désordre, avec deux catégories au même prix.
     *
     * @return list<array{RoomCategory, list<int>}>
     */
    private static function catalogue(): array
    {
        return [
            [new RoomCategory('family', 'Familiale', 4, Money::ofCents(18000)), [301]],
            [new RoomCategory('twin', 'Deux lits', 2, Money::ofCents(12000)), [202, 201]],
            [new RoomCategory('single', 'Simple', 1, Money::ofCents(9000)), [1]],
            [new RoomCategory('double', 'Double', 2, Money::ofCents(12000)), [102, 101]],
        ];
    }

    public function testCategoriesComeByPriceThenCode(): void
    {
        $codes = array_map(static fn (RoomCategory $category): string => $category->code, $this->rooms()->categories());

        self::assertSame(['single', 'double', 'twin', 'family'], $codes);
    }

    public function testACategoryComesBackIdentical(): void
    {
        $rooms = $this->rooms();
        $family = new RoomCategory('family', 'Familiale', 4, Money::ofCents(18000));

        self::assertEquals($family, $rooms->category('family'));
        self::assertEquals($family, $rooms->categories()[3]);
    }

    public function testNumbersComeInAscendingOrder(): void
    {
        $rooms = $this->rooms();

        self::assertSame([101, 102], $rooms->numbersIn('double'));
        self::assertSame([201, 202], $rooms->numbersIn('twin'));
    }

    public function testAnUnknownCodeGivesNothing(): void
    {
        $rooms = $this->rooms();

        self::assertNull($rooms->category('suite'));
        self::assertSame([], $rooms->numbersIn('suite'));
    }
}
