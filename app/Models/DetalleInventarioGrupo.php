<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DetalleInventarioGrupo extends Model
{
    protected $table = 'detalle_inventario_grupos';
    protected $primaryKey = 'idDetalleInventarioGrupo';
    public $timestamps = false;

    protected $fillable = ['idInventarioDetalle', 'idGrupo', 'nombreGrupo'];

    public function detalleInventario()
    {
        return $this->belongsTo(Detalle_Inventario::class, 'idInventarioDetalle', 'idInventarioDetalle');
    }
}
