<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Usuario_Programaestudio extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'usuario_programaestudios';
    protected $primaryKey = 'idUsuarioProgramaEstudio';
    public $timestamps = false;

    protected $fillable = [
        'idUsuario',
        'idProgramaEstudio',
        'acceso',
        'idUsuarioCrea',
        'fechaCrea',
        'pcTerminalCrea',
        'idUsuarioModifica',
        'fechaModifica',
        'pcTerminalModifica',
    ];

    protected $casts = [
        'acceso' => 'boolean',
        'fechaCrea' => 'datetime',
        'fechaModifica' => 'datetime',
    ];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'idUsuario', 'idUsuario');
    }

    public function programaEstudio()
    {
        return $this->belongsTo(Programa_Estudio::class, 'idProgramaEstudio', 'idProgramaEstudio');
    }
}
