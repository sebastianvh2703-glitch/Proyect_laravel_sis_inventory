<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Institucion\StoreInstitucionRequest;
use App\Http\Requests\Institucion\UpdateInstitucionRequest;
use App\Models\Institucion;
use App\Models\Usuario;
use Illuminate\Http\Request;

class InstitucionController extends Controller
{
    public function listarInstituciones(Request $request)
    {
        $instituciones = Institucion::orderBy('nombre')->get();
        return response()->json(['listar' => $instituciones]);
    }

    public function guardarInstitucion(StoreInstitucionRequest $request)
    {
        $this->asegurarAdministrador();

        Institucion::create([
            'ruc' => trim($request->ruc),
            'nombre' => trim($request->nombre),
            'fundadoEn' => $request->fundadoEn ?: null,
            'direccion' => trim($request->direccion ?? ''),
            'sitioWeb' => trim($request->sitioWeb ?? ''),
            'telefono' => trim($request->telefono ?? ''),
            'email' => trim($request->email ?? ''),
            'director' => trim($request->director ?? ''),
            'mision' => trim($request->mision ?? ''),
            'vision' => trim($request->vision ?? ''),
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Institución registrada con éxito.']);
    }

    public function obtenerInstitucionPorId(Request $request)
    {
        $institucion = Institucion::findOrFail($request->id_institucion);
        return response()->json(['institucion' => $institucion]);
    }

    public function actualizarInstitucion(UpdateInstitucionRequest $request)
    {
        $this->asegurarAdministrador();

        $institucion = Institucion::findOrFail($request->id);
        $institucion->update([
            'ruc' => trim($request->ruc),
            'nombre' => trim($request->nombre),
            'fundadoEn' => $request->fundadoEn ?: null,
            'direccion' => trim($request->direccion ?? ''),
            'sitioWeb' => trim($request->sitioWeb ?? ''),
            'telefono' => trim($request->telefono ?? ''),
            'email' => trim($request->email ?? ''),
            'director' => trim($request->director ?? ''),
            'mision' => trim($request->mision ?? ''),
            'vision' => trim($request->vision ?? ''),
        ]);

        return response()->json(['men' => 'Institución actualizada con éxito.']);
    }

    public function eliminarInstitucion(Request $request)
    {
        $this->asegurarAdministrador();

        $institucion = Institucion::findOrFail($request->id_institucion);
        $institucion->update(['st_registro' => false]);

        return response()->json(['men' => 'Institución desactivada con éxito.']);
    }

    private function asegurarAdministrador(): void
    {
        $usuario = Usuario::with(['rol', 'personal'])->find((int) session('idUsuario', 0));
        $esAdministradorHabilitado = $usuario
            && $usuario->cuentaHabilitada()
            && Permisos::normalizarRol((string) $usuario->rol->nombreRol) === 'ADMINISTRADOR';

        abort_unless($esAdministradorHabilitado, 403, 'No tienes permisos para modificar instituciones.');
    }
}
