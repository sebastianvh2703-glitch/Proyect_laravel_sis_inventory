<?php

namespace App\Services;

use App\Contracts\ProveedorIdentidadSimulado;
use LogicException;

/**
 * Proveedor ficticio para demostraciones locales. Nunca verifica identidades.
 */
final class ProveedorIdentidadSimuladoLocal implements ProveedorIdentidadSimulado
{
    public function __construct()
    {
        if (!app()->environment('local', 'testing')) {
            throw new LogicException('La simulación de identidad solo está disponible en local y pruebas.');
        }
    }

    public function soporta(string $codigoTipoDocumento): bool
    {
        return in_array($codigoTipoDocumento, ['DNI', 'CE', 'PASAPORTE'], true);
    }

    public function consultar(string $numeroDocumento): ResultadoConsultaIdentidad
    {
        $escenario = match ($numeroDocumento) {
            'CE-DEMO-FOUND' => 0,
            'CE-DEMO-NOTFOUND' => 1,
            'CE-DEMO-INCOMPLETE' => 2,
            'CE-DEMO-UNAVAILABLE' => 3,
            default => hexdec(substr(hash('crc32b', $numeroDocumento), -2)) % 4,
        };

        // Datos inequívocamente ficticios; el servicio no persiste el documento ni el resultado.
        return match ($escenario) {
            0 => ResultadoConsultaIdentidad::encontrado('NOMBRE FICTICIO', 'SUGERENCIA NO OFICIAL'),
            1 => ResultadoConsultaIdentidad::noEncontrado(),
            2 => ResultadoConsultaIdentidad::respuestaIncompleta('SUGERENCIA INCOMPLETA', null),
            default => ResultadoConsultaIdentidad::indisponible(),
        };
    }
}
