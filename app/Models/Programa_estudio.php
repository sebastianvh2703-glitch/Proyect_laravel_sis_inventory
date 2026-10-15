<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Programa_Estudio extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'programa_estudios';
    protected $primaryKey = 'idProgramaEstudio';
    public $timestamps = false;

    protected $fillable = [
        'idInstitucion',
        'nombre',
        'descripcion',
        'observacion',
        'idCoordinadorArea',
        'idAsistenteAreaT1',
        'idAsistenteAreaT2',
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

    public function institucion()
    {
        return $this->belongsTo(Institucion::class, 'idInstitucion', 'idInstitucion');
    }

    public function coordinadorArea()
    {
        return $this->belongsTo(Personal::class, 'idCoordinadorArea', 'idPersonal');
    }

    public function asistenteAreaT1()
    {
        return $this->belongsTo(Personal::class, 'idAsistenteAreaT1', 'idPersonal');
    }

    public function asistenteAreaT2()
    {
        return $this->belongsTo(Personal::class, 'idAsistenteAreaT2', 'idPersonal');
    }

    public function salas()
    {
        return $this->hasMany(Sala::class, 'idProgramaEstudio', 'idProgramaEstudio');
    }

    public function inventarios()
    {
        return $this->hasMany(Inventario::class, 'idProgramaEstudio', 'idProgramaEstudio');
    }

    public function usuarioProgramaEstudios()
    {
        return $this->hasMany(Usuario_Programaestudio::class, 'idProgramaEstudio', 'idProgramaEstudio');
    }

    // Conveniencia: usuarios con acceso a esta carrera, vía la tabla pivote
    public function usuarios()
    {
        return $this->belongsToMany(
            Usuario::class,
            'usuario_programaestudios',
            'idProgramaEstudio',
            'idUsuario',
            'idProgramaEstudio',
            'idUsuario'
        )->withPivot('acceso')->withTimestamps(false);
    }
}
