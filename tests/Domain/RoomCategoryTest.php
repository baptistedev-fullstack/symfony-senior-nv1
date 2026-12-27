<?php

namespace App\Tests\Domain;

use App\Domain\Money;
use App\Domain\Refusal\NoGuest;
use App\Domain\Refusal\TooManyGuests;
use App\Domain\RoomCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RoomCategoryTest extends TestCase
{
    /**
     * @return iterable<string, array{int, class-string<\Throwable>|null}>
     */
    public static function guests(): iterable
    {
        yield 'personne' => [0, NoGuest::class];
        yield 'nombre négatif' => [-1, NoGuest::class];
        yield 'une personne' => [1, null];
        yield 'la capacité' => [2, null];
        yield 'une de trop' => [3, TooManyGuests::class];
    }

    /**
     * @param class-string<\Throwable>|null $expectedRefusal
     */
    #[DataProvider('guests')]
    public function testCapacityIsALimit(int $guests, ?string $expectedRefusal): void
    {
        $category = new RoomCategory('double', 'Double', 2, Money::ofCents(12000));

        if (null !== $expectedRefusal) {
            $this->expectException($expectedRefusal);
        } else {
            $this->expectNotToPerformAssertions();
        }

        $category->checkCapacityFor($guests);
    }
}
