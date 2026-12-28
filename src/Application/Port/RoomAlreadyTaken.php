<?php

namespace App\Application\Port;

/**
 * La chambre a été prise entre la lecture et l'écriture. Ce n'est pas un refus : une autre peut convenir.
 */
final class RoomAlreadyTaken extends \RuntimeException
{
}
