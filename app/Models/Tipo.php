<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tipo extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'tipos';
    protected $primaryKey = 'idTipo';
    public $timestamps = false;

    protected $fillable = [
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

    public function bienes()
    {
        return $this->hasMany(Bien::class, 'idTipo', 'idTipo');
    }

    public function detalleInventarios()
    {
        return $this->hasMany(Detalle_Inventario::class, 'idTipo', 'idTipo');
    }
}
