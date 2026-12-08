<?php

namespace App\Services;

final class ResultadoConsultaIdentidad
{
    public const ENCONTRADO = 'encontrado';
    public const NO_ENCONTRADO = 'no_encontrado';
    public const RESPUESTA_INCOMPLETA = 'respuesta_incompleta';
    public const NO_HABILITADO = 'no_habilitado';
    public const CREDENCIALES_RECHAZADAS = 'credenciales_rechazadas';
    public const ACCESO_DENEGADO = 'acceso_denegado';
    public const SOLICITUD_RECHAZADA = 'solicitud_rechazada';
    public const NO_COMPATIBLE = 'no_compatible';
    public const INDISPONIBLE = 'indisponible';
    public const LIMITE_ALCANZADO = 'limite_alcanzado';

    private function __construct(
        public readonly string $estado,
        public readonly ?string $nombreSugerido = null,
        public readonly ?string $apellidoSugerido = null,
        public readonly array $datosNormalizados = []
    ) {
    }

    public static function encontrado(mixed $nombre, mixed $apellido): self
    {
        $nombreValido = self::normalizarNombre($nombre);
        $apellidoValido = self::normalizarNombre($apellido);

        if ($nombreValido === null || $apellidoValido === null) {
            return new self(self::RESPUESTA_INCOMPLETA, $nombreValido, $apellidoValido);
        }

        return new self(self::ENCONTRADO, $nombreValido, $apellidoValido);
    }

    /** Resultado normalizado de una consulta empresarial, limitado al esquema actual de la aplicación. */
    public static function documentoEncontrado(array $datos): self
    {
        $limitesTexto = [
            'ruc' => 11, 'nombre' => 150, 'direccion' => 150, 'estado' => 80,
            'condicion' => 80, 'ubigeo' => 12, 'viaTipo' => 40, 'viaNombre' => 150,
            'zonaCodigo' => 40, 'zonaTipo' => 100, 'numero' => 40, 'interior' => 40,
            'lote' => 40, 'departamento' => 100, 'provincia' => 100, 'distrito' => 100,
            'dpto' => 40, 'manzana' => 40, 'kilometro' => 40, 'tipo' => 150,
            'actividadEconomica' => 300, 'numeroTrabajadores' => 40,
            'tipoFacturacion' => 100, 'tipoContabilidad' => 100, 'comercioExterior' => 100,
        ];
        $permitidos = array_merge(array_keys($limitesTexto), [
            'esAgenteRetencion', 'esBuenContribuyente', 'localesAnexos',
        ]);
        $normalizados = [];

        foreach ($permitidos as $campo) {
            $valor = $datos[$campo] ?? null;
            if ($valor === null || $valor === '') {
                continue;
            }

            if (array_key_exists($campo, $limitesTexto)) {
                if (!is_string($valor) || !mb_check_encoding($valor, 'UTF-8')
                    || trim($valor) === '' || mb_strlen($valor) > $limitesTexto[$campo]
                    || preg_match('/[\x00-\x1F\x7F]/u', $valor) === 1) {
                    return self::respuestaIncompleta();
                }

                if ($campo === 'ruc' && preg_match('/^[0-9]{11}$/D', $valor) !== 1) {
                    return self::respuestaIncompleta();
                }

                $normalizados[$campo] = trim($valor);
                continue;
            }

            if (in_array($campo, ['esAgenteRetencion', 'esBuenContribuyente'], true)) {
                if (!is_bool($valor)) {
                    return self::respuestaIncompleta();
                }
                $normalizados[$campo] = $valor;
                continue;
            }

            if (!is_array($valor) || !array_is_list($valor) || count($valor) > 100) {
                return self::respuestaIncompleta();
            }

            try {
                $json = json_encode($valor, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            } catch (\JsonException) {
                return self::respuestaIncompleta();
            }

            if (strlen($json) > 32768) {
                return self::respuestaIncompleta();
            }

            $normalizados[$campo] = $valor;
        }

        if (!isset($normalizados['ruc'], $normalizados['nombre'])) {
            return self::respuestaIncompleta();
        }

        return new self(self::ENCONTRADO, null, null, $normalizados);
    }

    public static function respuestaIncompleta(mixed $nombre = null, mixed $apellido = null): self
    {
        return new self(
            self::RESPUESTA_INCOMPLETA,
            self::normalizarNombre($nombre),
            self::normalizarNombre($apellido)
        );
    }

    public static function noEncontrado(): self
    {
        return new self(self::NO_ENCONTRADO);
    }

    public static function noHabilitado(): self
    {
        return new self(self::NO_HABILITADO);
    }

    public static function credencialesRechazadas(): self
    {
        return new self(self::CREDENCIALES_RECHAZADAS);
    }

    public static function accesoDenegado(): self
    {
        return new self(self::ACCESO_DENEGADO);
    }

    public static function solicitudRechazada(): self
    {
        return new self(self::SOLICITUD_RECHAZADA);
    }

    public static function noCompatible(): self
    {
        return new self(self::NO_COMPATIBLE);
    }

    public static function indisponible(): self
    {
        return new self(self::INDISPONIBLE);
    }

    public static function limiteAlcanzado(): self
    {
        return new self(self::LIMITE_ALCANZADO);
    }

    public function comoArray(): array
    {
        return [
            'estado' => $this->estado,
            'nombre' => $this->nombreSugerido,
            'apellido' => $this->apellidoSugerido,
        ];
    }

    private static function normalizarNombre(mixed $valor): ?string
    {
        if (!is_string($valor) || !mb_check_encoding($valor, 'UTF-8')) {
            return null;
        }

        $valor = trim($valor);
        if ($valor === '' || mb_strlen($valor) > 60 || preg_match('/[\x00-\x1F\x7F]/u', $valor) === 1) {
            return null;
        }

        return $valor;
    }
}
