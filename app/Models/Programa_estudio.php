<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Programa_estudio extends Model
{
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
}
