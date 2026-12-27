<?php

namespace App\Application\Port;

/**
 * Un port, car le hasard est une ressource extérieure : les tests veulent des références connues.
 */
interface BookingReferences
{
    public function next(): string;
}
