<?php

namespace App\Services;

use App\Helpers\Permisos;
use App\Models\Dependencia;
use App\Models\Personal;
use App\Models\Sala;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Restricts Personal to records with a resolvable organizational link in
     * one of the user's authorized program or dependency scopes. Links can be
     * established by program responsibility, an inventory responsibility tied
     * to that inventory's actual room, or the person's own active scope grants.
     */
    public function aplicarAmbitoPersonal(Builder $query, Usuario $usuario): Builder
    {
        if ($this->esAdministrador($usuario)) {
            return $query;
        }

        $programas = $this->idsProgramas($usuario);
        $dependencias = $this->idsDependencias($usuario);

        return $query->where(function (Builder $ambitos) use ($usuario, $programas, $dependencias): void {
            $agregar = false;
            $agregarRelacion = function (string $relacion, callable $filtro) use ($ambitos, &$agregar): void {
                $metodo = $agregar ? 'orWhereHas' : 'whereHas';
                $ambitos->{$metodo}($relacion, $filtro);
                $agregar = true;
            };

            if ($programas !== []) {
                foreach ([
                    'programasComoCoordinador',
                    'programasComoAsistenteT1',
                    'programasComoAsistenteT2',
                ] as $relacion) {
                    $agregarRelacion($relacion, fn (Builder $programa) => $programa->whereIn('idProgramaEstudio', $programas));
                }
            }

            $filtrarInventarios = function (Builder $inventarios) use ($usuario, $programas, $dependencias): void {
                $inventarios->withTrashed()->whereHas('sala', function (Builder $salas) use ($usuario, $programas, $dependencias): void {
                    $this->aplicarAmbitoSalas($salas, $usuario, false, $programas, $dependencias)
                        ->whereColumn('inventarios.idProgramaEstudio', 'salas.idProgramaEstudio')
                        ->whereColumn('inventarios.idDependencia', 'salas.idDependencia');
                });
            };

            foreach ([
                'inventariosComoCoordinador',
                'inventariosComoAsistenteT1',
                'inventariosComoAsistenteT2',
            ] as $relacion) {
                $agregarRelacion($relacion, $filtrarInventarios);
            }

            if ($programas !== [] || $dependencias !== []) {
                $agregarRelacion('usuario', function (Builder $usuarios) use ($programas, $dependencias): void {
                    $usuarios->where(function (Builder $asignaciones) use ($programas, $dependencias): void {
                        $hayPrograma = $programas !== [];
                        if ($hayPrograma) {
                            $asignaciones->whereHas('usuarioProgramaEstudios', function (Builder $programasUsuario) use ($programas): void {
                                $programasUsuario->where('acceso', true)
                                    ->whereIn('idProgramaEstudio', $programas)
                                    ->whereHas('programaEstudio', fn (Builder $programa) => $programa->where('st_registro', true));
                            });
                        }

                        if ($dependencias !== []) {
                            $existeDependencia = function ($consulta) use ($dependencias): void {
                                $consulta->selectRaw('1')
                                    ->from('usuario_dependencias as ud')
                                    ->join('dependencias as d', 'd.idDependencia', '=', 'ud.idDependencia')
                                    ->whereColumn('ud.idUsuario', 'usuarios.idUsuario')
                                    ->where('ud.acceso', true)
                                    ->whereNull('d.deleted_at')
                                    ->whereIn('ud.idDependencia', $dependencias);
                            };

                            if ($hayPrograma) {
                                $asignaciones->orWhereExists($existeDependencia);
                            } else {
                                $asignaciones->whereExists($existeDependencia);
                            }
                        }
                    });
                });
            }

            if (!$agregar) {
                $ambitos->whereRaw('1 = 0');
            }
        });
    }

    /** @return array<int> IDs whose Personal record has a verifiable link to the user's scope. */
    public function idsPersonalesEnAmbito(Usuario $usuario, array $idsPersonales): array
    {
        $ids = collect($idsPersonales)
            ->filter(fn ($id) => is_scalar($id) && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $query = Personal::query()->whereIn('idPersonal', $ids);
        $this->aplicarAmbitoPersonal($query, $usuario);

        return $query->pluck('idPersonal')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Restricts a Sala query to the user's authorized organizational scopes.
     * The exclusive program/dependency relationship mirrors estaEnAmbito().
     */
    public function aplicarAmbitoSalas(
        Builder $query,
        Usuario $usuario,
        bool $operativo = false,
        ?array $idsProgramasAutorizados = null,
        ?array $idsDependenciasAutorizadas = null
    ): Builder
    {
        $esAdministrador = $this->esAdministrador($usuario);
        $idsProgramas = $esAdministrador ? [] : ($idsProgramasAutorizados ?? $this->idsProgramas($usuario));
        $idsDependencias = $esAdministrador ? [] : ($idsDependenciasAutorizadas ?? $this->idsDependencias($usuario));

        $programa = function (Builder $programas) use ($idsProgramas, $esAdministrador, $operativo): void {
            $programas->whereNotNull('salas.idProgramaEstudio')
                ->whereNull('salas.idDependencia')
                ->whereHas('programaEstudio');
            if (!$esAdministrador) {
                $programas->whereIn('salas.idProgramaEstudio', $idsProgramas ?: [0]);
            }
            if ($operativo) {
                $programas->whereHas('programaEstudio', fn (Builder $relacion) => $relacion->where('st_registro', true));
            }
        };

        $dependencia = function (Builder $dependencias) use ($idsDependencias, $esAdministrador, $operativo): void {
            $dependencias->whereNull('salas.idProgramaEstudio')
                ->whereNotNull('salas.idDependencia')
                ->whereHas('dependencia');
            if (!$esAdministrador) {
                $dependencias->whereIn('salas.idDependencia', $idsDependencias ?: [0]);
            }
            if ($operativo) {
                $dependencias->whereHas('dependencia', fn (Builder $relacion) => $relacion->where('st_registro', true));
            }
        };

        if ($operativo) {
            $query->where('salas.st_registro', true);
        }
        if ($esAdministrador && !$operativo) {
            return $query;
        }

        return $query->where(function (Builder $ambitos) use ($programa, $dependencia): void {
            $ambitos->where($programa)->orWhere($dependencia);
        });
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
        if (!$usuario->cuentaHabilitada()) return false;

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
