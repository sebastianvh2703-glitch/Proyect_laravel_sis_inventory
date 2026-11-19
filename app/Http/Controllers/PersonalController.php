<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Personal\StorePersonalRequest;
use App\Http\Requests\Personal\UpdatePersonalRequest;
use App\Models\Personal;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PersonalController extends Controller
{
    private function usuarioAutorizado(): Usuario
    {
        $usuario = Usuario::with('rol')->find((int) session('idUsuario'));

        if (!$usuario || !$usuario->st_registro || !$usuario->rol || !$usuario->rol->st_registro) {
            abort(403, 'La sesión no es válida.');
        }

        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        if (!in_array($rol, ['ADMINISTRADOR', 'COORDINADOR'], true)) {
            abort(403, 'No tienes permisos para gestionar personal.');
        }

        return $usuario;
    }

    /**
     * Obtiene todos los programas vinculados a cada Personal, incluyendo
     * asignaciones inactivas y referencias históricas.
     */
    private function programasVinculadosPorPersonal(): Collection
    {
        $relaciones = null;

        foreach ([
            ['programa_estudios', 'idCoordinadorArea'],
            ['programa_estudios', 'idAsistenteAreaT1'],
            ['programa_estudios', 'idAsistenteAreaT2'],
            ['inventarios', 'idCoordinadorArea'],
            ['inventarios', 'idAsistenteAreaT1'],
            ['inventarios', 'idAsistenteAreaT2'],
        ] as [$tabla, $columna]) {
            $consulta = DB::table($tabla)
                ->select("{$columna} as idPersonal", 'idProgramaEstudio')
                ->whereNotNull($columna);

            $relaciones = $relaciones ? $relaciones->unionAll($consulta) : $consulta;
        }

        $relaciones = $relaciones->unionAll(
            DB::table('usuarios')
                ->join('usuario_programaestudios', 'usuarios.idUsuario', '=', 'usuario_programaestudios.idUsuario')
                ->select('usuarios.idPersonal', 'usuario_programaestudios.idProgramaEstudio')
                ->whereNotNull('usuarios.idPersonal')
        );

        return $relaciones->get()
            ->groupBy('idPersonal')
            ->map(fn (Collection $filas) => $filas->pluck('idProgramaEstudio')->map(fn ($id) => (int) $id)->unique()->values()->all());
    }

    private function asegurarAccesoPersonal(Personal $personal, bool $editar, ?Usuario $usuario = null): void
    {
        $usuario = $usuario ?? $this->usuarioAutorizado();
        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);

        if ($rol === 'ADMINISTRADOR') {
            return;
        }

        $programasVinculados = $this->programasVinculadosPorPersonal()->get($personal->idPersonal, []);
        if ($programasVinculados === []) {
            return;
        }

        $programasAutorizados = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
        if (array_intersect($programasVinculados, $programasAutorizados) === []) {
            abort(404);
        }

        if ($editar && array_diff($programasVinculados, $programasAutorizados) !== []) {
            abort(403, 'No puedes editar personal compartido con programas que no tienes autorizados.');
        }
    }

    private function tieneCuentaPrivilegiada(Personal $personal): bool
    {
        return DB::table('usuarios')
            ->join('roles', 'usuarios.idRol', '=', 'roles.idRol')
            ->where('usuarios.idPersonal', $personal->idPersonal)
            ->get(['roles.nombreRol'])
            ->contains(fn ($fila) => in_array(
                Usuario::normalizarRol((string) $fila->nombreRol),
                ['ADMINISTRADOR', 'COORDINADOR'],
                true
            ));
    }

    public function listarPersonales(Request $request)
    {
        $usuario = $this->usuarioAutorizado();
        $rol = Permisos::normalizarRol((string) $usuario->rol->nombreRol);
        $consulta = Personal::query()
            ->orderByRaw('CASE WHEN st_registro = 1 THEN 0 ELSE 1 END')
            ->orderBy('apellido')
            ->orderBy('nombre');

        $programasPorPersonal = $this->programasVinculadosPorPersonal();
        $programasAutorizados = $rol === 'ADMINISTRADOR'
            ? []
            : Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);
        $idsVisibles = null;
        if ($rol !== 'ADMINISTRADOR') {
            $idsVisibles = $programasPorPersonal
                ->filter(fn (array $ids) => $ids === [] || array_intersect($ids, $programasAutorizados) !== [])
                ->keys()
                ->merge(Personal::query()->whereNotIn('idPersonal', $programasPorPersonal->keys())->pluck('idPersonal'))
                ->unique()
                ->values();
            $consulta->whereIn('idPersonal', $idsVisibles->isEmpty() ? [0] : $idsVisibles);
        }

        if ($request->boolean('solo_activos')) {
            $consulta->where('st_registro', true);
        }

        if ($request->filled('tipo_responsable')) {
            $rolEsperado = match ($request->input('tipo_responsable')) {
                'coordinador' => 'COORDINADOR',
                'asistente' => 'ASISTENTE',
                default => [],
            };

            $idsRoles = $rolEsperado === [] ? [] : Rol::query()
                ->where('st_registro', true)
                ->get(['idRol', 'nombreRol'])
                ->filter(fn (Rol $rol) => Usuario::normalizarRol($rol->nombreRol) === $rolEsperado)
                ->pluck('idRol');

            $consulta->where('st_registro', true)
                ->whereHas('usuario', function ($query) use ($idsRoles) {
                    $query->where('st_registro', true)
                        ->whereIn('idRol', $idsRoles);
                });
        }

        $personales = $consulta->get();
        $idsPersonalesConCuentasPrivilegiadas = DB::table('usuarios')
            ->join('roles', 'usuarios.idRol', '=', 'roles.idRol')
            ->whereIn('usuarios.idPersonal', $personales->pluck('idPersonal')->all() ?: [0])
            ->get(['usuarios.idPersonal', 'roles.nombreRol'])
            ->filter(fn ($fila) => in_array(
                Usuario::normalizarRol((string) $fila->nombreRol),
                ['ADMINISTRADOR', 'COORDINADOR'],
                true
            ))
            ->pluck('idPersonal')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        foreach ($personales as $personal) {
            $programasVinculados = $programasPorPersonal->get($personal->idPersonal, []);
            $personal->setAttribute('puede_editar', $rol === 'ADMINISTRADOR'
                || $programasVinculados === []
                || array_diff($programasVinculados, $programasAutorizados) === []);
            $personal->setAttribute('puede_desactivar', $rol === 'ADMINISTRADOR'
                || !$personal->st_registro
                || !in_array((int) $personal->idPersonal, $idsPersonalesConCuentasPrivilegiadas, true));
        }

        return response()->json(['listar' => $personales]);
    }

    public function guardarPersonal(StorePersonalRequest $request)
    {
        Personal::create([
            'apellido' => trim($request->apellido),
            'nombre' => trim($request->nombre),
            'dni' => trim($request->dni),
            'email' => ($email = trim((string) $request->email)) !== '' ? $email : null,
            'telefono' => ($telefono = trim((string) $request->telefono)) !== '' ? $telefono : null,
            'direccion' => ($direccion = trim((string) $request->direccion)) !== '' ? $direccion : null,
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Personal registrado con éxito.']);
    }

    public function obtenerPersonalPorId(Request $request)
    {
        $personal = Personal::findOrFail($request->id_personal);
        $this->asegurarAccesoPersonal($personal, false);
        return response()->json(['personal' => $personal]);
    }

    public function actualizarPersonal(UpdatePersonalRequest $request)
    {
        $personal = Personal::findOrFail($request->id);
        $this->asegurarAccesoPersonal($personal, true);
        $personal->update([
            'apellido' => trim($request->apellido),
            'nombre' => trim($request->nombre),
            'dni' => trim($request->dni),
            'email' => ($email = trim((string) $request->email)) !== '' ? $email : null,
            'telefono' => ($telefono = trim((string) $request->telefono)) !== '' ? $telefono : null,
            'direccion' => ($direccion = trim((string) $request->direccion)) !== '' ? $direccion : null,
        ]);

        return response()->json(['men' => 'Personal actualizado con éxito.']);
    }

    public function eliminarPersonal(Request $request)
    {
        $request->validate([
            'id_personal' => ['required', 'integer'],
        ]);

        $nuevoEstado = DB::transaction(function () use ($request) {
            $usuario = $this->usuarioAutorizado();
            $personal = Personal::query()->lockForUpdate()->findOrFail($request->id_personal);
            $this->asegurarAccesoPersonal($personal, true, $usuario);
            $nuevoEstado = !$personal->st_registro;

            if (!$nuevoEstado
                && Permisos::normalizarRol((string) $usuario->rol->nombreRol) === 'COORDINADOR'
                && $this->tieneCuentaPrivilegiada($personal)) {
                abort(403, 'Un Coordinador no puede desactivar personal vinculado a una cuenta de Administrador o Coordinador.');
            }

            $personal->update(['st_registro' => $nuevoEstado]);

            // Desactivar personal también bloquea su usuario vinculado.
            // Reactivar personal no reactiva automáticamente el usuario.
            if (!$nuevoEstado) {
                Usuario::where('idPersonal', $personal->idPersonal)
                    ->where('st_registro', true)
                    ->get()
                    ->each(fn (Usuario $usuario) => $usuario->update(['st_registro' => false]));
            }

            return $nuevoEstado;
        });

        return response()->json([
            'men' => $nuevoEstado ? 'Personal activado con éxito.' : 'Personal desactivado; su usuario vinculado también fue desactivado.',
            'activo' => $nuevoEstado,
        ]);
    }
}
