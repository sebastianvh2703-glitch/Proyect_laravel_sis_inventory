<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Personal extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'personales';
    protected $primaryKey = 'idPersonal';
    public $timestamps = false;

    protected $fillable = [
        'apellido',
        'nombre',
        'dni',
        'email',
        'telefono',
        'direccion',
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

    public function usuario()
    {
        return $this->hasOne(Usuario::class, 'idPersonal', 'idPersonal'); // 1:1 por el unique()
    }

    public function programasComoCoordinador()
    {
        return $this->hasMany(Programa_Estudio::class, 'idCoordinadorArea', 'idPersonal');
    }

    public function programasComoAsistenteT1()
    {
        return $this->hasMany(Programa_Estudio::class, 'idAsistenteAreaT1', 'idPersonal');
    }

    public function programasComoAsistenteT2()
    {
        return $this->hasMany(Programa_Estudio::class, 'idAsistenteAreaT2', 'idPersonal');
    }

    public function inventariosComoCoordinador()
    {
        return $this->hasMany(Inventario::class, 'idCoordinadorArea', 'idPersonal');
    }

    public function inventariosComoAsistenteT1()
    {
        return $this->hasMany(Inventario::class, 'idAsistenteAreaT1', 'idPersonal');
    }

    public function inventariosComoAsistenteT2()
    {
        return $this->hasMany(Inventario::class, 'idAsistenteAreaT2', 'idPersonal');
    }
}
