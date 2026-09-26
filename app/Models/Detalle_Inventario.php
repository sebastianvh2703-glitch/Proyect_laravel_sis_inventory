<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Detalle_Inventario extends Model
{
    protected $fillable = [
        'idInventario',
        'idBien',
        'idGrupo',
        'nombreGrupo',
        'idTipo',
        'nombreTipo',
        'cbi',
        'nroDRELM',
        'descripcion',
        'idMarca',
        'nombreMarca',
        'idModelo',
        'nombreModelo',
        'serieMedida',
        'idEstado',
        'nombreEstado',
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
