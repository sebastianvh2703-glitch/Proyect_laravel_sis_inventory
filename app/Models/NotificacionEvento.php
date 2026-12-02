<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificacionEvento extends Model
{
    protected $table = 'notificacion_eventos';
    protected $primaryKey = 'idNotificacionEvento';

    protected $fillable = [
        'tipo', 'claveUnica', 'titulo', 'descripcion', 'tipoObjetivo', 'idObjetivo', 'contexto', 'fechaEvento',
    ];

    protected $casts = [
        'contexto' => 'array',
        'fechaEvento' => 'datetime',
    ];

    public function entregas()
    {
        return $this->hasMany(NotificacionEntrega::class, 'idNotificacionEvento', 'idNotificacionEvento');
    }
}
