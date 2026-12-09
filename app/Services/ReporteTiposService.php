<?php

namespace App\Services;

use App\Models\Bien;
use App\Models\Dependencia;
use App\Models\Estado;
use App\Models\IncidenciaBien;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reportes específicos de bienes de una unidad (programa o dependencia). Comparten
 * el formato del inventario: mismas columnas base y una columna final de detalle.
 */
class ReporteTiposService
{
    public const TIPOS = [
        'bajas' => [
            'titulo' => 'Bienes de baja',
            'ayuda' => 'Para sustentar la baja y pedir la reposición a la DRELM. Se agrupan por motivo.',
            'icono' => 'archive',
        ],
        'mal-estado' => [
            'titulo' => 'Bienes en mal estado',
            'ayuda' => 'Bienes activos con estado MALO: candidatos a reparación o a baja.',
            'icono' => 'exclamation-triangle',
        ],
        'responsable' => [
            'titulo' => 'Bienes por responsable',
            'ayuda' => 'Hoja de cargo: qué bienes tiene a su cargo cada persona.',
            'icono' => 'person-check',
        ],
        'incidencias' => [
            'titulo' => 'Pérdidas, robos e investigaciones',
            'ayuda' => 'Bienes en investigación o con pérdida o robo confirmado.',
            'icono' => 'shield-exclamation',
        ],
        'prestamos' => [
            'titulo' => 'Préstamos vigentes',
            'ayuda' => 'Bienes fuera de su sala: quién los tiene y cuándo deben volver.',
            'icono' => 'box-arrow-up-right',
        ],
    ];

    public function __construct(private ReporteBienesService $base, private AlcanceOrganizacional $alcance)
    {
    }

    /** Valida que el usuario pueda reportar la unidad y devuelve [tipoUnidad, modelo]. */
    public function unidad(Usuario $usuario, ?int $idPrograma, ?int $idDependencia): array
    {
        abort_if(($idPrograma && $idDependencia) || (!$idPrograma && !$idDependencia), 422, 'Elija el programa o la dependencia del reporte.');
        $admin = $this->alcance->esAdministrador($usuario);
        if ($idPrograma) {
            abort_unless($admin || in_array($idPrograma, $this->alcance->idsProgramas($usuario), true), 404);
            $modelo = Programa_Estudio::query()->where('st_registro', true)->findOrFail($idPrograma);

            return ['PROGRAMA', $modelo];
        }
        abort_unless($admin || in_array($idDependencia, $this->alcance->idsDependencias($usuario), true), 404);
        $modelo = Dependencia::query()->where('st_registro', true)->findOrFail($idDependencia);

        return ['DEPENDENCIA', $modelo];
    }

    private function consultaBienes(Usuario $usuario, string $tipoUnidad, $unidad, ?int $idSala): Builder
    {
        $query = Bien::query()->with(['tipo', 'marca', 'modelo', 'estado', 'sala'])
            ->whereHas('sala', function ($sala) use ($usuario, $tipoUnidad, $unidad, $idSala) {
                if ($tipoUnidad === 'PROGRAMA') {
                    $sala->where('idProgramaEstudio', $unidad->idProgramaEstudio)->whereNull('idDependencia');
                } else {
                    $sala->where('idDependencia', $unidad->idDependencia)->whereNull('idProgramaEstudio');
                }
                if ($idSala) {
                    $sala->where('salas.idSala', $idSala);
                }
                $this->alcance->aplicarAmbitoSalas($sala, $usuario);
            })
            ->whereNull('bienes.deleted_at');

        return $query->orderBy('bienes.idBien');
    }

