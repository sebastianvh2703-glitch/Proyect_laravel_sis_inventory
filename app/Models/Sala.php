<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Sala extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'salas';
    protected $primaryKey = 'idSala';
    public $timestamps = false;

    protected $fillable = [
        'idProgramaEstudio',
        'idDependencia',
        'nombre',
        'ubicacion',
        'observacion',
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
    
    public function programaEstudio()
    {
        return $this->belongsTo(Programa_Estudio::class, 'idProgramaEstudio', 'idProgramaEstudio');
    }

    public function dependencia()
    {
        return $this->belongsTo(Dependencia::class, 'idDependencia', 'idDependencia');
    }

    public function historialAdscripciones()
    {
        return $this->hasMany(HistorialAdscripcionSala::class, 'idSala', 'idSala')->orderBy('fechaRegistro');
    }

    public function grupos()
    {
        return $this->hasMany(Grupo::class, 'idSala', 'idSala');
    }

    public function bienes()
    {
        return $this->hasMany(Bien::class, 'idSala', 'idSala');
    }

    public function inventarios()
    {
        return $this->hasMany(Inventario::class, 'idSala', 'idSala');
    }
}
