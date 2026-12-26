<?php

namespace App\Services\Flow\Alerts;

use App\Models\StaffAlert;

/**
 * Un canal de livrare a alertelor catre dispozitive: aplicatia echipei (citeste din baza de date), notificari push pe
 * telefoane (etapa 2) sau ecusoanele unui producator (adaptor separat). Logica fluxului nu depinde de hardware.
 */
interface AlertChannel
{
    public function send(StaffAlert $alert): void;
}
