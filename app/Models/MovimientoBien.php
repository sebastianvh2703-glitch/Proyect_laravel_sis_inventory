<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MovimientoBien extends Model
{
    protected $table = 'movimientos_bien';
    protected $primaryKey = 'idMovimientoBien';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['fechaMovimiento' => 'datetime', 'fechaRegistro' => 'datetime'];

    public function detalles() { return $this->hasMany(MovimientoBienDetalle::class, 'idMovimientoBien', 'idMovimientoBien'); }
    public function relacionado() { return $this->belongsTo(self::class, 'idMovimientoRelacionado', 'idMovimientoBien'); }
}
