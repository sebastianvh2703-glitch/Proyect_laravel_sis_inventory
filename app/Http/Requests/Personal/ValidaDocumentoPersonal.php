<?php

namespace App\Http\Requests\Personal;

use App\Services\ReglasDocumentoPersonal;
use Illuminate\Validation\Validator;

trait ValidaDocumentoPersonal
{
    protected function prepareForValidation(): void
    {
        $this->merge(ReglasDocumentoPersonal::normalizar(
            $this->input('idTipoDocumento'),
            $this->input('numeroDocumento')
        ));
    }

    protected function reglasDocumento(?int $idPersonal = null): array
    {
        return ReglasDocumentoPersonal::reglas(
            $idPersonal,
            entradaTipo: $this->input('idTipoDocumento')
        );
    }

    protected function mensajesDocumento(): array
    {
        return ReglasDocumentoPersonal::mensajes();
    }

    public function withValidator(Validator $validator): void
    {
        $datos = $this->all();
        $validator->after(static fn (Validator $validator) => ReglasDocumentoPersonal::validarFormatoDniParaDatos($validator, $datos));
    }
}
