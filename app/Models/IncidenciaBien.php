<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IncidenciaBien extends Model
{
    protected $table = 'incidencias_bien';
    protected $primaryKey = 'idIncidenciaBien';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['fechaRegistro' => 'datetime', 'fechaConfirmacion' => 'datetime', 'created_at' => 'datetime'];

    public function bien() { return $this->belongsTo(Bien::class, 'idBien', 'idBien'); }
}
