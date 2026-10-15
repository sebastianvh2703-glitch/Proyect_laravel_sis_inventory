<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Marca extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'marcas';
    protected $primaryKey = 'idMarca';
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

    public function modelos()
    {
        return $this->hasMany(Modelo::class, 'idMarca', 'idMarca');
    }

    public function bienes()
    {
        return $this->hasMany(Bien::class, 'idMarca', 'idMarca');
    }

    public function detalleInventarios()
    {
        return $this->hasMany(Detalle_Inventario::class, 'idMarca', 'idMarca');
    }
}
