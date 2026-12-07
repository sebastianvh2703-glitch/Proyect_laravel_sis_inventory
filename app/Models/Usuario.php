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
        'idInstitucionPredeterminada',
        'st_registro',
        'debe_cambiar_password',
        'limite_altas_mensual',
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
        'debe_cambiar_password' => 'boolean',
        'fechaCrea' => 'datetime',
        'fechaModifica' => 'datetime',
        'password' => 'hashed',
    ];

    public function personal()
    {
        return $this->belongsTo(Personal::class, 'idPersonal', 'idPersonal');
    }

    /**
     * La cuenta solo puede autenticarse mientras Usuario, Personal y Rol
     * estén activos y no hayan sido eliminados lógicamente.
     */
    public function cuentaHabilitada(): bool
    {
        $personal = $this->personal;
        $rol = $this->rol;

        return $this->st_registro
            && !$this->trashed()
            && $personal !== null
            && $personal->st_registro
            && !$personal->trashed()
            && $rol !== null
            && $rol->st_registro
            && !$rol->trashed();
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

    public function dependenciasAutorizadas()
    {
        return $this->belongsToMany(Dependencia::class, 'usuario_dependencias', 'idUsuario', 'idDependencia', 'idUsuario', 'idDependencia')
            ->withPivot('acceso');
    }

    public function permisosBienes()
    {
        return $this->hasMany(UsuarioPermisoBien::class, 'idUsuario', 'idUsuario');
    }

    public function notificaciones()
    {
        return $this->hasMany(NotificacionEntrega::class, 'idUsuario', 'idUsuario');
    }

    public static function normalizarRol(?string $nombreRol): string
    {
        $rol = trim((string) ($nombreRol ?? ''));
        $rol = mb_strtoupper($rol);
        $rol = str_replace(['Á', 'É', 'Í', 'Ó', 'Ú', 'Ñ'], ['A', 'E', 'I', 'O', 'U', 'N'], $rol);
        $rol = preg_replace('/\s+/', ' ', $rol);

        $alias = [
            'ADMINISTRADOR' => 'ADMINISTRADOR',
            'COORDINADOR DE AREA' => 'COORDINADOR',
            'COORDINADOR' => 'COORDINADOR',
            'ASISTENTE DE SALA' => 'ASISTENTE',
            'ASISTENTE' => 'ASISTENTE',
            'CONSULTA' => 'CONSULTA',
        ];

        return $alias[$rol] ?? $rol;
    }

    public function poseeRol(string $nombreRol): bool
    {
        return self::normalizarRol($this->rol?->nombreRol ?? session('nomRol', '')) === self::normalizarRol($nombreRol);
    }

    public static function idsProgramasPermitidosParaSesion(?int $idUsuario = null): array
    {
        $idUsuario = $idUsuario ?? (int) session('idUsuario');

        if ($idUsuario <= 0) {
            return [];
        }

        $usuario = static::with(['rol', 'personal'])->find($idUsuario);

        if (!$usuario || !$usuario->cuentaHabilitada()) {
            return [];
        }

        $rol = self::normalizarRol((string) $usuario->rol->nombreRol);

        if ($rol === 'ADMINISTRADOR') {
            return Programa_Estudio::query()->pluck('idProgramaEstudio')->map(fn ($id) => (int) $id)->all();
        }

        return Usuario_Programaestudio::query()
            ->where('idUsuario', $idUsuario)
            ->where('acceso', true)
            ->pluck('idProgramaEstudio')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public static function idsProgramasOperativosParaSesion(?int $idUsuario = null): array
    {
        $idsPermitidos = static::idsProgramasPermitidosParaSesion($idUsuario);

        return Programa_Estudio::query()
            ->where('st_registro', true)
            ->whereIn('idProgramaEstudio', $idsPermitidos ?: [0])
            ->pluck('idProgramaEstudio')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public static function queryProgramasPermitidos(bool $soloActivos = false): Builder
    {
        $ids = static::idsProgramasPermitidosParaSesion();
        $query = Programa_Estudio::query()->orderBy('nombre');

        if (!session()->has('idUsuario')) {
            return $query->whereIn('idProgramaEstudio', [0]);
        }

        $query->whereIn('idProgramaEstudio', $ids ?: [0]);

        if ($soloActivos) {
            $query->where('st_registro', true);
        }

        return $query;
    }

    public function tieneAccesoPrograma(int $idPrograma): bool
    {
        $rol = self::normalizarRol((string) ($this->rol?->nombreRol ?? session('nomRol', '')));

        if ($rol === 'ADMINISTRADOR') {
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
