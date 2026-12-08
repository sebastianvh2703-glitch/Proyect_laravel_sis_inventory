<?php

namespace App\Http\Controllers;

use App\Helpers\Permisos;
use App\Http\Requests\Institucion\StoreInstitucionRequest;
use App\Http\Requests\Institucion\UpdateInstitucionRequest;
use App\Models\Institucion;
use App\Models\Usuario;
use App\Services\ConsultaIdentidadService;
use App\Services\ResultadoConsultaIdentidad;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Throwable;

class InstitucionController extends Controller
{
    public function index(ConsultaIdentidadService $consultaDocumento)
    {
        return view('paginas.Minstitucion', [
            'consultaRucDisponible' => $consultaDocumento->estaHabilitadoPara('RUC'),
        ]);
    }

    /** Comprueba duplicidad local sin consumir cuota del proveedor externo. */
    public function comprobarRuc(Request $request)
    {
        $this->asegurarAdministrador();

        $datos = Validator::make($request->all(), [
            'ruc' => ['required', 'string', 'regex:/^[0-9]{11}$/D'],
            'idInstitucion' => ['nullable', 'integer', 'min:1', 'exists:instituciones,idInstitucion'],
        ])->validate();

        return $this->respuestaDuplicidadRuc(
            $datos['ruc'],
            isset($datos['idInstitucion']) ? (int) $datos['idInstitucion'] : null
        );
    }

    /** Consulta una sugerencia fiscal; nunca guarda los datos devueltos. */
    public function consultarRuc(Request $request, ConsultaIdentidadService $consultaDocumento)
    {
        $this->asegurarAdministrador();

        try {
            $datos = Validator::make($request->all(), [
                'ruc' => ['required', 'string', 'regex:/^[0-9]{11}$/D'],
                'forzar_actualizacion' => ['sometimes', 'boolean'],
                'idInstitucion' => ['nullable', 'integer', 'min:1', 'exists:instituciones,idInstitucion'],
            ], [
                'ruc.required' => 'Ingrese el RUC de la instituciÃ³n.',
                'ruc.regex' => 'El RUC debe contener exactamente 11 dÃ­gitos.',
            ])->validate();

            $duplicidad = $this->respuestaDuplicidadRuc(
                $datos['ruc'],
                isset($datos['idInstitucion']) ? (int) $datos['idInstitucion'] : null
            );
            if ($duplicidad->getData(true)['estado'] === 'registro_existente') {
                return $duplicidad;
            }

            $resultado = $consultaDocumento->consultarRuc(
                $datos['ruc'],
                (bool) ($datos['forzar_actualizacion'] ?? false)
            );
            $consumo = $consultaDocumento->consumoMensual();

            if ($resultado->estado === ResultadoConsultaIdentidad::ENCONTRADO) {
                return response()->json([
                    'estado' => 'encontrado',
                    'mensaje' => 'Datos disponibles. RevÃ­selos y corrÃ­jalos antes de guardar.',
                    'datos' => array_diff_key($resultado->datosNormalizados, ['ruc' => true]),
                    'consumo' => $consumo,
                ]);
            }

            $respuesta = match ($resultado->estado) {
                ResultadoConsultaIdentidad::NO_ENCONTRADO => [
                    'estado' => 'no_encontrado', 'mensaje' => 'No se encontraron datos para ese RUC. Puede completarlos manualmente.', 'codigo' => 200,
                ],
                ResultadoConsultaIdentidad::RESPUESTA_INCOMPLETA => [
                    'estado' => 'respuesta_incompleta', 'mensaje' => 'El servicio devolviÃ³ datos incompletos. Puede continuar manualmente.', 'codigo' => 502,
                ],
                ResultadoConsultaIdentidad::CREDENCIALES_RECHAZADAS => [
                    'estado' => 'credenciales_rechazadas', 'mensaje' => 'Decolecta rechazó la credencial. Verifique que siga vigente.', 'codigo' => 502,
                ],
                ResultadoConsultaIdentidad::ACCESO_DENEGADO => [
                    'estado' => 'acceso_denegado', 'mensaje' => 'La cuenta de Decolecta no tiene acceso autorizado a este servicio.', 'codigo' => 502,
                ],
                ResultadoConsultaIdentidad::SOLICITUD_RECHAZADA => [
                    'estado' => 'solicitud_rechazada', 'mensaje' => 'Decolecta no pudo procesar el RUC. Revise el número y continúe manualmente.', 'codigo' => 422,
                ],
                ResultadoConsultaIdentidad::NO_HABILITADO => [
                    'estado' => 'credenciales_no_configuradas', 'mensaje' => 'La consulta automÃ¡tica no estÃ¡ habilitada. Puede continuar manualmente.', 'codigo' => 503,
                ],
                ResultadoConsultaIdentidad::LIMITE_ALCANZADO => [
                    'estado' => 'limite_alcanzado', 'mensaje' => 'Se alcanzÃ³ el lÃ­mite interno de consultas. Puede continuar manualmente.', 'codigo' => 429,
                ],
                default => [
                    'estado' => 'servicio_no_disponible', 'mensaje' => 'El servicio no estÃ¡ disponible. Puede continuar manualmente.', 'codigo' => 503,
                ],
            };

            return response()->json([
                'estado' => $respuesta['estado'],
                'mensaje' => $respuesta['mensaje'],
                'consumo' => $consumo,
            ], $respuesta['codigo']);
        } catch (ValidationException) {
            return response()->json([
                'estado' => 'documento_invalido',
                'mensaje' => 'Revise que el RUC tenga exactamente 11 dÃ­gitos.',
            ], 422);
        } catch (Throwable) {
            $correlacion = (string) Str::uuid();
            Log::error('FallÃ³ una consulta de RUC.', ['correlation_id' => $correlacion]);

            return response()->json([
                'estado' => 'error_interno',
                'mensaje' => 'No se pudo completar la consulta. Puede continuar manualmente.',
            ], 500);
        }
    }

    private function respuestaDuplicidadRuc(string $ruc, ?int $ignorarId)
    {
        $institucion = Institucion::withTrashed()
            ->where('ruc', $ruc)
            ->when($ignorarId, fn ($query) => $query->where('idInstitucion', '<>', $ignorarId))
            ->first(['idInstitucion', 'nombre', 'deleted_at']);

        if (!$institucion) {
            return response()->json(['estado' => 'no_registrado']);
        }

        $disponible = !$institucion->trashed();

        return response()->json([
            'estado' => 'registro_existente',
            'mensaje' => $disponible
                ? 'Este RUC ya está registrado. Abra la institución existente para sincronizar sus datos.'
                : 'Este RUC ya está asociado a un registro archivado. Revise el registro institucional antes de continuar.',
            'registro' => $disponible ? [
                'idInstitucion' => (int) $institucion->idInstitucion,
                'nombre' => $institucion->nombre,
            ] : null,
        ]);
    }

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
