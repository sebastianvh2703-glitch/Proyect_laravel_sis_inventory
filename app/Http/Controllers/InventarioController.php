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
    public function listarInventarios(Request $request)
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

    public function guardarInventario(StoreInventarioRequest $request)
    {
        try {
            $inventario = Inventario::create([
                'idProgramaEstudio' => $request->idProgramaEstudio,
                'idSala' => $request->idSala,
                'serie' => strtoupper(trim($request->serie)),
                'numero' => trim($request->numero),
                'inventarioDRELM' => (bool) $request->boolean('inventarioDRELM'),
                'idCoordinadorArea' => $request->idCoordinadorArea,
                'idAsistenteAreaT1' => $request->idAsistenteAreaT1,
                'idAsistenteAreaT2' => $request->idAsistenteAreaT2 ?: null,
                'fechaEntrega' => $request->fechaEntrega ?: now()->toDateString(),
                'observacion' => trim($request->observacion ?? ''),
                'st_inventario' => $request->st_inventario ?? 'ABIERTO',
                'st_registro' => true,
            ]);

            return response()->json([
                'men' => 'Inventario registrado con éxito.',
                'inventario' => $inventario,
            ]);
        } catch (\Throwable $e) {
            $mensaje = 'No se pudo guardar el inventario.';
            $texto = $e->getMessage();

            if (str_contains(strtolower($texto), 'data too long') || str_contains(strtolower($texto), 'serie')) {
                $mensaje = 'La serie del inventario es inválida. Debe tener el formato YYYY-I o YYYY-II.';
            } elseif (str_contains(strtolower($texto), 'duplicate') || str_contains(strtolower($texto), 'unique')) {
                $mensaje = 'Ya existe este correlativo para el programa y la sala seleccionados.';
            }

            return response()->json([
                'message' => $mensaje,
                'error' => $texto,
            ], 422);
        }
    }

    public function obtenerInventarioPorId(Request $request)
    {
        $id = $request->input('idInventario', $request->input('id_inventario', $request->input('id')));
        $inventario = Inventario::with([
            'programaEstudio',
            'sala',
            'coordinadorArea',
            'asistenteAreaT1',
            'asistenteAreaT2'
        ])->findOrFail($id);

        return response()->json(['inventario' => $inventario]);
    }

    public function actualizarInventario(UpdateInventarioRequest $request)
    {
        $id = $request->input('idInventario', $request->input('id_inventario', $request->input('id')));
        $inventario = Inventario::findOrFail($id);
        $inventario->update([
            'idProgramaEstudio' => $request->idProgramaEstudio,
            'idSala' => $request->idSala,
            'serie' => strtoupper(trim($request->serie)),
            'numero' => trim($request->numero),
            'inventarioDRELM' => (bool) $request->boolean('inventarioDRELM'),
            'idCoordinadorArea' => $request->idCoordinadorArea,
            'idAsistenteAreaT1' => $request->idAsistenteAreaT1,
            'idAsistenteAreaT2' => $request->idAsistenteAreaT2 ?: null,
            'fechaEntrega' => $request->fechaEntrega ?: ($inventario->fechaEntrega ?: now()->toDateString()),
            'observacion' => trim($request->observacion ?? ''),
            'st_inventario' => $request->st_inventario ?? 'ABIERTO',
        ]);

        return response()->json(['men' => 'Inventario actualizado con éxito.']);
    }

    public function correlativoInventario(Request $request)
    {
        $request->validate([
            'idProgramaEstudio' => ['required', 'integer', 'exists:programa_estudios,idProgramaEstudio'],
            'idSala' => ['required', 'integer', 'exists:salas,idSala'],
        ]);

        $serieActual = $this->obtenerSerieActual();

        $ultimoInventario = Inventario::where('idProgramaEstudio', $request->idProgramaEstudio)
            ->where('idSala', $request->idSala)
            ->where('st_registro', true)
            ->where('serie', $serieActual)
            ->orderByDesc('idInventario')
            ->first();

        $numero = '00000001';

        if ($ultimoInventario && !empty($ultimoInventario->numero)) {
            $numero = str_pad((string) ((int) $ultimoInventario->numero + 1), 8, '0', STR_PAD_LEFT);
        }

        return response()->json([
            'serie' => $serieActual,
            'numero' => $numero,
        ]);
    }

    private function obtenerSerieActual(): string
    {
        $periodo = (int) date('n') <= 6 ? 'I' : 'II';

        return sprintf('%s-%s', date('Y'), $periodo);
    }

    public function cambiarEstadoInventario(Request $request)
    {
        $request->validate([
            'id_inventario' => ['sometimes', 'integer', 'exists:inventarios,idInventario'],
            'idInventario' => ['sometimes', 'integer', 'exists:inventarios,idInventario'],
            'st_inventario' => ['required', 'string', Rule::in(['ABIERTO', 'CERRADO', 'ANULADO'])],
        ]);

        $idInventario = $request->input('idInventario', $request->input('id_inventario', $request->input('id')));
        $inventario = Inventario::findOrFail($idInventario);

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

    public function eliminarInventario(Request $request)
    {
        $idInventario = $request->input('idInventario', $request->input('id_inventario', $request->input('id')));
        $inventario = Inventario::findOrFail($idInventario);
        $inventario->update(['st_registro' => false]);

        return response()->json(['men' => 'Inventario desactivado con éxito.']);
    }
}
