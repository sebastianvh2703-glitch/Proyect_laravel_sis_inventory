<?php

namespace App\Http\Controllers;

use App\Models\Bien;
use App\Models\Detalle_Inventario;
use Illuminate\Http\Request;

class Detalle_InventarioController extends Controller
{
    public function listarDetallesInventario(Request $request)
    {
        $idInventario = $request->input('id_inventario', $request->input('idInventario'));

        $detalles = Detalle_Inventario::with(['bien', 'grupo', 'tipo', 'marca', 'modelo', 'estado'])
            ->where('idInventario', $idInventario)
            ->where('st_registro', true)
            ->orderBy('idInventarioDetalle', 'desc')
            ->get();

        return response()->json(['listar' => $detalles]);
    }

    public function guardarDetalleInventario(Request $request)
    {
        $request->validate([
            'idInventario' => 'required|exists:inventarios,idInventario',
            'idBien' => 'required|exists:bienes,idBien',
        ]);

        $bien = Bien::with(['grupo', 'tipo', 'estado', 'marca', 'modelo'])
            ->where('st_registro', true)
            ->findOrFail($request->idBien);

        if ((int) $bien->idSala !== (int) $inventario->idSala) {
            return response()->json(['message' => 'El bien seleccionado no pertenece a la sala de este inventario.'], 422);
        }

        $yaExiste = Detalle_Inventario::where('idInventario', $request->idInventario)
            ->where('idBien', $request->idBien)
            ->where('st_registro', true)
            ->exists();

        if ($yaExiste) {
            return response()->json([
                'men' => 'Este bien ya fue agregado al inventario.'
            ], 422);
        }

        $detalle = Detalle_Inventario::create([
            'idInventario' => $request->idInventario,
            'idBien' => $bien->idBien,
            'idGrupo' => $bien->idGrupo,
            'nombreGrupo' => $bien->grupo?->nombre,
            'idTipo' => $bien->idTipo,
            'nombreTipo' => $bien->tipo?->nombre,
            'cbi' => $bien->cbi,
            'nroDRELM' => $request->nroDRELM ?: null,
            'descripcion' => $bien->descripcion,
            'idMarca' => $bien->idMarca,
            'nombreMarca' => $bien->marca?->nombre,
            'idModelo' => $bien->idModelo,
            'nombreModelo' => $bien->modelo?->nombre,
            'serieMedida' => $bien->serieMedida,
            'idEstado' => $bien->idEstado,
            'nombreEstado' => $bien->estado?->nombre,
            'otrasEspecificaciones' => $request->otrasEspecificaciones ?: $bien->otrasEspecificaciones,
            'st_registro' => true,
        ]);

        return response()->json([
            'men' => 'Detalle de inventario registrado con éxito.',
            'detalle' => $detalle,
        ]);
    }

    public function obtenerDetalleInventarioPorId(Request $request)
    {
        $detalle = Detalle_Inventario::with(['bien', 'grupo', 'tipo', 'marca', 'modelo', 'estado'])
            ->findOrFail($request->id_detalle_inventario);

        return response()->json(['detalle' => $detalle]);
    }

    public function actualizarDetalleInventario(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:detalle_inventarios,idInventarioDetalle',
        ]);

        $detalle = Detalle_Inventario::findOrFail($request->id);

        $detalle->update([
            'nroDRELM' => $request->nroDRELM ?: $detalle->nroDRELM,
            'otrasEspecificaciones' => $request->otrasEspecificaciones ?: $detalle->otrasEspecificaciones,
        ]);

        return response()->json(['men' => 'Detalle de inventario actualizado con éxito.']);
    }

    public function eliminarDetalleInventario(Request $request)
    {
        $detalle = Detalle_Inventario::findOrFail($request->id_detalle_inventario);
        $detalle->update(['st_registro' => false]);

        return response()->json(['men' => 'Detalle de inventario eliminado con éxito.']);
    }
}
