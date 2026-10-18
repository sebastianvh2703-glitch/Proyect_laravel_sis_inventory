<?php

namespace App\Helpers;

class Permisos
{
    public static function normalizarRol(?string $rol): string
    {
        $rol = trim((string) ($rol ?? ''));
        $rol = mb_strtoupper($rol);
        $rol = str_replace(['Á', 'É', 'Í', 'Ó', 'Ú', 'Ñ'], ['A', 'E', 'I', 'O', 'U', 'N'], $rol);
        $rol = preg_replace('/\s+/', ' ', $rol);

        $alias = [
            'ADMINISTRADOR' => 'ADMINISTRADOR',
            'COORDINADOR DE AREA' => 'COORDINADOR',
            'COORDINADOR' => 'COORDINADOR',
            'ASISTENTE DE SALA' => 'ASISTENTE',
            'ASISTENTE' => 'ASISTENTE',
            'CONSULTA' => 'CONSULTA',
        ];

        return $alias[$rol] ?? $rol;
    }

    public static function rolActual(): string
    {
        $rol = session('rol', session('nomRol', session('nombreRol', '')));

        return self::normalizarRol((string) $rol);
    }

    public static function esAdmin(): bool
    {
        return self::rolActual() === 'ADMINISTRADOR';
    }

    public static function esCoordinador(): bool
    {
        return self::rolActual() === 'COORDINADOR';
    }

    public static function esAsistente(): bool
    {
        return self::rolActual() === 'ASISTENTE';
    }

    public static function esConsulta(): bool
    {
        return self::rolActual() === 'CONSULTA';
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
