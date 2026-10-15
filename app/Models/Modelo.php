<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Modelo extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'modelos';
    protected $primaryKey = 'idModelo';
    public $timestamps = false;

    protected $fillable = [
        'idMarca',
        'nombre',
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

    public function marca()
    {
        return $this->belongsTo(Marca::class, 'idMarca', 'idMarca');
    }

    public function bienes()
    {
        return $this->hasMany(Bien::class, 'idModelo', 'idModelo');
    }

    public function detalleInventarios()
    {
        return $this->hasMany(Detalle_Inventario::class, 'idModelo', 'idModelo');
    }
}