    /** Opciones válidas para cada filtro específico (se usan para validar y para armar la interfaz). */
    public function modelo(string $tipo, Usuario $usuario, array $f): array
    {
        abort_unless(isset(self::TIPOS[$tipo]), 404, 'Tipo de reporte desconocido.');
        [$tipoUnidad, $unidad] = $this->unidad($usuario, $f['idPrograma'] ?? null, $f['idDependencia'] ?? null);
        $idSala = !empty($f['idSala']) ? (int) $f['idSala'] : null;
        $sala = null;
        if ($idSala) {
            $sala = Sala::query()->findOrFail($idSala);
            abort_unless($this->alcance->estaEnAmbito($usuario, $sala), 404);
            abort_unless(($tipoUnidad === 'PROGRAMA' ? (int) $sala->idProgramaEstudio === (int) $unidad->idProgramaEstudio : (int) $sala->idDependencia === (int) $unidad->idDependencia), 404);
        }
        $consulta = $this->consultaBienes($usuario, $tipoUnidad, $unidad, $idSala);
        $r = match ($tipo) {
            'bajas' => $this->bajas($consulta, $f),
            'mal-estado' => $this->malEstado($consulta),
            'responsable' => $this->porResponsable($consulta, $usuario, $f),
            'incidencias' => $this->incidencias($consulta),
            'prestamos' => $this->prestamos($consulta),
        };
        $cargos = $this->base->cargos($tipoUnidad, $unidad->nombre);
        $personal = $usuario->personal ?? null;
        $emisor = $personal ? trim($personal->nombre . ' ' . $personal->apellido) : (string) ($usuario->nickname ?? '');
        $titulo = mb_strtoupper(self::TIPOS[$tipo]['titulo']) . ($sala ? ' · ' . mb_strtoupper($sala->nombre) : '');

        $modelo = [
            'tipo' => $tipo,
            'titulo' => $titulo,
            'cabecera' => [
                [$tipoUnidad === 'PROGRAMA' ? 'Programa de estudios' : 'Dependencia', $unidad->nombre, 'Sala', $sala?->nombre ?? 'Todas las salas'],
                ['Emitido por', $emisor !== '' ? $emisor : 'Usuario del sistema', 'Criterio', $r['criterio']],
                ['Fecha de emisión', now()->format('j/n/Y'), 'Total', $r['total'] . ' bien(es)'],
            ],
            'columnas' => $this->columnas($r['detalleTitulo']),
            'secciones' => $r['secciones'],
            'firmas' => $this->base->firmas([], $cargos),
            'archivo' => $this->base->slug(self::TIPOS[$tipo]['titulo'] . '_' . $unidad->nombre . ($sala ? '_' . $sala->nombre : '')) . '_' . now()->format('Ymd'),
            'extra' => [['Unidad', $unidad->nombre]],
            'leyenda_extra' => $r['leyenda'] ?? [],
            'ids' => $r['ids'] ?? [],
            'opciones' => $r['opciones'] ?? [],
        ];
        $modelo = $this->base->completar($modelo);
        foreach ($modelo['leyenda_extra'] as $l) {
            $modelo['leyenda'][] = $l;
        }

        return $modelo;
    }

    private function columnas(string $detalleTitulo): array
    {
        $cols = array_slice(ReporteBienesService::COLUMNAS_BASE, 0, 8);
        $cols[3][2] = 24;
        $cols[] = ['detalle', mb_strtoupper($detalleTitulo), 30, 'l'];

        return $cols;
    }

    private function fila(Bien $b, string $detalle, ?string $grupo): array
    {
        $s = $this->base;

        return [
            'grupo' => $grupo,
            'codigoPatrimonial' => $s->valor($b->codigoPatrimonial, 'S/N'),
            'cbi' => $s->valor($b->cbi, 'S/N'),
            'descripcion' => $s->valor($b->descripcion, 'S/D'),
            'marca' => $s->valor($b->marca?->nombre, 'S/M'),
            'modelo' => $s->valor($b->modelo?->nombre, 'S/M'),
            'serie' => $s->valor($b->serieMedida, 'S/N'),
            'estado' => $b->idEstado ? (string) $b->idEstado : 'S/E',
            'detalle' => $detalle,
        ];
    }

