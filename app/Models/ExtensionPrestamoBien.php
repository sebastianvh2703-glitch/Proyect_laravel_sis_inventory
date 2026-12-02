<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExtensionPrestamoBien extends Model
{
    protected $table = 'extensiones_prestamo_bien';
    protected $primaryKey = 'idExtensionPrestamoBien';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['fechaAnterior' => 'date', 'fechaNueva' => 'date', 'fechaRegistro' => 'datetime'];
}
