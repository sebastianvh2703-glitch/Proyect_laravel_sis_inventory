<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Bien\StoreBienRequest;
use App\Http\Requests\Bien\UpdateBienRequest;
use App\Models\Bien;
use App\Models\Grupo;
use App\Models\Modelo;
use App\Models\Sala;
use App\Models\Usuario;
use App\Models\EstadoOperativoBien;
use App\Services\AlcanceOrganizacional;
use App\Services\BloqueoIntegridadBienes;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class BienController extends Controller
{
    private function protegerCustodiaPersonal(Collection $bienes, Usuario $usuario, AlcanceOrganizacional $alcance): void
    {
        if ($alcance->esAdministrador($usuario) || $bienes->isEmpty()) {
            return;
        }

        $ids = $bienes->map(fn (Bien $bien) => $bien->custodiaVigente?->idPersonal)
            ->filter()->unique()->values()->all();
        $autorizados = array_flip($alcance->idsPersonalesEnAmbito($usuario, $ids));

        foreach ($bienes as $bien) {
            $custodia = $bien->custodiaVigente;
            $idPersonal = (int) ($custodia?->idPersonal ?? 0);
            if ($custodia && ($idPersonal <= 0 || !isset($autorizados[$idPersonal]))) {
                $bien->setRelation('custodiaVigente', null);
            }
        }
    }

    private function usuarioAutorizado(): ?Usuario
    {
        $idUsuario = (int) session('idUsuario', 0);
        $usuario = $idUsuario > 0 ? Usuario::with('rol')->find($idUsuario) : null;

        if (!$usuario || !$usuario->st_registro || !$usuario->rol || !$usuario->rol->st_registro) {
            abort(403, 'La sesión no es válida.');
        }

        return $usuario;
    }

    private function esAdministradorOCoordinador(Usuario $usuario): bool
    {
        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);

        return $rol === 'ADMINISTRADOR';
    }

    private function asegurarAccesoSala(?int $idSala, bool $operacion = false, bool $incluirEliminada = false): void
    {
        $usuario = $this->usuarioAutorizado();

        // Los bienes sin sala solo pueden administrarlos los administradores.
        if (!$idSala) {
            if (!$this->esAdministradorOCoordinador($usuario)) {
                abort(403, 'Debes tener permisos de administrador para gestionar bienes sin sala.');
            }

            return;
        }

        $consultaSala = $incluirEliminada ? Sala::withTrashed() : Sala::query();
        $sala = $consultaSala->with(['programaEstudio', 'dependencia'])->findOrFail($idSala);
        abort_unless($this->esAdministradorOCoordinador($usuario)
            || app(AlcanceOrganizacional::class)->estaEnAmbito($usuario, $sala, $operacion), 403,
            'No tienes permisos para acceder a los bienes de esta sala.');
    }

    private function obtenerBienAutorizado(int $idBien): Bien
    {
        $bien = Bien::query()->findOrFail($idBien);
        $this->asegurarAccesoSala($bien->idSala ? (int) $bien->idSala : null, false, true);

        return $bien;
    }

    private function asegurarGrupoDeSala(?int $idGrupo, ?int $idSala, ?int $idGrupoHistorico = null): void
    {
        if (!$idGrupo) {
            return;
        }

        $consultaGrupo = $idGrupoHistorico === $idGrupo ? Grupo::withTrashed() : Grupo::query()->where('st_registro', true);
        $grupo = $consultaGrupo->findOrFail($idGrupo);

        if ((int) ($grupo->idSala ?? 0) !== (int) ($idSala ?? 0)) {
            abort(422, 'El grupo seleccionado no pertenece a la sala indicada.');
        }
    }

    private function idsGruposSolicitados(Request $request): array
    {
        if ($request->exists('idGrupos')) {
            return array_values(array_unique(array_map('intval', $request->input('idGrupos', []))));
        }

        $idGrupo = $request->filled('idGrupo') ? (int) $request->input('idGrupo') : null;

        return $idGrupo ? [$idGrupo] : [];
    }

    private function validarGruposDeSala(array $idsGrupos, ?int $idSala, array $idsActuales = [], ?\Illuminate\Support\Collection $gruposBloqueados = null): void
    {
        foreach ($idsGrupos as $idGrupo) {
            $grupo = $gruposBloqueados
                ? $gruposBloqueados->get((int) $idGrupo)
                : Grupo::withTrashed()->findOrFail($idGrupo);
            if (!$grupo) abort(422, 'Uno o más grupos seleccionados ya no existen.');
            $esActual = in_array((int) $idGrupo, $idsActuales, true);

            if (!$esActual && (!$grupo->st_registro || $grupo->trashed())) {
                abort(422, 'Solo se pueden agregar grupos activos y no eliminados.');
            }
            if ((int) ($grupo->idSala ?? 0) !== (int) ($idSala ?? 0)) {
                abort(422, 'Todos los grupos seleccionados deben pertenecer a la sala indicada.');
            }
        }
    }

    private function asegurarModeloDeMarca(?int $idModelo, ?int $idMarca, ?int $idModeloHistorico = null): void
    {
        if (!$idModelo) {
            return;
        }

        $modelo = $idModeloHistorico === $idModelo
            ? Modelo::withTrashed()->findOrFail($idModelo)
            : Modelo::query()->where('st_registro', true)->findOrFail($idModelo);

        if (!$idMarca || (int) $modelo->idMarca !== $idMarca) {
            abort(422, 'El modelo seleccionado no pertenece a la marca indicada.');
        }
    }

    public function listarBienes(Request $request)
    {
        $filtros = $request->validate([
            'idSala' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:salas,idSala'],
            'idGrupo' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:grupos,idGrupo'],
            'idTipo' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:tipos,idTipo'],
            'idEstado' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:estados,idEstado'],
            'idMarca' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:marcas,idMarca'],
            'idModelo' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:modelos,idModelo'],
            'idEstadoOperativo' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:estados_operativos_bien,idEstadoOperativo'],
            'idProgramaEstudio' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:programa_estudios,idProgramaEstudio'],
        ]);
        $usuario = $this->usuarioAutorizado();
        $alcance = app(AlcanceOrganizacional::class);
        $query = Bien::with([
            'sala' => fn ($relacion) => $relacion->withTrashed(),
            'sala.programaEstudio',
            'sala.dependencia',
            'estadoOperativo',
            'custodiaVigente.personal:idPersonal,nombre,apellido',
            'grupos' => fn ($relacion) => $relacion->withTrashed(),
            'grupo' => fn ($relacion) => $relacion->withTrashed(),
            'tipo' => fn ($relacion) => $relacion->withTrashed(),
            'estado' => fn ($relacion) => $relacion->withTrashed(),
            'marca' => fn ($relacion) => $relacion->withTrashed(),
            'modelo' => fn ($relacion) => $relacion->withTrashed(),
        ]);

        if (!$alcance->esAdministrador($usuario)) {
            $query->whereHas('sala', function ($salaQuery) use ($alcance, $usuario) {
                $salaQuery->withTrashed();
                $alcance->aplicarAmbitoSalas($salaQuery, $usuario);
            });
        }

        if (!empty($filtros['idProgramaEstudio'])) {
            $idPrograma = (int) $filtros['idProgramaEstudio'];
            if (!$this->esAdministradorOCoordinador($usuario)) {
                abort_unless(in_array($idPrograma, Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario), true), 404);
            }

            $salasDelPrograma = Sala::withTrashed()
                ->select('salas.idSala')
                ->where('salas.idProgramaEstudio', $idPrograma);
            $query->whereIn('bienes.idSala', $salasDelPrograma);
        }

        if (!empty($filtros['idSala'])) {
            $idSala = (int) $filtros['idSala'];
            $this->asegurarAccesoSala($idSala, false, true);
            $query->where('bienes.idSala', $idSala);
        }
        if (!empty($filtros['idGrupo'])) {
            $idGrupo = (int) $filtros['idGrupo'];
            $grupo = Grupo::withTrashed()->findOrFail($idGrupo);
            $this->asegurarAccesoSala($grupo->idSala ? (int) $grupo->idSala : null, false, true);
            $query->where(function ($bienes) use ($idGrupo): void {
                $bienes->where('bienes.idGrupo', $idGrupo)
                    ->orWhereHas('grupos', fn ($grupos) => $grupos->withTrashed()->where('grupos.idGrupo', $idGrupo));
            });
        }
        foreach (['idTipo' => 'idTipo', 'idEstado' => 'idEstado', 'idMarca' => 'idMarca', 'idModelo' => 'idModelo'] as $parametro => $columna) {
            if (!empty($filtros[$parametro])) {
                $query->where('bienes.' . $columna, (int) $filtros[$parametro]);
            }
        }
        if (!empty($filtros['idEstadoOperativo'])) {
            $query->where('idEstadoOperativo', (int) $filtros['idEstadoOperativo']);
        }

        $bienes = $query->orderByRaw('CASE WHEN bienes.st_registro = 1 THEN 0 ELSE 1 END')
            ->orderBy('descripcion')
            ->get();
        $this->protegerCustodiaPersonal($bienes, $usuario, $alcance);

        return response()->json(['listar' => $bienes]);
    }

    public function guardarBien(StoreBienRequest $request)
    {
        $idSala = $request->filled('idSala') ? (int) $request->idSala : null;
        $idsGrupos = $this->idsGruposSolicitados($request);

        $idMarca = $request->filled('idMarca') ? (int) $request->idMarca : null;
        $idModelo = $request->filled('idModelo') ? (int) $request->idModelo : null;

        $this->asegurarAccesoSala($idSala, true);
        $this->validarGruposDeSala($idsGrupos, $idSala);
        $this->asegurarModeloDeMarca($idModelo, $idMarca);

        DB::transaction(function () use ($idsGrupos, $idSala, $idMarca, $idModelo, $request): void {
            $bien = Bien::create([
            'idSala' => $idSala,
            'idGrupo' => count($idsGrupos) === 1 ? $idsGrupos[0] : null,
            'idTipo' => $request->idTipo,
            'idEstado' => $request->idEstado,
            'idMarca' => $idMarca,
            'idModelo' => $idModelo,
            'cbi' => $request->cbi ?: null,
            'codigoPatrimonial' => $request->input('codigoPatrimonial'),
            'descripcion' => trim($request->descripcion),
            'serieMedida' => $request->serieMedida ?: null,
            'color' => $request->input('color'),
            'otrasEspecificaciones' => $request->otrasEspecificaciones ?: null,
            'st_registro' => true,
            ]);
            $bien->grupos()->sync($idsGrupos);
        });

        return response()->json(['men' => 'Bien registrado con éxito.']);
    }

    public function obtenerBienPorId(Request $request)
    {
        $bien = $this->obtenerBienAutorizado((int) $request->id_bien);
        $bien->load([
            'sala' => fn ($relacion) => $relacion->withTrashed(),
            'sala.dependencia',
            'estadoOperativo',
            'custodiaVigente.personal:idPersonal,nombre,apellido',
            'grupos' => fn ($relacion) => $relacion->withTrashed(),
            'grupo' => fn ($relacion) => $relacion->withTrashed(),
            'tipo' => fn ($relacion) => $relacion->withTrashed(),
            'estado' => fn ($relacion) => $relacion->withTrashed(),
            'marca' => fn ($relacion) => $relacion->withTrashed(),
            'modelo' => fn ($relacion) => $relacion->withTrashed(),
            'referenciasHistoricas' => fn ($relacion) => $relacion->orderBy('anioReferencia')->orderBy('idReferenciaHistoricaBien'),
        ]);
        $alcance = app(AlcanceOrganizacional::class);
        $this->protegerCustodiaPersonal(collect([$bien]), $this->usuarioAutorizado(), $alcance);

        return response()->json(['bien' => $bien]);
    }

    public function guardarReferenciaHistorica(Request $request)
    {
        $datos = $request->validate([
            'idBien' => ['required', 'integer'],
            'anioReferencia' => ['required', 'integer', 'min:1', 'max:65535'],
            'valorOriginal' => ['required', 'string', 'max:255'],
            'hojaOrigen' => ['nullable', 'string', 'max:100'],
            'filaOrigen' => ['nullable', 'integer', 'min:1', 'max:4294967295'],
        ]);

        $bien = $this->obtenerBienAutorizado((int) $datos['idBien']);
        $usuario = $this->usuarioAutorizado();

        if (!$this->esAdministradorOCoordinador($usuario) && $bien->idSala !== null) {
            $sala = Sala::withTrashed()->findOrFail((int) $bien->idSala);
            if (!in_array((int) $sala->idProgramaEstudio, Usuario::idsProgramasOperativosParaSesion((int) $usuario->idUsuario), true)) {
                abort(422, 'No se permiten operaciones sobre bienes de un programa inactivo.');
            }
        }

        $referencia = $bien->referenciasHistoricas()->create([
            'anioReferencia' => $datos['anioReferencia'],
            'valorOriginal' => $datos['valorOriginal'],
            'hojaOrigen' => $datos['hojaOrigen'] ?? null,
            'filaOrigen' => $datos['filaOrigen'] ?? null,
        ]);

        return response()->json([
            'men' => 'Referencia histórica registrada con éxito.',
            'referencia' => $referencia,
        ]);
    }

    public function actualizarBien(UpdateBienRequest $request, BloqueoIntegridadBienes $bloqueos)
    {
        $idBien = (int) $request->id;
        $bienPreliminar = Bien::query()->findOrFail($idBien);
        $idSalaPreliminar = $bienPreliminar->idSala === null ? null : (int) $bienPreliminar->idSala;
        $idSala = $request->filled('idSala') ? (int) $request->idSala : null;
        $idsGrupos = $this->idsGruposSolicitados($request);
        $datosEnviados = $request->all();
        DB::transaction(function () use ($idBien, $idSalaPreliminar, $idSala, $idsGrupos, $datosEnviados, $request, $bloqueos): void {
            // Mismo orden que los traslados: sala -> bien -> grupos -> pivot.
            $bloqueos->bloquearSalas($idSalaPreliminar === null ? [] : [$idSalaPreliminar]);
            $bien = $bloqueos->bloquearBienes([$idBien], false)->get($idBien);
            if (!$bien) {
                abort(404);
            }
            $usuario = $this->usuarioAutorizado();
            $this->asegurarAccesoSala($bien->idSala === null ? null : (int) $bien->idSala, false, true);
            if (($bien->idSala === null ? null : (int) $bien->idSala) !== $idSalaPreliminar || $idSala !== $idSalaPreliminar) {
                abort(409, 'La sala de un bien no se cambia al editar. Si el bien se movió, recargue el registro; para cambiarlo de sala use Trasladar en Movimientos.');
            }

            $idSalaActual = $bien->idSala === null ? null : (int) $bien->idSala;
            $idsGruposAntes = $bloqueos->idsGruposPorBien([$idBien]);
            $idsGruposActuales = $idsGruposAntes[$idBien] ?? [];
            $idsGruposParaBloquear = array_merge($idsGruposActuales, $idsGrupos);
            $gruposBloqueados = $bloqueos->bloquearGrupos($idsGruposParaBloquear);
            $bloqueos->bloquearAsociaciones([$idBien]);
            if (($bloqueos->idsGruposPorBien([$idBien])[$idBien] ?? []) !== $idsGruposActuales) {
                abort(409, 'Las asociaciones de grupo cambiaron durante la edición. Recargue el registro antes de guardar.');
            }

            $idMarca = array_key_exists('idMarca', $datosEnviados)
                ? ($request->filled('idMarca') ? (int) $request->idMarca : null)
                : ($bien->idMarca !== null ? (int) $bien->idMarca : null);
            $idModelo = array_key_exists('idModelo', $datosEnviados)
                ? ($request->filled('idModelo') ? (int) $request->idModelo : null)
                : ($bien->idModelo !== null ? (int) $bien->idModelo : null);

            if (!$this->esAdministradorOCoordinador($usuario) && $idSalaActual !== null) {
                $salaActual = Sala::withTrashed()->findOrFail($idSalaActual);
                if (!in_array((int) $salaActual->idProgramaEstudio, Usuario::idsProgramasOperativosParaSesion((int) $usuario->idUsuario), true)) {
                    abort(422, 'No se permiten operaciones sobre bienes de un programa inactivo.');
                }
            }

            $idsGruposComparar = $idsGrupos;
            sort($idsGruposActuales, SORT_NUMERIC);
            sort($idsGruposComparar, SORT_NUMERIC);
            $gruposSinCambios = $idsGruposComparar === $idsGruposActuales;
            if ($gruposSinCambios) {
                $this->asegurarAccesoSala($idSalaActual, false, true);
            } else {
                $this->asegurarAccesoSala($idSalaActual, true, false);
                $this->asegurarAccesoSala($idSala, true);
            }

            $this->validarGruposDeSala($idsGrupos, $idSala, $idsGruposActuales, $gruposBloqueados);
            $this->asegurarModeloDeMarca($idModelo, $idMarca, $bien->idModelo !== null ? (int) $bien->idModelo : null);

            $bien->update([
            'idSala' => $idSala,
            // Compatibilidad temporal: solo representa la asociación cuando hay exactamente un grupo.
            'idGrupo' => count($idsGrupos) === 1 ? $idsGrupos[0] : null,
            'idTipo' => $request->idTipo,
            'idEstado' => $request->idEstado,
            'idMarca' => $idMarca,
            'idModelo' => $idModelo,
            'cbi' => $request->cbi ?: null,
            'codigoPatrimonial' => $request->input('codigoPatrimonial', $bien->codigoPatrimonial),
            'descripcion' => trim($request->descripcion),
            'serieMedida' => $request->serieMedida ?: null,
            'color' => $request->input('color', $bien->color),
            'otrasEspecificaciones' => $request->otrasEspecificaciones ?: null,
            ]);
            $bien->grupos()->sync($idsGrupos);
        });

        return response()->json(['men' => 'Bien actualizado con éxito.']);
    }

    /**
     * Alterna activo/inactivo. Desactivar es dar de baja: exige motivo, queda fecha y trámite
     * pendiente, y se rechaza si el bien está comprometido (préstamo, investigación, inventario abierto).
     */
    public function eliminarBien(Request $request)
    {
        $bien = $this->obtenerBienAutorizado((int) $request->id_bien);
        $this->asegurarAccesoSala($bien->idSala ? (int) $bien->idSala : null, true);

        if (!$bien->st_registro) {
            return $this->reactivarBaja($bien);
        }

        $datos = $request->validate([
            'motivoBaja' => ['required', 'string', 'in:' . implode(',', array_keys(Bien::MOTIVOS_BAJA))],
            'detalleBaja' => ['nullable', 'string', 'max:250', 'required_if:motivoBaja,OTRO'],
        ], [
            'motivoBaja.required' => 'Indique el motivo de la baja.',
            'motivoBaja.in' => 'El motivo de baja no es válido.',
            'detalleBaja.required_if' => 'Describa el motivo cuando elige «Otro motivo».',
        ]);

        DB::transaction(function () use ($bien, $datos) {
            $bien = Bien::query()->lockForUpdate()->findOrFail($bien->idBien);
            abort_if(DB::table('prestamos_bien_vigentes')->where('idBien', $bien->idBien)->exists(), 409, 'No se puede dar de baja un bien con préstamo vigente. Registre primero su devolución.');
            abort_if(\App\Models\IncidenciaBien::query()->where('idBien', $bien->idBien)->where('estado', 'INVESTIGACION')->exists(), 409, 'No se puede dar de baja un bien en investigación. Resuelva primero la incidencia.');
            abort_if($bien->idSala && \App\Models\Inventario::query()->where('idSala', $bien->idSala)->where('st_registro', true)->where('st_inventario', 'ABIERTO')->exists(), 409, 'La sala tiene un inventario abierto. Ciérrelo antes de dar de baja el bien.');
            $bien->custodias()->where('vigente', true)->update(['vigente' => null, 'fechaFin' => now(), 'idUsuarioFin' => (int) session('idUsuario', 0) ?: null]);
            $bien->update([
                'st_registro' => false,
                'fechaBaja' => now(),
                'motivoBaja' => $datos['motivoBaja'],
                'detalleBaja' => trim((string) ($datos['detalleBaja'] ?? '')) ?: null,
                'tramiteBaja' => 'PENDIENTE',
                'oficioBaja' => null,
                'fechaEnvioBaja' => null,
            ]);
        });

        return response()->json(['men' => 'Bien dado de baja con éxito.', 'activo' => false]);
    }

    private function reactivarBaja(Bien $bien)
    {
        abort_if($bien->tramiteBaja === 'ENVIADO', 409, 'Esta baja ya fue enviada a la DRELM' . ($bien->oficioBaja ? ' (oficio ' . $bien->oficioBaja . ')' : '') . ' y no puede revertirse desde aquí.');
        $bien->update([
            'st_registro' => true, 'fechaBaja' => null, 'motivoBaja' => null, 'detalleBaja' => null,
            'tramiteBaja' => null, 'oficioBaja' => null, 'fechaEnvioBaja' => null,
        ]);

        return response()->json(['men' => 'Bien activado con éxito.', 'activo' => true]);
    }
}
