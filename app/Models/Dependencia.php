<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Dependencia extends Model
{
    use SoftDeletes, Auditable;

    protected $table = 'dependencias';
    protected $primaryKey = 'idDependencia';
    public $timestamps = false;

    protected $fillable = [
        'nombre', 'descripcion', 'st_registro', 'idUsuarioCrea', 'fechaCrea', 'pcTerminalCrea',
        'idUsuarioModifica', 'fechaModifica', 'pcTerminalModifica',
    ];

    protected $casts = ['st_registro' => 'boolean', 'fechaCrea' => 'datetime', 'fechaModifica' => 'datetime'];

    public function salas()
    {
        return $this->hasMany(Sala::class, 'idDependencia', 'idDependencia');
    }

    public function bienes()
    {
        return $this->hasManyThrough(Bien::class, Sala::class, 'idDependencia', 'idSala', 'idDependencia', 'idSala');
    }

    public function usuarios()
    {
        return $this->belongsToMany(Usuario::class, 'usuario_dependencias', 'idDependencia', 'idUsuario', 'idDependencia', 'idUsuario')->withPivot('acceso');
    }
}
