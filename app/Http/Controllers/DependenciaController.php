<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Dependencia\StoreDependenciaRequest;
use App\Http\Requests\Dependencia\UpdateDependenciaRequest;
use App\Models\Dependencia;
use App\Models\Usuario;
use App\Services\AlcanceOrganizacional;
use Illuminate\Http\Request;

class DependenciaController extends Controller
{
    public function index(AlcanceOrganizacional $alcance)
    {
        $usuario = $alcance->usuarioActual();
        return view('paginas.Mdependencia', [
            'puedeAdministrar' => $alcance->esAdministrador($usuario),
        ]);
    }

    public function listar(Request $request, AlcanceOrganizacional $alcance)
    {
        $usuario = $alcance->usuarioActual();
        $query = Dependencia::query()
            ->withCount([
                'salas' => fn ($salas) => $salas->where('salas.st_registro', true),
                'bienes' => fn ($bienes) => $bienes->where('bienes.st_registro', true),
            ])
            ->orderByDesc('st_registro')->orderBy('nombre');
        if (!$alcance->esAdministrador($usuario)) {
            $query->whereIn('idDependencia', $alcance->idsDependencias($usuario) ?: [0]);
        }
        if (!$request->boolean('incluir_inactivos')) $query->where('st_registro', true);
        return response()->json(['listar' => $query->get()]);
    }

    public function obtener(Request $request, AlcanceOrganizacional $alcance)
    {
        $usuario = $alcance->usuarioActual();
        $dependencia = Dependencia::query()->withCount([
            'salas' => fn ($salas) => $salas->where('salas.st_registro', true),
            'bienes' => fn ($bienes) => $bienes->where('bienes.st_registro', true),
        ])->findOrFail((int) $request->input('idDependencia'));
        abort_unless($alcance->esAdministrador($usuario)
            || in_array((int) $dependencia->idDependencia, $alcance->idsDependencias($usuario), true), 404);
        return response()->json(['dependencia' => $dependencia]);
    }

    public function guardar(StoreDependenciaRequest $request, AlcanceOrganizacional $alcance)
    {
        abort_unless($alcance->esAdministrador($alcance->usuarioActual()), 403);
        Dependencia::create([
            'nombre' => trim($request->string('nombre')->toString()),
            'descripcion' => $request->filled('descripcion') ? trim($request->string('descripcion')->toString()) : null,
            'st_registro' => true,
        ]);
        return response()->json(['men' => 'Dependencia registrada.']);
    }

    public function actualizar(UpdateDependenciaRequest $request, AlcanceOrganizacional $alcance)
    {
        abort_unless($alcance->esAdministrador($alcance->usuarioActual()), 403);
        $dependencia = Dependencia::query()->findOrFail((int) $request->idDependencia);
        $dependencia->update([
            'nombre' => trim($request->string('nombre')->toString()),
            'descripcion' => $request->filled('descripcion') ? trim($request->string('descripcion')->toString()) : null,
        ]);
        return response()->json(['men' => 'Dependencia actualizada.']);
    }

    public function cambiarEstado(Request $request, AlcanceOrganizacional $alcance)
    {
        abort_unless($alcance->esAdministrador($alcance->usuarioActual()), 403);
        $datos = $request->validate(['idDependencia' => ['required', 'integer', 'exists:dependencias,idDependencia']]);
        $dependencia = Dependencia::query()->findOrFail($datos['idDependencia']);
        if ($dependencia->st_registro) {
            $salaIds = $dependencia->salas()->pluck('idSala');
            $inventarioAbierto = \App\Models\Inventario::query()->whereIn('idSala', $salaIds)
                ->where('st_registro', true)->where('st_inventario', 'ABIERTO')->exists();
            abort_if($inventarioAbierto, 409, 'No se puede desactivar la dependencia mientras tenga inventarios abiertos.');
        }
        $dependencia->update(['st_registro' => !$dependencia->st_registro]);
        return response()->json(['men' => $dependencia->st_registro ? 'Dependencia reactivada.' : 'Dependencia desactivada.']);
    }
}
