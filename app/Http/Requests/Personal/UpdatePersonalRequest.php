<?php

namespace App\Http\Requests\Personal;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePersonalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'apellido' => ['required', 'string', 'max:60'],
            'nombre' => ['required', 'string', 'max:60'],
            'dni' => ['required', 'string', 'regex:/^[0-9]{8}$/', Rule::unique('personales', 'dni')->ignore($this->input('id'), 'idPersonal')],
            'email' => ['nullable', 'email', 'max:100', Rule::unique('personales', 'email')->ignore($this->input('id'), 'idPersonal')],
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
            'dni.required' => 'El DNI es obligatorio.',
            'dni.string' => 'El DNI debe ser texto.',
            'dni.regex' => 'El DNI debe contener exactamente 8 dígitos.',
            'dni.unique' => 'Este DNI ya está registrado.',
            'email.email' => 'El email no tiene un formato válido.',
            'email.max' => 'El email no puede superar 100 caracteres.',
            'email.unique' => 'Este email ya está registrado.',
            'telefono.max' => 'El teléfono no puede superar 20 caracteres.',
            'direccion.max' => 'La dirección no puede superar 100 caracteres.',
        ];
    }
}
