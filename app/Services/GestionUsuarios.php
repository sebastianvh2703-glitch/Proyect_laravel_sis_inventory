<?php

namespace App\Services;

use App\Helpers\Permisos;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

/**
 * Única fuente de verdad sobre quién puede hacer qué con cada cuenta.
 *
 * Administrador: gestiona todas; no puede desactivarse ni cambiar su propio rol.
 * Coordinador:   gestiona solo Asistentes y Consulta de sus ámbitos. Si la cuenta
 *                además tiene ámbitos ajenos ("compartida"), solo puede darle o
 *                quitarle ámbitos propios. A sí mismo solo puede consultarse.
 * Asistente y Consulta: no gestionan cuentas.
 */
class GestionUsuarios
{
    private array $ambitos = [];

    public function rol(?Usuario $usuario): string
    {
        return Permisos::normalizarRol($usuario?->rol?->nombreRol);
    }

    public function ambito(int $idUsuario): array
    {
        return $this->ambitos[$idUsuario] ??= [
            'programas' => DB::table('usuario_programaestudios')->where('idUsuario', $idUsuario)
                ->where('acceso', true)->whereNull('deleted_at')->pluck('idProgramaEstudio')->map(fn ($id) => (int) $id)->all(),
            'dependencias' => DB::table('usuario_dependencias')->where('idUsuario', $idUsuario)
                ->where('acceso', true)->pluck('idDependencia')->map(fn ($id) => (int) $id)->all(),
        ];
    }

    public function olvidarAmbitos(): void
    {
        $this->ambitos = [];
    }

    private function esSubordinado(Usuario $destino): bool
    {
        return in_array($this->rol($destino), ['ASISTENTE', 'CONSULTA'], true);
    }

    /** El Coordinador comparte al menos un ámbito con una cuenta subordinada. */
    public function alcanza(Usuario $actor, Usuario $destino): bool
    {
        if ($this->rol($actor) === 'ADMINISTRADOR') return true;
        if ($this->rol($actor) !== 'COORDINADOR' || !$this->esSubordinado($destino)) return false;

        $mio = $this->ambito((int) $actor->idUsuario);
        $suyo = $this->ambito((int) $destino->idUsuario);

        return array_intersect($mio['programas'], $suyo['programas']) !== []
            || array_intersect($mio['dependencias'], $suyo['dependencias']) !== [];
    }

    /** La cuenta trabaja además en ámbitos que el actor no controla. */
    public function esCompartida(Usuario $actor, Usuario $destino): bool
    {
        if ($this->rol($actor) === 'ADMINISTRADOR') return false;

        $mio = $this->ambito((int) $actor->idUsuario);
        $suyo = $this->ambito((int) $destino->idUsuario);

        return array_diff($suyo['programas'], $mio['programas']) !== []
            || array_diff($suyo['dependencias'], $mio['dependencias']) !== [];
    }

    /** Datos, contraseña y rol. */
    public function puedeEditar(Usuario $actor, Usuario $destino): bool
    {
        if ($this->rol($actor) === 'ADMINISTRADOR') return true;

        return $this->alcanza($actor, $destino) && !$this->esCompartida($actor, $destino);
    }

    public function puedeCambiarEstado(Usuario $actor, Usuario $destino): bool
    {
        return (int) $actor->idUsuario !== (int) $destino->idUsuario && $this->puedeEditar($actor, $destino);
    }

    /** Qué puede hacer el actor con una fila y, si no puede, por qué. */
    public function permisosDeFila(Usuario $actor, Usuario $destino, bool $ultimoAdministrador): array
    {
        $esPropio = (int) $actor->idUsuario === (int) $destino->idUsuario;
        $esAdmin = $this->rol($actor) === 'ADMINISTRADOR';
        $compartida = !$esPropio && $this->esCompartida($actor, $destino);

        $motivoEditar = match (true) {
            !$esAdmin && $esPropio => 'Sus datos los gestiona el Administrador',
            $compartida => 'También trabaja fuera de su ámbito: lo gestiona el Administrador',
            default => '',
        };
        $motivoEstado = match (true) {
            $esPropio => 'No puede desactivar su propia cuenta',
            $compartida => $motivoEditar,
            (bool) $destino->st_registro && $ultimoAdministrador => 'Debe quedar al menos un administrador activo',
            default => '',
        };

        return ['esPropio' => $esPropio, 'motivoEditar' => $motivoEditar, 'motivoEstado' => $motivoEstado];
    }

    /** Cupo mensual de altas. null para el Administrador (sin límite). */
    public function cupo(Usuario $actor): ?array
    {
        if ($this->rol($actor) !== 'COORDINADOR') return null;

        $limite = $actor->limite_altas_mensual ?? config('inventra.limite_altas_mensual');
        // Cuentan también las desactivadas o borradas: el cupo no se recupera así.
        $usadas = Usuario::withTrashed()->where('idUsuarioCrea', $actor->idUsuario)
            ->where('fechaCrea', '>=', now()->startOfMonth())->count();

        return ['limite' => (int) $limite, 'usadas' => $usadas, 'restantes' => max(0, (int) $limite - $usadas)];
    }

    /** Operaciones sobre bienes que el actor tiene concedidas (tope de lo que puede delegar). */
    public function operaciones(int $idUsuario): array
    {
        return DB::table('usuario_permisos_bienes')->where('idUsuario', $idUsuario)
            ->where('permitido', true)->pluck('accion')->all();
    }

    /** Quiénes deben enterarse de que una cuenta pide restablecer su contraseña. */
    public function responsablesDe(Usuario $destino): array
    {
        $habilitados = Usuario::with(['rol', 'personal'])->where('idUsuario', '!=', $destino->idUsuario)
            ->where('st_registro', true)->get()->filter(fn (Usuario $u) => $u->cuentaHabilitada());

        $coordinadores = $this->esSubordinado($destino)
            ? $habilitados->filter(fn (Usuario $u) => $this->rol($u) === 'COORDINADOR' && $this->puedeEditar($u, $destino))
            : collect();

        $responsables = $coordinadores->isNotEmpty()
            ? $coordinadores
            : $habilitados->filter(fn (Usuario $u) => $this->rol($u) === 'ADMINISTRADOR');

        return $responsables->pluck('idUsuario')->map(fn ($id) => (int) $id)->values()->all();
    }
}
