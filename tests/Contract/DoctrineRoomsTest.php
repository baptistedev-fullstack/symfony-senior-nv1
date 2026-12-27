<?php

namespace App\Tests\Contract;

use App\Application\Port\Rooms;
use App\Infrastructure\Persistence\DoctrineRooms;
use App\Infrastructure\Persistence\RoomCategoryRecord;
use App\Infrastructure\Persistence\RoomRecord;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineRoomsTest extends KernelTestCase
{
    use RoomsContract;

    private function rooms(): Rooms
    {
        $registry = self::getContainer()->get('doctrine');
        $manager = $registry->getManager();

        foreach (self::catalogue() as [$category, $numbers]) {
            $record = new RoomCategoryRecord($category->code, $category->name, $category->capacity, $category->nightlyPrice->cents);
            $manager->persist($record);
            foreach ($numbers as $number) {
                $manager->persist(new RoomRecord($number, $record));
            }
        }
        $manager->flush();
        // Tout sera relu dans la base.
        $manager->clear();

        return new DoctrineRooms($registry);
    }
}
