<?php

namespace App\Infrastructure\Persistence;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'room')]
class RoomRecord
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column]
        public int $number,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'category_code', referencedColumnName: 'code', nullable: false)]
        public RoomCategoryRecord $category,
    ) {
    }
}
