<?php

namespace App\Http\Requests\Personal;

use App\Helpers\Permisos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Models\Usuario;

class UpdatePersonalRequest extends FormRequest
{
    use ValidaDocumentoPersonal;

    public function authorize(): bool
    {
        $usuario = Usuario::with(['rol', 'personal'])->find((int) session('idUsuario'));

        return $usuario !== null
            && $usuario->cuentaHabilitada()
            && Permisos::normalizarRol((string) $usuario->rol->nombreRol) === 'ADMINISTRADOR';
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'integer'],
            'apellido' => ['required', 'string', 'max:60'],
            'nombre' => ['required', 'string', 'max:60'],
            ...$this->reglasDocumento(is_numeric($this->input('id')) ? (int) $this->input('id') : null),
            'email' => [
                'nullable',
                'email',
                'max:100',
                Rule::unique('personales', 'email')->ignore(is_numeric($this->input('id')) ? (int) $this->input('id') : 0, 'idPersonal'),
            ],
            'telefono' => ['nullable', 'string', 'max:20'],
            'direccion' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'id.required' => 'No se identificó el personal que se actualizará.',
            ...$this->mensajesDocumento(),
            'email.email' => 'El email no tiene un formato válido.',
            'email.max' => 'El email no puede superar 100 caracteres.',
            'email.unique' => 'Este email ya está registrado.',
        ];
    }
}
