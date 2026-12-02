<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HistorialAdscripcionSala extends Model
{
    protected $table = 'historial_adscripciones_sala';
    protected $primaryKey = 'idAdscripcionSala';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['fechaInicio' => 'datetime', 'fechaFin' => 'datetime', 'fechaRegistro' => 'datetime'];
}
