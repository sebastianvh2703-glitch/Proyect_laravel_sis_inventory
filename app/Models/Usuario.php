<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
// use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;

class Usuario extends Authenticatable
{
    use HasFactory, SoftDeletes, Notifiable, Auditable;

    protected $table = 'usuarios';
    protected $primaryKey = 'idUsuario';
    public $timestamps = false;

    public function getAuthIdentifierName()
    {
        return 'idUsuario';
    }

    protected $fillable = [
        'nickname',
        'password',
        'idPersonal',
        'idRol',
        'st_registro',
        'idUsuarioCrea',
        'fechaCrea',
        'pcTerminalCrea',
        'idUsuarioModifica',
        'fechaModifica',
        'pcTerminalModifica',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'st_registro' => 'boolean',
        'fechaCrea' => 'datetime',
        'fechaModifica' => 'datetime',
        'password' => 'hashed',
    ];

    public function personal()
    {
        return $this->belongsTo(Personal::class, 'idPersonal', 'idPersonal');
    }

    public function rol()
    {
        return $this->belongsTo(Rol::class, 'idRol', 'idRol');
    }

    public function usuarioProgramaEstudios()
    {
        return $this->hasMany(Usuario_Programaestudio::class, 'idUsuario', 'idUsuario');
    }

    public function programaEstudios()
    {
        return $this->belongsToMany(
            Programa_Estudio::class,
            'usuario_programaestudios',
            'idUsuario',
            'idProgramaEstudio',
            'idUsuario',
            'idProgramaEstudio'
        )->withPivot('acceso')->withTimestamps(false);
    }

    public function tieneRol(string $nombreRol): bool
    {
        return $this->rol?->nombreRol === $nombreRol;
    }

    public function esAdministrador(): bool
    {
        return $this->tieneRol('Administrador');
    }

    public function esCoordinador(): bool
    {
        return $this->tieneRol('Coordinador de Area');
    }

    public function esAsistente(): bool
    {
        return $this->tieneRol('Asistente de Sala');
    }

    public function esConsulta(): bool
    {
        return $this->tieneRol('Consulta');
    }
}
