<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ReferenciaHistoricaBien extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'referencias_historicas_bien';
    protected $primaryKey = 'idReferenciaHistoricaBien';
    public $timestamps = false;

    protected $fillable = [
        'idBien',
        'anioReferencia',
        'valorOriginal',
        'hojaOrigen',
        'filaOrigen',
        'idUsuarioCrea',
        'fechaCrea',
        'pcTerminalCrea',
        'idUsuarioModifica',
        'fechaModifica',
        'pcTerminalModifica',
    ];

    protected $casts = [
        'anioReferencia' => 'integer',
        'filaOrigen' => 'integer',
        'fechaCrea' => 'datetime',
        'fechaModifica' => 'datetime',
    ];

    public function bien()
    {
        return $this->belongsTo(Bien::class, 'idBien', 'idBien');
    }
}
