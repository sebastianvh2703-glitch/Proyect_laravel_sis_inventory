<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrestamoBienDetalle extends Model
{
    protected $table = 'prestamo_bien_detalles';
    protected $primaryKey = 'idPrestamoBienDetalle';
    public $timestamps = false;
    protected $guarded = [];

    public function prestamo() { return $this->belongsTo(PrestamoBien::class, 'idPrestamoBien', 'idPrestamoBien'); }
    public function bien() { return $this->belongsTo(Bien::class, 'idBien', 'idBien'); }
    public function devolucion() { return $this->hasOne(DevolucionPrestamoBien::class, 'idPrestamoBienDetalle', 'idPrestamoBienDetalle'); }
}
