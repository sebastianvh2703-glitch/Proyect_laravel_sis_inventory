<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Model;

/**
 * @mixin Model
 */
trait Auditable
{
    protected static function bootAuditable(): void
    {
        static::creating(function (Model $model): void {
            $model->setAuditableCreateValues();
        });

        static::updating(function (Model $model): void {
            $model->setAuditableUpdateValues();
        });
    }

    protected function setAuditableCreateValues(): void
    {
        if ($this->isFillable('idUsuarioCrea')) {
            $this->attributes['idUsuarioCrea'] = session('idUsuario', $this->attributes['idUsuarioCrea'] ?? null);
        }

        if ($this->isFillable('fechaCrea')) {
            $this->attributes['fechaCrea'] = now();
        }

        if ($this->isFillable('pcTerminalCrea')) {
            $this->attributes['pcTerminalCrea'] = request()->ip() ?: '127.0.0.1';
        }
    }

    protected function setAuditableUpdateValues(): void
    {
        if ($this->isFillable('idUsuarioModifica')) {
            $this->attributes['idUsuarioModifica'] = session('idUsuario', $this->attributes['idUsuarioModifica'] ?? null);
        }

        if ($this->isFillable('fechaModifica')) {
            $this->attributes['fechaModifica'] = now();
        }

        if ($this->isFillable('pcTerminalModifica')) {
            $this->attributes['pcTerminalModifica'] = request()->ip() ?: '127.0.0.1';
        }
    }
}
