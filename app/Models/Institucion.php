<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Institucion extends Model
{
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
}
