<?php

namespace App\Services;

use App\Helpers\Permisos;
use App\Models\Dependencia;
use App\Models\Sala;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

class AlcanceOrganizacional
{
    public function usuarioActual(): Usuario
    {
        $usuario = Usuario::with(['rol', 'personal'])->find((int) session('idUsuario', 0));
        abort_unless($usuario && $usuario->cuentaHabilitada(), 403, 'La sesión no está habilitada.');

        return $usuario;
    }

    public function esAdministrador(Usuario $usuario): bool
    {
        return Permisos::normalizarRol($usuario->rol?->nombreRol) === 'ADMINISTRADOR';
    }

    public function idsProgramas(Usuario $usuario): array
    {
        return Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
    }

    public function idsDependencias(Usuario $usuario): array
    {
        return DB::table('usuario_dependencias')
            ->where('idUsuario', $usuario->idUsuario)
            ->where('acceso', true)
            ->pluck('idDependencia')->map(fn ($id) => (int) $id)->all();
    }

    public function estaEnAmbito(Usuario $usuario, ?Sala $sala, bool $operativo = false, bool $salaBloqueadaEnOperacion = false): bool
    {
        if (!$sala) return false;

        $idPrograma = (int) ($sala->idProgramaEstudio ?? 0);
        $idDependencia = (int) ($sala->idDependencia ?? 0);
        if (($idPrograma > 0) === ($idDependencia > 0)) return false;

        if ($idPrograma > 0) {
            if ($operativo && (!$sala->st_registro || !$sala->programaEstudio?->st_registro)) return false;
            return $this->esAdministrador($usuario)
                || in_array($idPrograma, $this->idsProgramas($usuario), true);
        }

        // Los flujos con bloqueos de sala ya cargan su adscripción en el
        // mismo conjunto bloqueado. Reutilizarla evita una consulta por cada
        // bien del lote, manteniendo el mismo scope Eloquent (incluye solo
        // dependencias no eliminadas lógicamente).
        $dependencia = $salaBloqueadaEnOperacion && $sala->relationLoaded('dependencia')
            ? $sala->dependencia
            : Dependencia::query()->find($idDependencia);
        if ($operativo && (!$sala->st_registro || !$dependencia?->st_registro)) return false;
        return $dependencia !== null && ($this->esAdministrador($usuario)
            || in_array($idDependencia, $this->idsDependencias($usuario), true));
    }

    public function puede(Usuario $usuario, string $accion, ?Sala $sala = null, bool $operativo = false, bool $salaBloqueadaEnOperacion = false): bool
    {
        $rol = Permisos::normalizarRol($usuario->rol?->nombreRol);
        if ($rol === 'ADMINISTRADOR') return !$operativo || $this->estaEnAmbito($usuario, $sala, true, $salaBloqueadaEnOperacion);
        if (!$this->estaEnAmbito($usuario, $sala, $operativo, $salaBloqueadaEnOperacion)) return false;

        if ($accion === 'consultar') return in_array($rol, ['COORDINADOR', 'ASISTENTE', 'CONSULTA'], true);
        if ($rol === 'CONSULTA') return false;

        return DB::table('usuario_permisos_bienes')
            ->where('idUsuario', $usuario->idUsuario)
            ->where('accion', $accion)
            ->where('permitido', true)
            ->exists();
    }

    public function autorizar(Usuario $usuario, string $accion, ?Sala $sala = null, bool $operativo = false, bool $salaBloqueadaEnOperacion = false): void
    {
        abort_unless($this->puede($usuario, $accion, $sala, $operativo, $salaBloqueadaEnOperacion), 403, 'La operación no está autorizada para el ámbito y permiso asignados.');
    }
}
