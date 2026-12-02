<?php

namespace App\Http\Requests\Dependencia;

use App\Models\Dependencia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDependenciaRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $dependencia = Dependencia::query()->find((int) $this->input('idDependencia'));
        return [
            'idDependencia' => ['required', 'integer', Rule::exists('dependencias', 'idDependencia')],
            'nombre' => ['required', 'string', 'max:120', Rule::unique('dependencias', 'nombre')->ignore($dependencia?->idDependencia, 'idDependencia')],
            'descripcion' => ['nullable', 'string', 'max:250'],
        ];
    }
}
