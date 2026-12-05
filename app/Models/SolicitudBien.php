<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SolicitudBien extends Model
{
    protected $table = 'solicitudes_bien';
    protected $primaryKey = 'idSolicitud';
    protected $guarded = ['idSolicitud'];
    protected $casts = ['fechaRetorno' => 'date', 'fechaResolucion' => 'datetime'];
}
