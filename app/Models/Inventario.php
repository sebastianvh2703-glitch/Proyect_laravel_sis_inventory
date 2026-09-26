<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Inventario extends Model
{
    protected $fillable = [
        'idProgramaEstudio',
        'idSala',
        'serie',
        'numero',
        'inventarioDRELM',
        'idCoordinadorArea',
        'idAsistenteAreaT1',
        'idAsistenteAreaT2',
        'fechaEntrega',
        'observacion',
        'st_inventario',
        'st_registro',
        'idUsuarioCrea',
        'fechaCrea',
        'pcTerminalCrea',
        'idUsuarioModifica',
        'fechaModifica',
        'pcTerminalModifica',
    ];
}
