<?php

namespace App\Infrastructure\Persistence;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'room_category')]
class RoomCategoryRecord
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 32)]
        public string $code,
        #[ORM\Column(length: 100)]
        public string $name,
        #[ORM\Column]
        public int $capacity,
        #[ORM\Column]
        public int $nightlyPriceCents,
    ) {
    }
}
