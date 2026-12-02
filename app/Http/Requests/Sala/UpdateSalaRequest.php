<?php

namespace App\Http\Requests\Sala;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSalaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', Rule::exists('salas', 'idSala')->where('st_registro', true)],
            'idProgramaEstudio' => ['nullable', 'integer', Rule::exists('programa_estudios', 'idProgramaEstudio')->where('st_registro', true)],
            'idDependencia' => ['nullable', 'integer', Rule::exists('dependencias', 'idDependencia')->where('st_registro', true)],
            'nombre' => ['required', 'string', 'max:60'],
            'ubicacion' => ['nullable', 'string', 'max:150'],
            'observacion' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'idProgramaEstudio.integer' => 'El programa es inválido.',
            'idProgramaEstudio.exists' => 'El programa seleccionado no existe.',
            'nombre.required' => 'El nombre de la sala es obligatorio.',
            'nombre.string' => 'El nombre de la sala debe ser texto.',
            'nombre.max' => 'El nombre de la sala no puede superar 60 caracteres.',
            'ubicacion.string' => 'La ubicación debe ser texto.',
            'ubicacion.max' => 'La ubicación no puede superar 150 caracteres.',
            'observacion.string' => 'La observación debe ser texto.',
            'observacion.max' => 'La observación no puede superar 200 caracteres.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->filled('idProgramaEstudio') && $this->filled('idDependencia')) {
                $validator->errors()->add('idDependencia', 'Una sala solo puede pertenecer a un programa o a una dependencia.');
            }
        });
    }
}
