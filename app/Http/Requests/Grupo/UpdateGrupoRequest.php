<?php

namespace App\Http\Requests\Grupo;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateGrupoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', Rule::exists('grupos', 'idGrupo')->where('st_registro', true)],
            'idSala' => ['nullable', 'integer', Rule::exists('salas', 'idSala')->where('st_registro', true)],
            'nombre' => ['required', 'string', 'max:60'],
            'observacion' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'idSala.integer' => 'La sala es inválida.',
            'idSala.exists' => 'La sala seleccionada no existe.',
            'nombre.required' => 'El nombre del grupo es obligatorio.',
            'nombre.string' => 'El nombre del grupo debe ser texto.',
            'nombre.max' => 'El nombre del grupo no puede superar 60 caracteres.',
            'observacion.string' => 'La observación debe ser texto.',
            'observacion.max' => 'La observación no puede superar 200 caracteres.',
        ];
    }
}
