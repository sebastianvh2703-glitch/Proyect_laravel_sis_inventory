<?php

namespace App\Services;

use App\Contracts\ProveedorIdentidadExterno;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Adaptador de Decolecta para consultas DNI, sin persistencia ni logging de datos. */
final class ProveedorIdentidadDecolectaDni implements ProveedorIdentidadExterno
{
    private const URL = 'https://api.decolecta.com/v1/reniec/dni';
    private const MAX_RESPUESTA_BYTES = 65536;

    public function __construct(
        private readonly string $token,
        private readonly int $connectTimeout = 3,
        private readonly int $timeout = 8
    ) {
    }

    public function soporta(string $codigoTipoDocumento): bool
    {
        return $codigoTipoDocumento === 'DNI';
    }

    public function consultar(string $numeroDocumento): ResultadoConsultaIdentidad
    {
        if (!preg_match('/^[0-9]{8}$/D', $numeroDocumento)) {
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
        if (!is_array($datos)) {
            return ResultadoConsultaIdentidad::respuestaIncompleta();
        }

        if (!is_string($datos['document_number'] ?? null)
            || $datos['document_number'] !== $numeroDocumento
            || !is_string($datos['full_name'] ?? null)
            || trim($datos['full_name']) === ''
            || !array_key_exists('second_last_name', $datos)
            || !is_string($datos['second_last_name'])) {
            return ResultadoConsultaIdentidad::respuestaIncompleta();
        }

        $nombre = $datos['first_name'] ?? null;
        $primerApellido = $datos['first_last_name'] ?? null;
        $segundoApellido = $datos['second_last_name'] ?? null;

        if (!is_string($nombre) || trim($nombre) === ''
            || !is_string($primerApellido) || trim($primerApellido) === '') {
            return ResultadoConsultaIdentidad::respuestaIncompleta();
        }

        $apellido = trim($primerApellido);
        if (trim($segundoApellido) !== '') {
            $apellido .= ' ' . trim($segundoApellido);
        }

        return ResultadoConsultaIdentidad::encontrado($nombre, $apellido);
    }

    /**
     * Opciones efectivas entregadas a Guzzle por PendingRequest::withOptions().
     *
     * @return array{connect_timeout: int, timeout: int, allow_redirects: false, verify: true, stream: true}
     */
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
