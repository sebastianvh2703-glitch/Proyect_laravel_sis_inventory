<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;
use App\Models\Usuario;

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

    public static function puedeGestionarUsuario(?Usuario $usuarioActual, ?Usuario $usuarioDestino): bool
    {
        if (!$usuarioActual || !$usuarioActual->st_registro || !$usuarioActual->rol || !$usuarioActual->rol->st_registro || !$usuarioDestino) {
            return false;
        }

        $rolActual = self::normalizarRol((string) $usuarioActual->rol->nombreRol);
        if ($rolActual === 'ADMINISTRADOR') {
            return true;
        }

        $rolDestino = self::normalizarRol((string) ($usuarioDestino->rol?->nombreRol ?? ''));
        if ($rolActual !== 'COORDINADOR' || !in_array($rolDestino, ['ASISTENTE', 'CONSULTA'], true)) {
            return false;
        }

        $idsProgramas = Usuario::idsProgramasPermitidosParaSesion((int) $usuarioActual->idUsuario);

        return $idsProgramas !== []
            && $usuarioDestino->usuarioProgramaEstudios()
                ->where('acceso', true)
                ->whereIn('idProgramaEstudio', $idsProgramas)
                ->exists();
    }

    public static function puedeEditar(): bool
    {
        return self::esAdmin() || self::esCoordinador();
    }

    public static function catalogosDisponibles(): array
    {
        return ['tipo', 'marca', 'modelo', 'estado', 'rol'];
    }

    public static function puedeEditarCatalogo(string $catalogo, ?int $idUsuario = null): bool
    {
        if (!in_array($catalogo, self::catalogosDisponibles(), true)) {
            return false;
        }

        if ($catalogo === 'rol') {
            return self::esAdmin();
        }

        if (self::esAdmin()) {
            return true;
        }

        if (!self::puedeEditar()) {
            return false;
        }

        $idUsuario = $idUsuario ?? (int) session('idUsuario');
        if ($idUsuario <= 0) {
            return false;
        }

        $permiso = DB::table('usuario_catalogos')
            ->where('idUsuario', $idUsuario)
            ->where('catalogo', $catalogo)
            ->value('puede_editar');

        // Si todavía no existe configuración, conservar el acceso histórico.
        return $permiso === null ? true : (bool) $permiso;
    }

    public static function permisosCatalogosActuales(): array
    {
        $permisos = [];
        foreach (self::catalogosDisponibles() as $catalogo) {
            $permisos[$catalogo] = self::puedeEditarCatalogo($catalogo);
        }
        return $permisos;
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
