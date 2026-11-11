<?php

namespace App\Http\Controllers;

use App\Http\Requests\Personal\StorePersonalRequest;
use App\Http\Requests\Personal\UpdatePersonalRequest;
use App\Models\Personal;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PersonalController extends Controller
{
    public function listarPersonales(Request $request)
    {
        $consulta = Personal::query()
            ->orderByRaw('CASE WHEN st_registro = 1 THEN 0 ELSE 1 END')
            ->orderBy('apellido')
            ->orderBy('nombre');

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

        return response()->json(['listar' => $consulta->get()]);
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
        return response()->json(['personal' => $personal]);
    }

    public function actualizarPersonal(UpdatePersonalRequest $request)
    {
        $personal = Personal::findOrFail($request->id);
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
            'id_personal' => ['required', 'integer', 'exists:personales,idPersonal'],
        ]);

        $personal = Personal::findOrFail($request->id_personal);
        $nuevoEstado = !$personal->st_registro;

        DB::transaction(function () use ($personal, $nuevoEstado) {
            $personal->update(['st_registro' => $nuevoEstado]);

            // Desactivar personal también bloquea su usuario vinculado.
            // Reactivar personal no reactiva automáticamente el usuario.
            if (!$nuevoEstado) {
                Usuario::where('idPersonal', $personal->idPersonal)
                    ->where('st_registro', true)
                    ->get()
                    ->each(fn (Usuario $usuario) => $usuario->update(['st_registro' => false]));
            }
        });

        return response()->json([
            'men' => $nuevoEstado ? 'Personal activado con éxito.' : 'Personal desactivado; su usuario vinculado también fue desactivado.',
            'activo' => $nuevoEstado,
        ]);
    }
}
