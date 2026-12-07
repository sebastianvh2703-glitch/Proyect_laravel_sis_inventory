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
        $predeterminada = Institucion::predeterminadaDelUsuario((int) session('idUsuario', 0))?->idInstitucion;
        $instituciones = Institucion::withCount('programaEstudios')->orderBy('nombre')->get()
            ->each(fn (Institucion $institucion) => $institucion->setAttribute(
                'esPredeterminada',
                $predeterminada !== null && (int) $institucion->idInstitucion === (int) $predeterminada,
            ));

        return response()->json(['listar' => $instituciones, 'idPredeterminada' => $predeterminada]);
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
        ]);

        return response()->json(['men' => 'Institución actualizada con éxito.']);
    }

    /** Cada usuario elige su propia institución predeterminada (null la quita). */
    public function predeterminarInstitucion(Request $request)
    {
        $idInstitucion = $request->input('id_institucion');
        $usuario = Usuario::findOrFail((int) session('idUsuario', 0));

        if ($idInstitucion === null || $idInstitucion === '') {
            $usuario->update(['idInstitucionPredeterminada' => null]);

            return response()->json(['men' => 'Se quitó la institución predeterminada.', 'idPredeterminada' => null]);
        }

        $institucion = Institucion::where('st_registro', true)->find((int) $idInstitucion);
        abort_unless($institucion, 422, 'Solo se puede predeterminar una institución activa.');

        $usuario->update(['idInstitucionPredeterminada' => $institucion->idInstitucion]);

        return response()->json([
            'men' => "«{$institucion->nombre}» es ahora su institución predeterminada.",
            'idPredeterminada' => $institucion->idInstitucion,
        ]);
    }

    /** Desactiva (o reactiva con activar=1) una institución; al desactivar deja de ser predeterminada de todos. */
    public function eliminarInstitucion(Request $request)
    {
        $this->asegurarAdministrador();

        $institucion = Institucion::findOrFail($request->id_institucion);

        if ($request->boolean('activar')) {
            $institucion->update(['st_registro' => true]);

            return response()->json(['men' => 'Institución reactivada con éxito.']);
        }

        $institucion->update(['st_registro' => false]);
        Usuario::where('idInstitucionPredeterminada', $institucion->idInstitucion)
            ->update(['idInstitucionPredeterminada' => null]);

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
