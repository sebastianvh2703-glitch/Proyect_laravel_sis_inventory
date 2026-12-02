<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentoPersonal extends Model
{
    protected $table = 'documentos_personal';
    protected $primaryKey = 'idDocumentoPersonal';
    public $timestamps = false;

    protected $fillable = ['idPersonal', 'idTipoDocumento', 'numeroDocumento'];

    public function personal()
    {
        return $this->belongsTo(Personal::class, 'idPersonal', 'idPersonal');
    }

    public function tipoDocumento()
    {
        return $this->belongsTo(TipoDocumento::class, 'idTipoDocumento', 'idTipoDocumento');
    }
}
