<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificacionEntrega extends Model
{
    protected $table = 'notificacion_entregas';
    protected $primaryKey = 'idNotificacionEntrega';

    protected $fillable = ['idNotificacionEvento', 'idUsuario', 'leidaEn', 'archivadaEn'];

    protected $casts = ['leidaEn' => 'datetime', 'archivadaEn' => 'datetime'];

    public function evento()
    {
        return $this->belongsTo(NotificacionEvento::class, 'idNotificacionEvento', 'idNotificacionEvento');
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'idUsuario', 'idUsuario');
    }
}
