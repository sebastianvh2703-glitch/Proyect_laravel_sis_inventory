<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Grupo extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'grupos';
    protected $primaryKey = 'idGrupo';
    public $timestamps = false;

    protected $fillable = [
        'idSala',
        'nombre',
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

    public function sala()
    {
        return $this->belongsTo(Sala::class, 'idSala', 'idSala');
    }

    public function bienes()
    {
        return $this->belongsToMany(Bien::class, 'bien_grupo', 'idGrupo', 'idBien', 'idGrupo', 'idBien');
    }

    public function detalleInventarios()
    {
        return $this->hasMany(Detalle_Inventario::class, 'idGrupo', 'idGrupo');
    }
}
