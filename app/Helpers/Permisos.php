<?php

namespace App\Helpers;

class Permisos
{
    public static function rolActual(): string
    {
        $rol = session('rol', session('nomRol', ''));

        return mb_strtoupper(trim((string) $rol));
    }

    public static function esAdmin(): bool
    {
        return in_array(self::rolActual(), ['ADMINISTRADOR'], true);
    }

    public static function esCoordinador(): bool
    {
        return in_array(self::rolActual(), ['COORDINADOR DE AREA', 'COORDINADOR'], true);
    }

    public static function esAsistente(): bool
    {
        return in_array(self::rolActual(), ['ASISTENTE DE SALA', 'ASISTENTE'], true);
    }

    public static function esConsulta(): bool
    {
        return in_array(self::rolActual(), ['CONSULTA'], true);
    }

    public static function puedeEditar(): bool
    {
        return self::esAdmin() || self::esCoordinador();
    }

    public static function programasPermitidos(): array
    {
        $programas = session('programas', []);

        if (!is_array($programas)) {
            return [];
        }

        return array_map('intval', array_values($programas));
    }
}
