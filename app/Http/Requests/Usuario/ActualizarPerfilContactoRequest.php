<?php

namespace App\Http\Requests\Usuario;

use App\Models\Usuario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ActualizarPerfilContactoRequest extends FormRequest
{
    private ?int $idPersonalSesion = null;

    protected function prepareForValidation(): void
    {
        $normalizados = [];

        foreach (['email', 'telefono'] as $campo) {
            $valor = $this->input($campo);
            if (is_string($valor)) {
                $valor = trim($valor);
                $normalizados[$campo] = $valor === '' ? null : $valor;
            }
        }

        if ($normalizados !== []) {
            $this->merge($normalizados);
        }
    }

    public function authorize(): bool
    {
        $usuario = Usuario::with(['personal', 'rol'])->find((int) session('idUsuario', 0));

        if (!$usuario || !$usuario->cuentaHabilitada() || !$usuario->personal) {
            return false;
        }

        $this->idPersonalSesion = (int) $usuario->personal->idPersonal;

        return true;
    }

    public function rules(): array
    {
        return [
            'email' => [
                'sometimes',
                'nullable',
                'email',
                'max:100',
                Rule::unique('personales', 'email')->ignore($this->idPersonalSesion, 'idPersonal'),
            ],
            'telefono' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator): void {
            $entrada = $this->all();
            if (!array_key_exists('email', $entrada) && !array_key_exists('telefono', $entrada)) {
                $validator->errors()->add('perfil', 'Indica al menos un dato de contacto para actualizar.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'email.email' => 'El correo electrónico no tiene un formato válido.',
            'email.max' => 'El correo electrónico no puede superar 100 caracteres.',
            'email.unique' => 'Este correo electrónico ya está registrado.',
            'telefono.string' => 'El teléfono debe ser texto.',
            'telefono.max' => 'El teléfono no puede superar 20 caracteres.',
        ];
    }
}
