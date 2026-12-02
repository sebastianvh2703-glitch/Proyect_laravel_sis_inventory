<?php

namespace App\Services;

use App\Helpers\Permisos;
use App\Models\Dependencia;
use App\Models\Inventario;
use App\Models\NotificacionEvento;
use App\Models\NotificacionEntrega;
use App\Models\Programa_Estudio;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

class NotificacionService
{
    /** Persist an event and its per-user deliveries in the caller's transaction. */
    public function publicar(array $evento, array $idsDestinatarios): NotificacionEvento
    {
        return DB::transaction(function () use ($evento, $idsDestinatarios) {
            $ahora = now();
            DB::table('notificacion_eventos')->insertOrIgnore([
                'tipo' => $evento['tipo'],
                'claveUnica' => $evento['claveUnica'],
                'titulo' => $evento['titulo'],
                'descripcion' => $evento['descripcion'],
                'tipoObjetivo' => $evento['tipoObjetivo'] ?? null,
                'idObjetivo' => $evento['idObjetivo'] ?? null,
                'contexto' => isset($evento['contexto']) ? json_encode($evento['contexto'], JSON_THROW_ON_ERROR) : null,
                'fechaEvento' => $evento['fechaEvento'] ?? $ahora,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);

            $registro = NotificacionEvento::query()->where('claveUnica', $evento['claveUnica'])->firstOrFail();
            $idsSolicitados = array_values(array_unique(array_filter(array_map('intval', $idsDestinatarios), fn ($id) => $id > 0)));
            $destinatarios = Usuario::query()->with(['rol', 'personal'])
                ->whereIn('idUsuario', $idsSolicitados)
                ->get()
                ->filter(fn (Usuario $usuario) => $usuario->cuentaHabilitada())
                ->pluck('idUsuario')->map(fn ($id) => (int) $id)->all();
            foreach (array_chunk($destinatarios, 500) as $lote) {
                $filas = array_map(fn ($idUsuario) => [
                    'idNotificacionEvento' => $registro->idNotificacionEvento,
                    'idUsuario' => $idUsuario,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ], $lote);
                DB::table('notificacion_entregas')->insertOrIgnore($filas);
            }

            return $registro;
        }, 3);
    }

    /** Notify the actor and coordinators with effective access to this inventory's exact organization. */
    public function inventarioCerrado(Inventario $inventario, int $idActor): NotificacionEvento
    {
        $inventario->loadMissing(['sala.programaEstudio', 'sala.dependencia']);
        $sala = $inventario->sala;
        $ids = [];
        $actor = Usuario::with(['rol', 'personal'])->find($idActor);
        if ($actor && $actor->cuentaHabilitada()) {
            $ids[] = (int) $actor->idUsuario;
        }

        $idPrograma = (int) ($inventario->idProgramaEstudio ?: $sala?->idProgramaEstudio ?: 0);
        $idDependencia = (int) ($inventario->idDependencia ?: $sala?->idDependencia ?: 0);
        if ($idPrograma > 0 && $idDependencia === 0) {
            $programaActivo = Programa_Estudio::query()->where('st_registro', true)->whereKey($idPrograma)->exists();
            if ($programaActivo) {
                $ids = array_merge($ids, DB::table('usuarios as u')
                    ->join('personales as p', 'p.idPersonal', '=', 'u.idPersonal')
                    ->join('roles as r', 'r.idRol', '=', 'u.idRol')
                    ->join('usuario_programaestudios as up', 'up.idUsuario', '=', 'u.idUsuario')
                    ->where('up.idProgramaEstudio', $idPrograma)
                    ->where('up.acceso', true)
                    ->whereNull('up.deleted_at')
                    ->where('u.st_registro', true)->whereNull('u.deleted_at')
                    ->where('p.st_registro', true)->whereNull('p.deleted_at')
                    ->where('r.st_registro', true)->whereNull('r.deleted_at')
                    ->whereIn('r.nombreRol', ['COORDINADOR', 'Coordinador', 'COORDINADOR DE AREA', 'COORDINADOR DE ÁREA', 'Coordinador de Area', 'Coordinador de Área'])
                    ->pluck('u.idUsuario')->map(fn ($id) => (int) $id)->all());
            }
        } elseif ($idDependencia > 0) {
            $dependenciaActiva = Dependencia::query()->where('st_registro', true)->whereKey($idDependencia)->exists();
            if ($dependenciaActiva) {
                $ids = array_merge($ids, DB::table('usuarios as u')
                    ->join('personales as p', 'p.idPersonal', '=', 'u.idPersonal')
                    ->join('roles as r', 'r.idRol', '=', 'u.idRol')
                    ->join('usuario_dependencias as ud', 'ud.idUsuario', '=', 'u.idUsuario')
                    ->where('ud.idDependencia', $idDependencia)
                    ->where('ud.acceso', true)
                    ->where('u.st_registro', true)->whereNull('u.deleted_at')
                    ->where('p.st_registro', true)->whereNull('p.deleted_at')
                    ->where('r.st_registro', true)->whereNull('r.deleted_at')
                    ->whereIn('r.nombreRol', ['COORDINADOR', 'Coordinador', 'COORDINADOR DE AREA', 'COORDINADOR DE ÁREA', 'Coordinador de Area', 'Coordinador de Área'])
                    ->pluck('u.idUsuario')->map(fn ($id) => (int) $id)->all());
            }
        }

        $idDestinatarios = array_values(array_unique($ids));
        $correlativo = trim(($inventario->serie ?? '') . '-' . ($inventario->numero ?? ''), '-');
        $unidad = $inventario->nombreUnidadSnapshot ?: $sala?->dependencia?->nombre ?: $sala?->programaEstudio?->nombre;
        $cierre = $inventario->fechaCierre ?: now();

        return $this->publicar([
            'tipo' => 'inventario_cerrado',
            'claveUnica' => 'inventario.cerrado:' . $inventario->idInventario . ':' . $cierre->format('YmdHis.u'),
            'titulo' => 'Inventario cerrado',
            'descripcion' => 'Se cerró el inventario ' . ($correlativo ?: '#' . $inventario->idInventario) . ($unidad ? ' de ' . $unidad : '') . '.',
            'tipoObjetivo' => 'inventario',
            'idObjetivo' => (int) $inventario->idInventario,
            'contexto' => ['correlativo' => $correlativo, 'unidad' => $unidad],
            'fechaEvento' => $cierre,
        ], $idDestinatarios);
    }

    /** Return the IDs among the supplied inventory targets still visible to the user. */
    public function inventariosVisibles(Usuario $usuario, array $ids): array
    {
        if ($ids === []) return [];
        $alcance = app(AlcanceOrganizacional::class);
        $salas = Inventario::query()
            ->where('st_registro', true)
            ->whereIn('idInventario', $ids)
            ->with(['sala.programaEstudio', 'sala.dependencia'])
            ->get();
        $esAdmin = $alcance->esAdministrador($usuario);
        $programasPermitidos = $alcance->idsProgramas($usuario);
        $dependenciasPermitidas = $alcance->idsDependencias($usuario);

        return $salas->filter(function (Inventario $inventario) use ($esAdmin, $programasPermitidos, $dependenciasPermitidas) {
            $sala = $inventario->sala;
            if (!$sala) return false;

            $idPrograma = (int) ($sala->idProgramaEstudio ?? 0);
            $idDependencia = (int) ($sala->idDependencia ?? 0);
            if (($idPrograma > 0) === ($idDependencia > 0)) return false;
            if ($idPrograma > 0) return $esAdmin || in_array($idPrograma, $programasPermitidos, true);

            return $sala->dependencia !== null
                && ($esAdmin || in_array($idDependencia, $dependenciasPermitidas, true));
        })->pluck('idInventario')->map(fn ($id) => (int) $id)->all();
    }
}
