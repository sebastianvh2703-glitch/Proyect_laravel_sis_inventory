<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrestamoBien extends Model
{
    protected $table = 'prestamos_bien';
    protected $primaryKey = 'idPrestamoBien';
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['fechaPrestamo' => 'datetime', 'fechaPrevistaRetorno' => 'date', 'fechaRegistro' => 'datetime'];

    public function detalles() { return $this->hasMany(PrestamoBienDetalle::class, 'idPrestamoBien', 'idPrestamoBien'); }
    public function extensiones() { return $this->hasMany(ExtensionPrestamoBien::class, 'idPrestamoBien', 'idPrestamoBien'); }
    public function destinatarioPersonal() { return $this->belongsTo(Personal::class, 'idPersonalDestinatario', 'idPersonal'); }
}
