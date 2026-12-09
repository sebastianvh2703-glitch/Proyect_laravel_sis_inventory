<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Bien extends Model
{
    public const MOTIVOS_BAJA = [
        'DETERIORO' => 'Deterioro o mal estado',
        'OBSOLESCENCIA' => 'Obsolescencia',
        'PERDIDA' => 'Pérdida',
        'ROBO' => 'Robo',
        'OTRO' => 'Otro motivo',
    ];

    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'bienes';
    protected $primaryKey = 'idBien';
    public $timestamps = false;

    protected $fillable = [
        'idSala',
        'idGrupo',
        'idTipo',
        'idEstado',
        'idEstadoOperativo',
        'condicionFisicaActual',
        'idMarca',
        'idModelo',
        'cbi',
        'codigoPatrimonial',
        'descripcion',
        'serieMedida',
        'color',
        'otrasEspecificaciones',
        'fechaBaja',
        'motivoBaja',
        'detalleBaja',
        'tramiteBaja',
        'oficioBaja',
        'fechaEnvioBaja',
        'st_registro',
        'idUsuarioCrea',
        'fechaCrea',
        'pcTerminalCrea',
        'idUsuarioModifica',
        'fechaModifica',
        'pcTerminalModifica',
    ];

    protected $casts = [
        'st_registro' => 'boolean',
        'fechaCrea' => 'datetime',
        'fechaModifica' => 'datetime',
        'fechaBaja' => 'datetime',
        'fechaEnvioBaja' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Compatibilidad de transición para código/fixtures que aún escriben idGrupo.
        // Las consultas actuales siempre leen la pivot.
        static::created(function (Bien $bien): void {
            if ($bien->idGrupo) {
                $bien->grupos()->syncWithoutDetaching([(int) $bien->idGrupo]);
            }
        });

    }

    public function sala()
    {
        return $this->belongsTo(Sala::class, 'idSala', 'idSala');
    }

    public function estadoOperativo()
    {
        return $this->belongsTo(EstadoOperativoBien::class, 'idEstadoOperativo', 'idEstadoOperativo');
    }

    public function custodias()
    {
        return $this->hasMany(CustodiaBien::class, 'idBien', 'idBien');
    }

    public function custodiaVigente()
    {
        return $this->hasOne(CustodiaBien::class, 'idBien', 'idBien')->where('vigente', true);
    }

    public function movimientos()
    {
        return $this->hasManyThrough(MovimientoBien::class, MovimientoBienDetalle::class, 'idBien', 'idMovimientoBien', 'idBien', 'idMovimientoBien');
    }

    public function prestamosActivos()
    {
        return $this->belongsToMany(PrestamoBien::class, 'prestamos_bien_vigentes', 'idBien', 'idPrestamoBien', 'idBien', 'idPrestamoBien');
    }

    public function grupos()
    {
        return $this->belongsToMany(Grupo::class, 'bien_grupo', 'idBien', 'idGrupo', 'idBien', 'idGrupo');
    }

    /** Compatibilidad temporal: solo representa la relación antigua cuando hay un grupo único. */
    public function grupo()
    {
        return $this->belongsTo(Grupo::class, 'idGrupo', 'idGrupo');
    }

    public function tipo()
    {
        return $this->belongsTo(Tipo::class, 'idTipo', 'idTipo');
    }

    public function estado()
    {
        return $this->belongsTo(Estado::class, 'idEstado', 'idEstado');
    }

    public function marca()
    {
        return $this->belongsTo(Marca::class, 'idMarca', 'idMarca');
    }

    public function modelo()
    {
        return $this->belongsTo(Modelo::class, 'idModelo', 'idModelo');
    }

    public function detalleInventarios()
    {
        return $this->hasMany(Detalle_Inventario::class, 'idBien', 'idBien');
    }

    public function referenciasHistoricas()
    {
        return $this->hasMany(ReferenciaHistoricaBien::class, 'idBien', 'idBien');
    }
}
