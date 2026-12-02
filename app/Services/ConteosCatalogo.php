<?php

namespace App\Services;

use App\Helpers\Permisos;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;

class ConteosCatalogo
{
    public function limitarBienesAlAmbito(Builder $query): Builder
    {
        $usuario = $this->usuarioActual();

        if (Permisos::normalizarRol($usuario->rol?->nombreRol) === 'ADMINISTRADOR') {
            return $query;
        }

        $programas = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
        $dependencias = app(AlcanceOrganizacional::class)->idsDependencias($usuario);

        return $query->whereHas('sala', function (Builder $salas) use ($programas, $dependencias): void {
            $salas->withTrashed()->where(function (Builder $unidad) use ($programas, $dependencias): void {
                $unidad->whereIn('idProgramaEstudio', $programas ?: [0])
                    ->orWhereIn('idDependencia', $dependencias ?: [0]);
            });
        });
    }

    public function limitarUsuariosAlAmbito(Builder $query): Builder
    {
        $usuario = $this->usuarioActual();

        if (Permisos::normalizarRol($usuario->rol?->nombreRol) === 'ADMINISTRADOR') {
            return $query;
        }

        $programas = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
        $dependencias = app(AlcanceOrganizacional::class)->idsDependencias($usuario);

        return $query->where(function (Builder $usuarios) use ($programas, $dependencias): void {
            if ($programas !== []) {
                $usuarios->whereHas('usuarioProgramaEstudios', function (Builder $asignaciones) use ($programas): void {
                    $asignaciones->where('acceso', true)->whereIn('idProgramaEstudio', $programas);
                });
            }

            if ($dependencias !== []) {
                $metodo = $programas === [] ? 'whereHas' : 'orWhereHas';
                $usuarios->{$metodo}('dependenciasAutorizadas', function (Builder $asignaciones) use ($dependencias): void {
                    $asignaciones->where('usuario_dependencias.acceso', true)
                        ->whereIn('dependencias.idDependencia', $dependencias);
                });
            }

            if ($programas === [] && $dependencias === []) {
                $usuarios->whereRaw('1 = 0');
            }
        });
    }

    private function usuarioActual(): Usuario
    {
        $usuario = Usuario::with(['rol', 'personal'])->find((int) session('idUsuario', 0));
        abort_unless($usuario && $usuario->cuentaHabilitada(), 403, 'La sesión no está habilitada.');

        return $usuario;
    }
}
