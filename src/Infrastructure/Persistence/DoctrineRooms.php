<?php

namespace App\Infrastructure\Persistence;

use App\Application\Port\Rooms;
use App\Domain\Money;
use App\Domain\RoomCategory;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineRooms implements Rooms
{
    public function __construct(private ManagerRegistry $registry)
    {
    }

    public function categories(): array
    {
        $records = $this->registry->getRepository(RoomCategoryRecord::class)->findBy([], ['nightlyPriceCents' => 'ASC', 'code' => 'ASC']);

        return array_map(self::toDomain(...), $records);
    }

    public function category(string $code): ?RoomCategory
    {
        $record = $this->registry->getRepository(RoomCategoryRecord::class)->find($code);

        return null === $record ? null : self::toDomain($record);
    }

    public function numbersIn(string $code): array
    {
        $rooms = $this->registry->getRepository(RoomRecord::class)->findBy(['category' => $code], ['number' => 'ASC']);

        return array_map(static fn (RoomRecord $room): int => $room->number, $rooms);
    }

    private static function toDomain(RoomCategoryRecord $record): RoomCategory
    {
        return new RoomCategory($record->code, $record->name, $record->capacity, Money::ofCents($record->nightlyPriceCents));
    }
}
