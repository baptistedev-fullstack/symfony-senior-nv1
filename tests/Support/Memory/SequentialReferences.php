<?php

namespace App\Tests\Support\Memory;

use App\Application\Port\BookingReferences;

final class SequentialReferences implements BookingReferences
{
    private int $last = 0;

    public function next(): string
    {
        return 'REF-'.++$this->last;
    }
}
