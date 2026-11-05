<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Usuario\StoreUsuarioRequest;
use App\Http\Requests\Usuario\UpdateUsuarioRequest;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Usuario_Programaestudio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UsuarioController extends Controller
{
    public function mostrarVistaAcceso()
    {
        return view('paginas.index');
    }

    public function iniciarSesion(Request $request)
    {
        $usuarioBase = DB::table('usuarios')
            ->join('roles', 'usuarios.idRol', 'roles.idRol')
            ->join('personales', 'usuarios.idPersonal', 'personales.idPersonal')
            ->where('usuarios.nickname', $request->nickname)
            ->select('usuarios.*', 'roles.nombreRol', 'roles.st_registro as rolActivo', 'personales.nombre as nombrePersonal', 'personales.st_registro as personalActivo')
            ->first();

        if ($usuarioBase && Hash::check($request->password, $usuarioBase->password)) {
            if (!$usuarioBase->st_registro) {
                return response()->json(['success' => 'Tu usuario está desactivado. Comunícate con el administrador del sistema para solicitar su activación.']);
            }
            if (!$usuarioBase->rolActivo || !$usuarioBase->personalActivo) {
                return response()->json(['success' => 'Tu usuario, rol o personal está inactivo. Comunícate con el administrador del sistema.']);
            }

            $usuario = $usuarioBase;
            $request->session()->regenerate();
            $programasPermitidos = Usuario::idsProgramasPermitidosParaSesion((int) $usuario->idUsuario);

            session([
                'usuario' => $usuario->nombrePersonal,
                'idRol' => $usuario->idRol,
                'rol' => $usuario->nombreRol,
                'nomRol' => $usuario->nombreRol,
                'nombreRol' => $usuario->nombreRol,
                'idUsuario' => $usuario->idUsuario,
                'id_usuario' => $usuario->idUsuario,
                'idPersonal' => $usuario->idPersonal,
                'programas' => $programasPermitidos,
                'programasPermitidos' => $programasPermitidos,
            ]);

            return response()->json(['success' => 'exito']);
        }

        return response()->json(['success' => 'Usuario no Encontrado']);
    }

    public function listarUsuarios(Request $request)
    {
        $usuarios = Usuario::with(['personal', 'rol'])
            ->orderByRaw('CASE WHEN st_registro = 1 THEN 0 ELSE 1 END')
            ->orderBy('nickname')
            ->get();

        return response()->json(['listar' => $usuarios]);
    }

    public function guardarUsuario(StoreUsuarioRequest $request)
    {
        $usuario = DB::transaction(function () use ($request) {
            $usuario = Usuario::create([
                'nickname' => trim($request->nickname),
                'password' => Hash::make($request->password),
                'idPersonal' => $request->idPersonal,
                'idRol' => $request->idRol,
                'st_registro' => true,
            ]);

            $this->sincronizarProgramas($usuario, $request->input('programas', []));

            return $usuario;
        });

        return response()->json([
            'men' => 'Usuario registrado con éxito.',
            'usuario' => $usuario,
        ]);
    }

    public function obtenerUsuarioPorId(Request $request)
    {
        $usuario = Usuario::with(['usuarioProgramaEstudios.programaEstudio'])->findOrFail($request->id_usuario);

        return response()->json(['usuario' => $usuario]);
    }

    public function actualizarUsuario(UpdateUsuarioRequest $request)
    {
        DB::transaction(function () use ($request) {
            $usuario = Usuario::findOrFail($request->id);

            $data = [
                'nickname' => trim($request->nickname),
                'idPersonal' => $request->idPersonal,
                'idRol' => $request->idRol,
            ];

            if ($request->filled('password')) {
                $data['password'] = Hash::make($request->password);
            }

            $usuario->update($data);
            $this->sincronizarProgramas($usuario, $request->input('programas', []));
        });

        return response()->json(['men' => 'Usuario actualizado con éxito.']);
    }

    private function sincronizarProgramas(Usuario $usuario, array $idsProgramas): void
    {
        $idsProgramas = array_values(array_unique(array_filter(
            array_map('intval', $idsProgramas),
            fn ($id) => $id > 0
        )));

        $asignacionesExistentes = Usuario_Programaestudio::withTrashed()
            ->where('idUsuario', $usuario->idUsuario)
            ->get()
            ->keyBy('idProgramaEstudio');
        $usuarioActual = Usuario::with('rol')->find((int) session('idUsuario'));
        $esAdministrador = Permisos::normalizarRol((string) ($usuarioActual?->rol?->nombreRol ?? '')) === 'ADMINISTRADOR';
        $idsProgramasGestionables = $esAdministrador
            ? []
            : Usuario::idsProgramasPermitidosParaSesion((int) ($usuarioActual?->idUsuario ?? 0));

        foreach ($asignacionesExistentes as $idPrograma => $asignacion) {
            if (!$esAdministrador && !in_array((int) $idPrograma, $idsProgramasGestionables, true)) {
                continue;
            }

            $asignacion->acceso = in_array((int) $idPrograma, $idsProgramas, true);

            // Mantener el registro de unión y expresar la deselección con acceso = 0.
            // Si existía como borrado lógico, restaurarlo para que el estado de acceso sea explícito.
            if ($asignacion->trashed()) {
                $asignacion->restore();
            }
            $asignacion->save();
        }

        foreach ($idsProgramas as $idPrograma) {
            if ($asignacionesExistentes->has($idPrograma)) {
                continue;
            }

            Usuario_Programaestudio::create([
                'idUsuario' => $usuario->idUsuario,
                'idProgramaEstudio' => $idPrograma,
                'acceso' => true,
            ]);
        }
    }

    public function eliminarUsuario(Request $request)
    {
        $request->validate([
            'id_usuario' => ['required', 'integer', 'exists:usuarios,idUsuario'],
        ]);

        $resultado = DB::transaction(function () use ($request) {
            $idsRolesAdministrador = Rol::query()
                ->get()
                ->filter(fn ($rol) => Permisos::normalizarRol($rol->nombreRol) === 'ADMINISTRADOR')
                ->pluck('idRol')
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($idsRolesAdministrador !== []) {
                Rol::query()
                    ->whereIn('idRol', $idsRolesAdministrador)
                    ->orderBy('idRol')
                    ->lockForUpdate()
                    ->get();
            }

            $usuario = Usuario::with('rol')
                ->lockForUpdate()
                ->findOrFail((int) $request->id_usuario);
            $usuarioActual = Usuario::with('rol')->find((int) session('idUsuario'));

            if (!$usuarioActual || !$usuarioActual->st_registro || !$usuarioActual->rol || !$usuarioActual->rol->st_registro) {
                abort(403, 'La sesión no es válida.');
            }

            $rolActual = Permisos::normalizarRol($usuarioActual->rol->nombreRol);
            $rolObjetivo = Permisos::normalizarRol($usuario->rol?->nombreRol);
            $esAdministrador = $rolActual === 'ADMINISTRADOR';
            $esUsuarioPermitidoParaCoordinador = in_array($rolObjetivo, ['ASISTENTE', 'CONSULTA'], true);

            if (!$esAdministrador && ($rolActual !== 'COORDINADOR' || !$esUsuarioPermitidoParaCoordinador)) {
                abort(403, 'No tienes permisos para activar o desactivar esta cuenta.');
            }

            $nuevoEstado = !$usuario->st_registro;

            if (!$nuevoEstado && $rolObjetivo === 'ADMINISTRADOR') {
                $administradoresActivos = Usuario::query()
                    ->whereIn('idRol', $idsRolesAdministrador)
                    ->where('st_registro', true)
                    ->count();

                if ($administradoresActivos <= 1) {
                    return ['puede_cambiar' => false];
                }
            }

            $usuario->update(['st_registro' => $nuevoEstado]);

            return [
                'puede_cambiar' => true,
                'activo' => $nuevoEstado,
            ];
        });

        if (!$resultado['puede_cambiar']) {
            return response()->json([
                'message' => 'No se puede desactivar el último Administrador activo.',
            ], 422);
        }

        return response()->json([
            'men' => $resultado['activo'] ? 'Usuario activado con éxito.' : 'Usuario desactivado con éxito.',
            'activo' => $resultado['activo'],
        ]);
    }
}
