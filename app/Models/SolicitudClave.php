<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SolicitudClave extends Model
{
    protected $table = 'solicitudes_clave';
    protected $primaryKey = 'idSolicitudClave';

    protected $fillable = ['idUsuario', 'estado', 'ip', 'idAtendio', 'fechaAtencion'];

    protected $casts = ['fechaAtencion' => 'datetime'];
}
