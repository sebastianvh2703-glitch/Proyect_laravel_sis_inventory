<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Institucion extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'instituciones';
    protected $primaryKey = 'idInstitucion';
    public $timestamps = false;

    protected $fillable = [
        'ruc',
        'nombre',
        'fundadoEn',
        'direccion',
        'sitioWeb',
        'telefono',
        'email',
        'director',
        'st_registro',
        'idUsuarioCrea',
        'fechaCrea',
        'pcTerminalCrea',
        'idUsuarioModifica',
        'fechaModifica',
        'pcTerminalModifica',
    ];
    
    protected $casts = [
        'st_registro' => 'boolean',
        'fechaCrea' => 'datetime',
        'fechaModifica' => 'datetime',
    ];

    /**
     * Institución que se usa por defecto para un usuario: la que eligió (si sigue activa)
     * o, si solo existe una activa, esa. Devuelve null cuando no hay una opción clara.
     */
    public static function predeterminadaDelUsuario(?int $idUsuario): ?self
    {
        $activas = static::query()->where('st_registro', true);

        if ($idUsuario) {
            $elegida = (int) Usuario::query()->whereKey($idUsuario)->value('idInstitucionPredeterminada');
            if ($elegida > 0) {
                $institucion = (clone $activas)->whereKey($elegida)->first();
                if ($institucion) {
                    return $institucion;
                }
            }
        }

        $unica = (clone $activas)->orderBy('idInstitucion')->limit(2)->get();

        return $unica->count() === 1 ? $unica->first() : null;
    }

    // Relaciones
    public function programaEstudios()
    {
        return $this->hasMany(Programa_Estudio::class, 'idInstitucion', 'idInstitucion');
    }
}
