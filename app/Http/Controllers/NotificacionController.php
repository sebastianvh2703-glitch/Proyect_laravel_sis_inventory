<?php

namespace App\Http\Controllers;

use App\Models\NotificacionEntrega;
use App\Models\Usuario;
use App\Services\NotificacionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificacionController extends Controller
{
    public function index(Request $request, NotificacionService $service): JsonResponse
    {
        $usuario = $this->usuarioActual();
        $pageSize = min(max((int) $request->query('per_page', 10), 1), 25);
        $query = NotificacionEntrega::query()
            ->with('evento')
            ->where('idUsuario', $usuario->idUsuario)
            ->whereNull('archivadaEn')
            ->orderByDesc('idNotificacionEntrega');
        $pagina = $query->paginate($pageSize);

        $eventos = $pagina->getCollection()->pluck('evento')->filter();
        $targetIds = $eventos->where('tipoObjetivo', 'inventario')->pluck('idObjetivo')->map(fn ($id) => (int) $id)->all();
        $visibles = array_fill_keys($service->inventariosVisibles($usuario, $targetIds), true);
        $items = $pagina->getCollection()->map(function (NotificacionEntrega $entrega) use ($visibles) {
            $evento = $entrega->evento;
            if (!$evento) return null;

            $esInventario = $evento->tipoObjetivo === 'inventario';
            $disponible = !$esInventario || isset($visibles[(int) $evento->idObjetivo]);
            $targetUrl = $esInventario && $disponible
                ? route('inventario.index', ['inventario' => $evento->idObjetivo])
                : null;
            if ($evento->tipoObjetivo === 'solicitud_bien') {
                $targetUrl = route('movimientos.index', ['seccion' => 'solicitudes']);
            }
            if ($evento->tipoObjetivo === 'usuario') {
                $targetUrl = route('usuario.index', ['clave' => $evento->idObjetivo]);
            }

            return [
                'id' => (int) $entrega->idNotificacionEntrega,
                'tipo' => $evento->tipo,
                'titulo' => $disponible ? $evento->titulo : 'Registro no disponible',
                'descripcion' => $disponible ? $evento->descripcion : 'El registro ya no está disponible para tu ámbito.',
                'fecha' => $evento->fechaEvento?->toIso8601String(),
                'leida' => $entrega->leidaEn !== null,
                'contexto' => $disponible ? $evento->contexto : null,
                'url' => $targetUrl,
                'es_contextual' => $esInventario,
            ];
        })->filter()->values();

        return response()->json([
            'notificaciones' => $items,
            'no_leidas' => NotificacionEntrega::query()
                ->where('idUsuario', $usuario->idUsuario)
                ->whereNull('archivadaEn')->whereNull('leidaEn')->count(),
            'pagina' => $pagina->currentPage(),
            'paginas' => $pagina->lastPage(),
            'total' => $pagina->total(),
        ]);
    }

    public function marcarLeida(Request $request, int $id, NotificacionService $service): JsonResponse
    {
        $usuario = $this->usuarioActual();
        $entrega = NotificacionEntrega::query()
            ->where('idUsuario', $usuario->idUsuario)
            ->whereKey($id)
            ->firstOrFail();
        $entrega->leidaEn ??= now();
        $entrega->save();

        $url = null;
        $contextoDisponible = null;
        if ($entrega->evento?->tipoObjetivo === 'inventario') {
            $idsVisibles = $service->inventariosVisibles($usuario, [(int) $entrega->evento->idObjetivo]);
            $contextoDisponible = $idsVisibles !== [];
            if ($contextoDisponible) {
                $url = route('inventario.index', ['inventario' => $entrega->evento->idObjetivo]);
            }
        }

        if ($entrega->evento?->tipoObjetivo === 'solicitud_bien') {
            $url = route('movimientos.index', ['seccion' => 'solicitudes']);
        }

        if ($entrega->evento?->tipoObjetivo === 'usuario') {
            $url = route('usuario.index', ['clave' => $entrega->evento->idObjetivo]);
        }

        return response()->json([
            'leida' => true,
            'url' => $url,
            'contexto_disponible' => $contextoDisponible,
            'no_leidas' => NotificacionEntrega::query()
                ->where('idUsuario', $usuario->idUsuario)
                ->whereNull('archivadaEn')->whereNull('leidaEn')->count(),
        ]);
    }

    public function marcarTodasLeidas(): JsonResponse
    {
        $usuario = $this->usuarioActual();
        $actualizadas = NotificacionEntrega::query()
            ->where('idUsuario', $usuario->idUsuario)
            ->whereNull('archivadaEn')->whereNull('leidaEn')
            ->update(['leidaEn' => now(), 'updated_at' => now()]);

        return response()->json(['actualizadas' => $actualizadas, 'no_leidas' => 0]);
    }

    private function usuarioActual(): Usuario
    {
        $usuario = Usuario::with(['rol', 'personal'])->find((int) session('idUsuario', 0));
        abort_unless($usuario && $usuario->cuentaHabilitada(), 403);

        return $usuario;
    }
}
