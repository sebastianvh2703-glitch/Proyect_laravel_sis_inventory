<?php

namespace App\Contracts;

use App\Services\ResultadoConsultaIdentidad;

interface ProveedorIdentidad
{
    public function soporta(string $codigoTipoDocumento): bool;

    public function consultar(string $numeroDocumento): ResultadoConsultaIdentidad;
}
