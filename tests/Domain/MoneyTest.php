<?php

namespace App\Tests\Domain;

use App\Domain\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function testAmountsAreCents(): void
    {
        self::assertSame(12000, Money::ofCents(12000)->cents);
    }

    public function testZeroIsAllowed(): void
    {
        self::assertSame(0, Money::ofCents(0)->cents);
    }

    public function testANegativeAmountIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Money::ofCents(-1);
    }

    public function testTimesReturnsANewAmount(): void
    {
        $price = Money::ofCents(12000);

        self::assertSame(36000, $price->times(3)->cents);
        self::assertSame(12000, $price->cents);
    }
}
