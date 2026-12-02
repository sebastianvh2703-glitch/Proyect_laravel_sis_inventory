<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MovimientoBienDetalleGrupoSnapshot extends Model
{
    protected $table = 'movimiento_bien_detalle_grupos';
    protected $primaryKey = 'idMovimientoBienDetalleGrupo';
    public $timestamps = false;
    protected $guarded = [];

    public function detalle()
    {
        return $this->belongsTo(MovimientoBienDetalle::class, 'idMovimientoBienDetalle', 'idMovimientoBienDetalle');
    }

    public function grupo()
    {
        return $this->belongsTo(Grupo::class, 'idGrupo', 'idGrupo')->withTrashed();
    }
}
