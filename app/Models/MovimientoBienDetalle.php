<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MovimientoBienDetalle extends Model
{
    protected $table = 'movimiento_bien_detalles';
    protected $primaryKey = 'idMovimientoBienDetalle';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['gruposSnapshotCompleto' => 'boolean'];

    public function movimiento() { return $this->belongsTo(MovimientoBien::class, 'idMovimientoBien', 'idMovimientoBien'); }
    public function bien() { return $this->belongsTo(Bien::class, 'idBien', 'idBien'); }
    public function gruposSnapshot() { return $this->hasMany(MovimientoBienDetalleGrupoSnapshot::class, 'idMovimientoBienDetalle', 'idMovimientoBienDetalle')->orderBy('lado')->orderBy('nombreGrupo'); }
}