    private function resultado(Collection $filas, string $criterio, string $detalleTitulo, string $sinGrupo, array $extra = []): array
    {
        return [
            'secciones' => $this->base->seccionar($filas->values(), $sinGrupo),
            'criterio' => $criterio,
            'detalleTitulo' => $detalleTitulo,
            'total' => $filas->count(),
        ] + $extra;
    }

    private function bajas(Builder $consulta, array $f): array
    {
        $tramite = in_array($f['tramite'] ?? 'PENDIENTE', ['PENDIENTE', 'ENVIADO', 'TODOS'], true) ? ($f['tramite'] ?? 'PENDIENTE') : 'PENDIENTE';
        $q = $consulta->where('bienes.st_registro', false)->whereNotNull('bienes.motivoBaja');
        if ($tramite !== 'TODOS') {
            $q->where('bienes.tramiteBaja', $tramite);
        }
        if (!empty($f['desde'])) {
            $q->where('bienes.fechaBaja', '>=', Carbon::parse($f['desde'])->startOfDay());
        }
        if (!empty($f['hasta'])) {
            $q->where('bienes.fechaBaja', '<=', Carbon::parse($f['hasta'])->endOfDay());
        }
        $bienes = $q->get();
        $filas = $bienes->map(function (Bien $b) {
            $partes = [$b->fechaBaja?->format('d/m/Y') ?? 'Sin fecha'];
            if ($b->detalleBaja) {
                $partes[] = $b->detalleBaja;
            }
            if ($b->tramiteBaja === 'ENVIADO') {
                $partes[] = 'Enviado' . ($b->oficioBaja ? ' · oficio ' . $b->oficioBaja : '');
            }

            return $this->fila($b, implode(' · ', $partes), 'BAJA POR ' . mb_strtoupper(Bien::MOTIVOS_BAJA[$b->motivoBaja] ?? $b->motivoBaja));
        });
        $criterio = 'Bajas ' . match ($tramite) { 'PENDIENTE' => 'pendientes de envío', 'ENVIADO' => 'ya enviadas', default => 'de todos los trámites' };

        return $this->resultado($filas, $criterio, 'Fecha y detalle de la baja', 'BAJAS', ['ids' => $bienes->pluck('idBien')->all(), 'leyenda' => [['MOTIVOS', 'DETERIORO = mal estado · OBSOLESCENCIA = sin uso técnico · PÉRDIDA / ROBO = confirmados por investigación']]]);
    }

    private function malEstado(Builder $consulta): array
    {
        $idMalo = Estado::query()->whereRaw('UPPER(nombre) = ?', ['MALO'])->value('idEstado');
        $bienes = $idMalo ? $consulta->where('bienes.st_registro', true)->where('bienes.idEstado', $idMalo)->get() : collect();
        $filas = $bienes->map(fn (Bien $b) => $this->fila($b, $this->base->valor($b->otrasEspecificaciones, ''), $b->sala?->nombre));

        return $this->resultado($filas, 'Bienes activos con estado MALO', 'Observaciones', 'SIN SALA');
    }

