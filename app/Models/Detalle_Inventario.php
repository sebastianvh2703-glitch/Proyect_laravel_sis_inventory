<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Detalle_Inventario extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'detalle_inventarios';
    protected $primaryKey = 'idInventarioDetalle';
    public $timestamps = false;

    protected $fillable = [
        'idInventario',
        'idBien',
        'idGrupo',
        'nombreGrupo',
        'idTipo',
        'nombreTipo',
        'cbi',
        'codigoPatrimonial',
        'nroDRELM',
        'descripcion',
        'idMarca',
        'nombreMarca',
        'idModelo',
        'nombreModelo',
        'serieMedida',
        'color',
        'idEstado',
        'nombreEstado',
        'otrasEspecificaciones',
        'st_registro',
        'idUsuarioCrea',
        'fechaCrea',
        'pcTerminalCrea',
        'idUsuarioModifica',
        'fechaModifica',
        'pcTerminalModifica',
        'idSalaSnapshot',
        'nombreSalaSnapshot',
        'tipoUnidadSnapshot',
        'nombreUnidadSnapshot',
        'idCustodioSnapshot',
        'nombreCustodioSnapshot',
        'idEstadoOperativoSnapshot',
        'nombreEstadoOperativoSnapshot',
        'condicionFisicaSnapshot',
    ];

    protected $casts = [
        'st_registro' => 'boolean',
        'fechaCrea' => 'datetime',
        'fechaModifica' => 'datetime',
    ];

    public function inventario()
    {
        return $this->belongsTo(Inventario::class, 'idInventario', 'idInventario');
    }

    public function bien()
    {
        return $this->belongsTo(Bien::class, 'idBien', 'idBien');
    }

    public function grupo()
    {
        return $this->belongsTo(Grupo::class, 'idGrupo', 'idGrupo');
    }

    public function gruposSnapshot()
    {
        return $this->hasMany(DetalleInventarioGrupo::class, 'idInventarioDetalle', 'idInventarioDetalle');
    }

    public function tipo()
    {
        return $this->belongsTo(Tipo::class, 'idTipo', 'idTipo');
    }

    public function marca()
    {
        return $this->belongsTo(Marca::class, 'idMarca', 'idMarca');
    }

    public function modelo()
    {
        return $this->belongsTo(Modelo::class, 'idModelo', 'idModelo');
    }

    public function estado()
    {
        return $this->belongsTo(Estado::class, 'idEstado', 'idEstado');
    }
}
