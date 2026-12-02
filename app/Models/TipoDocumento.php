<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TipoDocumento extends Model
{
    protected $table = 'tipos_documento';
    protected $primaryKey = 'idTipoDocumento';
    public $timestamps = false;

    protected $fillable = ['codigo', 'nombre', 'st_registro'];

    protected $casts = ['st_registro' => 'boolean'];

    public function documentos()
    {
        return $this->hasMany(DocumentoPersonal::class, 'idTipoDocumento', 'idTipoDocumento');
    }
}
