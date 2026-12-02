<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EstadoOperativoBien extends Model
{
    protected $table = 'estados_operativos_bien';
    protected $primaryKey = 'idEstadoOperativo';
    public $timestamps = false;
    protected $guarded = [];
}
