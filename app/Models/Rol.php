<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Rol extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'roles';
    protected $primaryKey = 'idRol';
    public $timestamps = false;

    protected $fillable = [
        'nombreRol',
        'descripcion',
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

    public function usuarios()
    {
        return $this->hasMany(Usuario::class, 'idRol', 'idRol');
    }
}
