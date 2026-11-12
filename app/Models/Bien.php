<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Bien extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'bienes';
    protected $primaryKey = 'idBien';
    public $timestamps = false;

    protected $fillable = [
        'idSala',
        'idGrupo',
        'idTipo',
        'idEstado',
        'idMarca',
        'idModelo',
        'cbi',
        'codigoPatrimonial',
        'descripcion',
        'serieMedida',
        'color',
        'otrasEspecificaciones',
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
    ];

    public function sala()
    {
        return $this->belongsTo(Sala::class, 'idSala', 'idSala');
    }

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
