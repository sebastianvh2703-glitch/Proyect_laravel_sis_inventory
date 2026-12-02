<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UsuarioPermisoBien extends Model
{
    protected $table = 'usuario_permisos_bienes';
    protected $primaryKey = 'idUsuarioPermisoBien';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['permitido' => 'boolean', 'fechaModifica' => 'datetime'];
}
