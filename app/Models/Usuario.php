<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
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

    public function poseeRol(string $nombreRol): bool
    {
        return $this->rol?->nombreRol === $nombreRol;
    }

    public static function idsProgramasPermitidosParaSesion(?int $idUsuario = null): array
    {
        $idUsuario = $idUsuario ?? (int) session('idUsuario');

        if ($idUsuario <= 0) {
            return Programa_Estudio::query()->pluck('idProgramaEstudio')->map(fn ($id) => (int) $id)->all();
        }

        $usuario = static::with('rol')->find($idUsuario);

        if (!$usuario) {
            return Programa_Estudio::query()->pluck('idProgramaEstudio')->map(fn ($id) => (int) $id)->all();
        }

        $rol = mb_strtoupper((string) ($usuario->rol?->nombreRol ?? session('nomRol', '')));

        if (in_array($rol, ['ADMINISTRADOR', 'COORDINADOR DE AREA'], true)) {
            return Programa_Estudio::query()->pluck('idProgramaEstudio')->map(fn ($id) => (int) $id)->all();
        }

        return Usuario_Programaestudio::query()
            ->where('idUsuario', $idUsuario)
            ->where('acceso', true)
            ->pluck('idProgramaEstudio')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public static function queryProgramasPermitidos(): Builder
    {
        $ids = static::idsProgramasPermitidosParaSesion();
        $query = Programa_Estudio::query()->orderBy('nombre');

        if (session()->has('idUsuario') && !empty($ids)) {
            return $query->whereIn('idProgramaEstudio', $ids);
        }

        return $query;
    }

    public function tieneAccesoPrograma(int $idPrograma): bool
    {
        $rol = mb_strtoupper((string) ($this->rol?->nombreRol ?? session('nomRol', '')));

        if (in_array($rol, ['ADMINISTRADOR', 'COORDINADOR DE AREA'], true)) {
            return true;
        }

        return $this->programaEstudios()
            ->where('programa_estudios.idProgramaEstudio', $idPrograma)
            ->wherePivot('acceso', true)
            ->exists();
    }

    public function esAdministrador(): bool
    {
        return $this->poseeRol('Administrador');
    }

    public function esCoordinadorArea(): bool
    {
        return $this->poseeRol('Coordinador de Area');
    }

    public function esAsistenteSala(): bool
    {
        return $this->poseeRol('Asistente de Sala');
    }

    public function esConsulta(): bool
    {
        return $this->poseeRol('Consulta');
    }
}