    private function porResponsable(Builder $consulta, Usuario $usuario, array $f): array
    {
        $bienes = $consulta->where('bienes.st_registro', true)->with('custodiaVigente.personal')->get();
        $todos = $bienes;
        if (!empty($f['idPersonal'])) {
            $bienes = $bienes->filter(fn ($b) => (int) $b->custodiaVigente?->idPersonal === (int) $f['idPersonal']);
        }
        $ids = $todos->map(fn ($b) => $b->custodiaVigente?->idPersonal)->filter()->unique()->values()->all();
        $visibles = $this->alcance->esAdministrador($usuario) ? array_flip($ids) : array_flip($this->alcance->idsPersonalesEnAmbito($usuario, $ids));
        $opciones = $todos->map(fn ($b) => $b->custodiaVigente)->filter()->unique('idPersonal')
            ->filter(fn ($c) => isset($visibles[$c->idPersonal]))
            ->map(fn ($c) => ['id' => (int) $c->idPersonal, 'nombre' => trim($c->personal->apellido . ', ' . $c->personal->nombre)])
            ->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
        $filas = $bienes->map(function (Bien $b) use ($visibles) {
            $c = $b->custodiaVigente;
            $grupo = null;
            if ($c) {
                $grupo = isset($visibles[$c->idPersonal]) ? trim($c->personal->apellido . ', ' . $c->personal->nombre) : 'Responsable fuera de su alcance';
            }

            return $this->fila($b, ($b->sala?->nombre ?? '') . ($c ? ' · desde ' . Carbon::parse($c->fechaInicio)->format('d/m/Y') : ''), $grupo);
        });

        return $this->resultado($filas, empty($f['idPersonal']) ? 'Todos los responsables' : 'Un responsable', 'Sala y fecha de entrega', 'SIN RESPONSABLE ASIGNADO', ['opciones' => ['responsables' => $opciones]]);
    }

    private function incidencias(Builder $consulta): array
    {
        $bienes = $consulta->where('bienes.st_registro', true)
            ->whereHas('estadoOperativo', fn ($e) => $e->whereIn('codigo', ['EN_INVESTIGACION', 'PERDIDA_CONFIRMADA', 'ROBO_CONFIRMADO']))
            ->with('estadoOperativo')->get();
        $ultimas = IncidenciaBien::query()->whereIn('idBien', $bienes->pluck('idBien'))->orderBy('idIncidenciaBien')->get()->groupBy('idBien')->map->last();
        $titulos = ['EN_INVESTIGACION' => 'EN INVESTIGACIÓN', 'PERDIDA_CONFIRMADA' => 'PÉRDIDA CONFIRMADA', 'ROBO_CONFIRMADO' => 'ROBO CONFIRMADO'];
        $filas = $bienes->map(function (Bien $b) use ($ultimas, $titulos) {
            $i = $ultimas->get($b->idBien);
            $detalle = $i ? Carbon::parse($i->fechaRegistro)->format('d/m/Y') . ' · ' . $i->descripcion : '';

            return $this->fila($b, $detalle, $titulos[$b->estadoOperativo->codigo] ?? null);
        });

        return $this->resultado($filas, 'En investigación, pérdida o robo confirmado', 'Fecha y descripción', 'OTRAS INCIDENCIAS');
    }

    private function prestamos(Builder $consulta): array
    {
        $vigentes = DB::table('prestamos_bien_vigentes')->pluck('idPrestamoBien', 'idBien');
        $bienes = $consulta->where('bienes.st_registro', true)->whereIn('bienes.idBien', $vigentes->keys()->all() ?: [0])->get();
        $prestamos = \App\Models\PrestamoBien::query()->with('destinatarioPersonal')->whereIn('idPrestamoBien', $vigentes->values()->unique()->all() ?: [0])->get()->keyBy('idPrestamoBien');
        $filas = $bienes->map(function (Bien $b) use ($vigentes, $prestamos) {
            $p = $prestamos->get($vigentes[$b->idBien]);
            $dest = $p ? ($p->destinatarioPersonal ? trim($p->destinatarioPersonal->apellido . ', ' . $p->destinatarioPersonal->nombre) : trim(($p->nombreDestinatarioExterno ?: '') . ($p->entidadExterna ? ' (' . $p->entidadExterna . ')' : ''))) : '';
            $retorno = $p?->fechaPrevistaRetorno ? Carbon::parse($p->fechaPrevistaRetorno) : null;
            $detalle = $retorno ? 'Retorna ' . $retorno->format('d/m/Y') . ($retorno->isPast() ? ' · VENCIDO' : '') : 'Sin fecha de retorno';

            return $this->fila($b, $detalle, $dest ?: 'Destinatario no registrado');
        });

        return $this->resultado($filas, 'Préstamos en curso', 'Retorno previsto', 'SIN DESTINATARIO');
    }
}
