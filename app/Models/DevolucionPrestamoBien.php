<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DevolucionPrestamoBien extends Model
{
    protected $table = 'devoluciones_prestamo_bien';
    protected $primaryKey = 'idDevolucionPrestamoBien';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['fechaDevolucion' => 'datetime', 'requiereRevision' => 'boolean'];
}
