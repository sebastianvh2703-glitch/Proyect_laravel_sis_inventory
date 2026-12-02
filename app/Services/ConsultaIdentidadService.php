<?php

namespace App\Services;

use App\Contracts\ProveedorIdentidad;
use App\Contracts\ProveedorIdentidadSimulado;
use App\Exceptions\ErrorTecnicoProveedorIdentidad;
use App\Models\TipoDocumento;
use LogicException;

/**
 * Coordinador sin proveedores habilitados por defecto. No persiste ni registra consultas.
 */
final class ConsultaIdentidadService
{
    /**
     * @param array<string, ProveedorIdentidad> $proveedoresPorTipo
     * @param array<string, bool> $proveedoresHabilitados
     */
    public function __construct(
        private readonly array $proveedoresPorTipo = [],
        private readonly array $proveedoresHabilitados = []
    ) {
    }

    public function consultar(
        mixed $idTipoDocumento,
        mixed $numeroDocumento,
        ?int $idPersonal = null
    ): ResultadoConsultaIdentidad
    {
        $datos = ReglasDocumentoPersonal::validarParaConsulta($idTipoDocumento, $numeroDocumento, $idPersonal);
        $tipo = TipoDocumento::query()
            ->where('idTipoDocumento', (int) $datos['idTipoDocumento'])
            ->where('st_registro', true)
            ->firstOrFail();
        $codigo = (string) $tipo->codigo;

        $proveedor = $this->proveedoresPorTipo[$codigo] ?? null;
        if ($proveedor === null) {
            return ResultadoConsultaIdentidad::noHabilitado();
        }

        if (!$proveedor instanceof ProveedorIdentidad || !$proveedor->soporta($codigo)) {
            return ResultadoConsultaIdentidad::noCompatible();
        }

        if (($this->proveedoresHabilitados[$codigo] ?? false) !== true) {
            return ResultadoConsultaIdentidad::noHabilitado();
        }

        try {
            $resultado = $proveedor->consultar((string) $datos['numeroDocumento']);
        } catch (ErrorTecnicoProveedorIdentidad) {
            return ResultadoConsultaIdentidad::indisponible();
        }

        if (!$resultado instanceof ResultadoConsultaIdentidad) {
            throw new LogicException('El proveedor de identidad devolvió un resultado no normalizado.');
        }

        return $resultado;
    }

    public function estaHabilitadoPara(string $codigoTipoDocumento): bool
    {
        $proveedor = $this->proveedoresPorTipo[$codigoTipoDocumento] ?? null;

        return $proveedor instanceof ProveedorIdentidad
            && $proveedor->soporta($codigoTipoDocumento)
            && ($this->proveedoresHabilitados[$codigoTipoDocumento] ?? false) === true;
    }

    public function esSimuladoPara(string $codigoTipoDocumento): bool
    {
        return $this->estaHabilitadoPara($codigoTipoDocumento)
            && ($this->proveedoresPorTipo[$codigoTipoDocumento] ?? null) instanceof ProveedorIdentidadSimulado;
    }
}
