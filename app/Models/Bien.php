<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Bien extends Model
{
    protected $fillable = [
        'idSala',
        'idGrupo',
        'cbi',
        'idTipo',
        'descripcion',
        'idMarca',
        'idModelo',
        'serieMedida',
        'idEstado',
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
