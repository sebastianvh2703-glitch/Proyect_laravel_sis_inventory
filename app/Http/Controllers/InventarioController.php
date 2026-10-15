<?php

namespace App\Http\Controllers;

use App\Http\Requests\Inventario\StoreInventarioRequest;
use App\Http\Requests\Inventario\UpdateInventarioRequest;
use App\Models\Detalle_Inventario;
use App\Models\Inventario;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InventarioController extends Controller
{
    public function listar_inventarios(Request $request)
    {
        $query = Inventario::with([
            'programaEstudio',
            'sala',
            'coordinadorArea',
            'asistenteAreaT1',
            'asistenteAreaT2'
        ]);

        if ($request->filled('estado') && in_array($request->estado, ['ABIERTO', 'CERRADO', 'ANULADO'], true)) {
            $query->where('st_inventario', $request->estado);
        }

        $inventarios = $query
            ->orderBy('fechaEntrega', 'desc')
            ->orderBy('idInventario', 'desc')
            ->get();

        return response()->json(['listar' => $inventarios]);
    }

    public function agregar_inventarios(StoreInventarioRequest $request)
    {
        $inventario = Inventario::create([
            'idProgramaEstudio' => $request->idProgramaEstudio,
            'idSala' => $request->idSala,
            'serie' => strtoupper(trim($request->serie)),
            'numero' => trim($request->numero),
            'inventarioDRELM' => (bool) $request->boolean('inventarioDRELM'),
            'idCoordinadorArea' => $request->idCoordinadorArea,
            'idAsistenteAreaT1' => $request->idAsistenteAreaT1,
            'idAsistenteAreaT2' => $request->idAsistenteAreaT2 ?: null,
            'fechaEntrega' => $request->fechaEntrega ?: null,
            'observacion' => trim($request->observacion ?? ''),
            'st_inventario' => $request->st_inventario ?? 'ABIERTO',
            'st_registro' => true,
        ]);

        return response()->json([
            'men' => 'Inventario registrado con éxito.',
            'inventario' => $inventario,
        ]);
    }

    public function obtener_inventario_por_id(Request $request)
    {
        $inventario = Inventario::with([
            'programaEstudio',
            'sala',
            'coordinadorArea',
            'asistenteAreaT1',
            'asistenteAreaT2'
        ])->findOrFail($request->id_inventario);

        return response()->json(['inventario' => $inventario]);
    }

    public function editar_inventarios(UpdateInventarioRequest $request)
    {
        $inventario = Inventario::findOrFail($request->id);
        $inventario->update([
            'idProgramaEstudio' => $request->idProgramaEstudio,
            'idSala' => $request->idSala,
            'serie' => strtoupper(trim($request->serie)),
            'numero' => trim($request->numero),
            'inventarioDRELM' => (bool) $request->boolean('inventarioDRELM'),
            'idCoordinadorArea' => $request->idCoordinadorArea,
            'idAsistenteAreaT1' => $request->idAsistenteAreaT1,
            'idAsistenteAreaT2' => $request->idAsistenteAreaT2 ?: null,
            'fechaEntrega' => $request->fechaEntrega ?: null,
            'observacion' => trim($request->observacion ?? ''),
            'st_inventario' => $request->st_inventario ?? 'ABIERTO',
        ]);

        return response()->json(['men' => 'Inventario actualizado con éxito.']);
    }

    public function cambiar_estado_inventario(Request $request)
    {
        $request->validate([
            'id_inventario' => ['required', 'integer', 'exists:inventarios,idInventario'],
            'st_inventario' => ['required', 'string', Rule::in(['ABIERTO', 'CERRADO', 'ANULADO'])],
        ]);

        $inventario = Inventario::findOrFail($request->id_inventario);

        if ($request->st_inventario === 'CERRADO' && Detalle_Inventario::where('idInventario', $inventario->idInventario)->count() === 0) {
            return response()->json([
                'message' => 'No se puede cerrar un inventario sin bienes registrados.',
            ], 422);
        }

        $inventario->update(['st_inventario' => $request->st_inventario]);

        $mensaje = match ($request->st_inventario) {
            'ABIERTO' => 'Inventario reabierto correctamente.',
            'CERRADO' => 'Inventario cerrado correctamente.',
            'ANULADO' => 'Inventario anulado correctamente.',
            default => 'Estado del inventario actualizado.'
        };

        return response()->json(['men' => $mensaje]);
    }

    public function eliminar_inventarios(Request $request)
    {
        $inventario = Inventario::findOrFail($request->id_inventario);
        $inventario->update(['st_registro' => false]);

        return response()->json(['men' => 'Inventario desactivado con éxito.']);
    }
}
