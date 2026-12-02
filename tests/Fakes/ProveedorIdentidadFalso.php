<?php

namespace Tests\Fakes;

use App\Contracts\ProveedorIdentidad;
use App\Services\ResultadoConsultaIdentidad;
use Closure;

final class ProveedorIdentidadFalso implements ProveedorIdentidad
{
    public array $documentosConsultados = [];

    public function __construct(
        private readonly array $tiposSoportados,
        private readonly Closure $respuesta
    ) {
    }

    public function soporta(string $codigoTipoDocumento): bool
    {
        return in_array($codigoTipoDocumento, $this->tiposSoportados, true);
    }

    public function consultar(string $numeroDocumento): ResultadoConsultaIdentidad
    {
        $this->documentosConsultados[] = $numeroDocumento;

        return ($this->respuesta)($numeroDocumento);
    }
}
