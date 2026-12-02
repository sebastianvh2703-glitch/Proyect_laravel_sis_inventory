<?php

namespace App\Http\Requests\Personal;

use Illuminate\Foundation\Http\FormRequest;

class StorePersonalRequest extends FormRequest
{
    use ValidaDocumentoPersonal;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'apellido' => ['required', 'string', 'max:60'],
            'nombre' => ['required', 'string', 'max:60'],
            ...$this->reglasDocumento(),
            'email' => ['nullable', 'email', 'max:100', 'unique:personales,email'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'direccion' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'apellido.required' => 'El apellido es obligatorio.',
            'apellido.string' => 'El apellido debe ser texto.',
            'apellido.max' => 'El apellido no puede superar 60 caracteres.',
            'nombre.required' => 'El nombre es obligatorio.',
            'nombre.string' => 'El nombre debe ser texto.',
            'nombre.max' => 'El nombre no puede superar 60 caracteres.',
            ...$this->mensajesDocumento(),
            'email.email' => 'El email no tiene un formato válido.',
            'email.max' => 'El email no puede superar 100 caracteres.',
            'email.unique' => 'Este email ya está registrado.',
            'telefono.max' => 'El teléfono no puede superar 20 caracteres.',
            'direccion.max' => 'La dirección no puede superar 100 caracteres.',
        ];
    }
}
