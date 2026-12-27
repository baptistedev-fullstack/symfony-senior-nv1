<?php

// Une personne qui réserve la suite, dans son propre processus. Écrit « réservé », ou la classe de l'erreur.

use App\Application\BookingRequest;
use App\Application\BookRoom;
use App\Application\Port\BookingReferences;
use App\Application\Port\Bookings;
use App\Application\Port\Rooms;
use App\Kernel;
use App\Tests\Support\Memory\FixedClock;
use App\Tests\Support\Race\BookingsBehindBarrier;
use Doctrine\DBAL\Connection;

require dirname(__DIR__, 2).'/bootstrap.php';

$kernel = new Kernel('test', true);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');

$bookRoom = new BookRoom(
    $container->get(Rooms::class),
    new BookingsBehindBarrier($container->get(Bookings::class), $container->get(Connection::class)),
    $container->get(BookingReferences::class),
    FixedClock::at('2027-03-01 10:00:00'),
);

try {
    $bookRoom(new BookingRequest(new DateTimeImmutable('2027-03-12'), new DateTimeImmutable('2027-03-15'), 'suite', 2, 'Ada Martin'));
    echo 'réservé';
} catch (Throwable $error) {
    echo $error::class;
    fwrite(\STDERR, $error->getMessage());
}
