<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustodiaBien extends Model
{
    protected $table = 'custodias_bien';
    protected $primaryKey = 'idCustodiaBien';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['vigente' => 'boolean', 'fechaInicio' => 'datetime', 'fechaFin' => 'datetime', 'fechaRegistro' => 'datetime'];

    public function bien() { return $this->belongsTo(Bien::class, 'idBien', 'idBien'); }
    public function personal() { return $this->belongsTo(Personal::class, 'idPersonal', 'idPersonal'); }
}
