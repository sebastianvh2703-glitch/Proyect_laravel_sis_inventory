<?php

namespace App\Http\Requests\Dependencia;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDependenciaRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:120', Rule::unique('dependencias', 'nombre')],
            'descripcion' => ['nullable', 'string', 'max:250'],
        ];
    }
}
