<?php

namespace App\Tests\Infrastructure;

use App\Infrastructure\RandomBookingReferences;
use PHPUnit\Framework\TestCase;

final class RandomBookingReferencesTest extends TestCase
{
    public function testReferencesUseTheWholeAlphabetAndNeverRepeat(): void
    {
        $references = new RandomBookingReferences();
        $drawn = [];
        for ($i = 0; $i < 1000; ++$i) {
            $drawn[] = $reference = $references->next();
            self::assertMatchesRegularExpression('/^[23456789ABCDEFGHJKMNPQRSTVWXYZ]{16}$/D', $reference);
        }

        self::assertCount(1000, array_unique($drawn));
        // 16 000 tirages parmi 30 caractères : en manquer un seul voudrait dire qu'il n'est jamais tiré.
        self::assertSame('23456789ABCDEFGHJKMNPQRSTVWXYZ', count_chars(implode('', $drawn), 3));
    }
}
