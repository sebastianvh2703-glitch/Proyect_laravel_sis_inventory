<?php

namespace App\Services;

use App\Contracts\ProveedorIdentidadExterno;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Adaptador Decolecta para RUC. No persiste ni registra los datos recibidos. */
final class ProveedorIdentidadDecolectaRuc implements ProveedorIdentidadExterno
{
    private const URL = 'https://api.decolecta.com/v1/sunat/ruc/full';
    private const MAX_RESPUESTA_BYTES = 65536;

    public function __construct(
        private readonly string $token,
        private readonly int $connectTimeout = 3,
        private readonly int $timeout = 8
    ) {
    }

    public function soporta(string $codigoTipoDocumento): bool
    {
        return $codigoTipoDocumento === 'RUC';
    }

    public function consultar(string $numeroDocumento): ResultadoConsultaIdentidad
    {
        if (!preg_match('/^[0-9]{11}$/D', $numeroDocumento)) {
            return ResultadoConsultaIdentidad::noCompatible();
        }

        if (trim($this->token) === '') {
            return ResultadoConsultaIdentidad::noHabilitado();
        }

        try {
            $respuesta = Http::acceptJson()
                ->withHeaders(['Content-Type' => 'application/json'])
                ->withToken($this->token)
                ->withOptions($this->opcionesTransporte())
                ->get(self::URL, ['numero' => $numeroDocumento]);
        } catch (ConnectionException) {
            return ResultadoConsultaIdentidad::indisponible();
        }

        if ($respuesta->status() === 404) {
            return ResultadoConsultaIdentidad::noEncontrado();
        }

        if ($respuesta->status() === 401) {
            return ResultadoConsultaIdentidad::credencialesRechazadas();
        }

        if ($respuesta->status() === 403) {
            return ResultadoConsultaIdentidad::accesoDenegado();
        }

        if (in_array($respuesta->status(), [400, 422], true)) {
            return ResultadoConsultaIdentidad::solicitudRechazada();
        }

        if ($respuesta->status() === 429 || $respuesta->serverError() || !$respuesta->successful()) {
            return ResultadoConsultaIdentidad::indisponible();
        }

        try {
            $cuerpo = $respuesta->toPsrResponse()->getBody();
            $contenido = '';
            do {
                $restante = self::MAX_RESPUESTA_BYTES + 1 - strlen($contenido);
                $parte = $cuerpo->read(min(8192, $restante));
                if ($parte === '') {
                    break;
                }
                $contenido .= $parte;
            } while (strlen($contenido) <= self::MAX_RESPUESTA_BYTES && !$cuerpo->eof());

            if (!$cuerpo->eof() && strlen($contenido) <= self::MAX_RESPUESTA_BYTES) {
                return ResultadoConsultaIdentidad::indisponible();
            }
        } catch (\Throwable) {
            return ResultadoConsultaIdentidad::indisponible();
        }

        if (strlen($contenido) > self::MAX_RESPUESTA_BYTES) {
            return ResultadoConsultaIdentidad::respuestaIncompleta();
        }

        $datos = json_decode($contenido, true);
        if (!is_array($datos)
            || !is_string($datos['numero_documento'] ?? null)
            || $datos['numero_documento'] !== $numeroDocumento) {
            return ResultadoConsultaIdentidad::respuestaIncompleta();
        }

        $nombre = $this->texto($datos['razon_social'] ?? null, 150, true);
        if ($nombre === null) {
            return ResultadoConsultaIdentidad::respuestaIncompleta();
        }

        $normalizados = ['ruc' => $numeroDocumento, 'nombre' => $nombre];
        $camposTexto = [
            'direccion' => ['direccion', 150],
            'estado' => ['estado', 80],
            'condicion' => ['condicion', 80],
            'ubigeo' => ['ubigeo', 12],
            'viaTipo' => ['via_tipo', 40],
            'viaNombre' => ['via_nombre', 150],
            'zonaCodigo' => ['zona_codigo', 40],
            'zonaTipo' => ['zona_tipo', 100],
            'numero' => ['numero', 40],
            'interior' => ['interior', 40],
            'lote' => ['lote', 40],
            'departamento' => ['departamento', 100],
            'provincia' => ['provincia', 100],
            'distrito' => ['distrito', 100],
            'dpto' => ['dpto', 40],
            'manzana' => ['manzana', 40],
            'kilometro' => ['kilometro', 40],
            'tipo' => ['tipo', 150],
            'actividadEconomica' => ['actividad_economica', 300],
            'numeroTrabajadores' => ['numero_trabajadores', 40],
            'tipoFacturacion' => ['tipo_facturacion', 100],
            'tipoContabilidad' => ['tipo_contabilidad', 100],
            'comercioExterior' => ['comercio_exterior', 100],
        ];

        foreach ($camposTexto as $destino => [$origen, $maximo]) {
            if (!array_key_exists($origen, $datos) || $datos[$origen] === null) {
                continue;
            }

            if (is_string($datos[$origen]) && trim($datos[$origen]) === '') {
                continue;
            }

            $valor = $this->texto($datos[$origen], $maximo);
            if ($valor === null) {
                return ResultadoConsultaIdentidad::respuestaIncompleta();
            }

            $normalizados[$destino] = $valor;
        }

        foreach ([
            'esAgenteRetencion' => 'es_agente_retencion',
            'esBuenContribuyente' => 'es_buen_contribuyente',
        ] as $destino => $origen) {
            if (!array_key_exists($origen, $datos) || $datos[$origen] === null) {
                continue;
            }

            if (!is_bool($datos[$origen])) {
                return ResultadoConsultaIdentidad::respuestaIncompleta();
            }

            $normalizados[$destino] = $datos[$origen];
        }

        if (array_key_exists('locales_anexos', $datos)) {
            $locales = $datos['locales_anexos'];
            if ($locales !== null && (!is_array($locales) || !array_is_list($locales) || count($locales) > 100)) {
                return ResultadoConsultaIdentidad::respuestaIncompleta();
            }

            if ($locales !== null) {
                try {
                    $jsonLocales = json_encode($locales, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                } catch (\JsonException) {
                    return ResultadoConsultaIdentidad::respuestaIncompleta();
                }

                if (strlen($jsonLocales) > 32768) {
                    return ResultadoConsultaIdentidad::respuestaIncompleta();
                }
            }

            $normalizados['localesAnexos'] = $locales;
        }

        return ResultadoConsultaIdentidad::documentoEncontrado($normalizados);
    }

    private function texto(mixed $valor, int $maximo = 150, bool $obligatorio = false): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (!is_string($valor) || !mb_check_encoding($valor, 'UTF-8')) {
            return null;
        }

        $valor = trim($valor);
        if ($valor === '' || mb_strlen($valor) > $maximo || preg_match('/[\x00-\x1F\x7F]/u', $valor) === 1) {
            return null;
        }

        return $valor;
    }

    /** @return array{connect_timeout: int, timeout: int, allow_redirects: false, verify: true, stream: true} */
    private function opcionesTransporte(): array
    {
        return [
            'connect_timeout' => max(1, $this->connectTimeout),
            'timeout' => max(1, $this->timeout),
            'allow_redirects' => false,
            'verify' => true,
            'stream' => true,
        ];
    }
}
