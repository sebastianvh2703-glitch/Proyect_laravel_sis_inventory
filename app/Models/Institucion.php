<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Institucion extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'instituciones';
    protected $primaryKey = 'idInstitucion';
    public $timestamps = false;

    protected $fillable = [
        'ruc',
        'nombre',
        'fundadoEn',
        'direccion',
        'sitioWeb',
        'telefono',
        'email',
        'director',
        'mision',
        'vision',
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

    // Relaciones
    public function programaEstudios()
    {
        return $this->hasMany(Programa_Estudio::class, 'idInstitucion', 'idInstitucion');
    }
}
