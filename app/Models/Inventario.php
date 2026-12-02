<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Inventario extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'inventarios';
    protected $primaryKey = 'idInventario';
    public $timestamps = false;

    protected $fillable = [
        'idProgramaEstudio',
        'idDependencia',
        'idSala',
        'serie',
        'numero',
        'inventarioDRELM',
        'idCoordinadorArea',
        'idAsistenteAreaT1',
        'idAsistenteAreaT2',
        'nombreCoordinadorArea',
        'nombreAsistenteAreaT1',
        'nombreAsistenteAreaT2',
        'fechaEntrega',
        'fechaCierre',
        'fechaAnulacion',
        'observacion',
        'motivo_anulacion',
        'st_inventario',
        'st_registro',
        'idUsuarioCrea',
        'fechaCrea',
        'pcTerminalCrea',
        'idUsuarioModifica',
        'fechaModifica',
        'pcTerminalModifica',
        'tipoUnidadSnapshot',
        'nombreUnidadSnapshot',
        'nombreSalaSnapshot',
        'idCustodioSnapshot',
        'nombreCustodioSnapshot',
        'idEstadoOperativoSnapshot',
        'nombreEstadoOperativoSnapshot',
    ];


    protected $casts = [
        'fechaEntrega' => 'date',
        'fechaCierre' => 'datetime',
        'fechaAnulacion' => 'datetime',
    ];

    public function programaEstudio()
    {
        return $this->belongsTo(Programa_Estudio::class, 'idProgramaEstudio', 'idProgramaEstudio');
    }

    public function sala()
    {
        return $this->belongsTo(Sala::class, 'idSala', 'idSala');
    }

    public function dependencia()
    {
        return $this->belongsTo(Dependencia::class, 'idDependencia', 'idDependencia');
    }

    public function coordinadorArea()
    {
        return $this->belongsTo(Personal::class, 'idCoordinadorArea', 'idPersonal');
    }

    public function asistenteAreaT1()
    {
        return $this->belongsTo(Personal::class, 'idAsistenteAreaT1', 'idPersonal');
    }

    public function asistenteAreaT2()
    {
        return $this->belongsTo(Personal::class, 'idAsistenteAreaT2', 'idPersonal');
    }

    public function detalles()
    {
        return $this->hasMany(Detalle_Inventario::class, 'idInventario', 'idInventario');
    }
}
