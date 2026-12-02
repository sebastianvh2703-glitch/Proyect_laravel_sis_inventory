<?php

namespace App\Services;

final class ResultadoConsultaIdentidad
{
    public const ENCONTRADO = 'encontrado';
    public const NO_ENCONTRADO = 'no_encontrado';
    public const RESPUESTA_INCOMPLETA = 'respuesta_incompleta';
    public const NO_HABILITADO = 'no_habilitado';
    public const NO_COMPATIBLE = 'no_compatible';
    public const INDISPONIBLE = 'indisponible';

    private function __construct(
        public readonly string $estado,
        public readonly ?string $nombreSugerido = null,
        public readonly ?string $apellidoSugerido = null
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

    public static function noCompatible(): self
    {
        return new self(self::NO_COMPATIBLE);
    }

    public static function indisponible(): self
    {
        return new self(self::INDISPONIBLE);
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
