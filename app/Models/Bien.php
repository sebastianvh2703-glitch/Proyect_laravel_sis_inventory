<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Bien extends Model
{
    protected $fillable = [
        'idSala',
        'idGrupo',
        'idTipo',
        'idEstado',
        'idMarca',
        'idModelo',
        'cbi',
        'descripcion',
        'serieMedida',
        'otrasEspecificaciones',
        'st_registro',
        'idUsuarioCrea',
        'fechaCrea',
        'pcTerminalCrea',
        'idUsuarioModifica',
        'fechaModifica',
        'pcTerminalModifica',
    ];
}
