<?php

namespace App\Http\Requests\Institucion;

use App\Helpers\Permisos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInstitucionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Permisos::esAdmin();
    }

    public function rules(): array
    {
        $idInstitucion = $this->input('id');

        return [
            'id' => ['required', 'integer', Rule::exists('instituciones', 'idInstitucion')],
            'ruc' => ['required', 'string', 'size:11', Rule::unique('instituciones', 'ruc')->ignore($idInstitucion, 'idInstitucion')],
            'nombre' => ['required', 'string', 'max:150', Rule::unique('instituciones', 'nombre')->ignore($idInstitucion, 'idInstitucion')],
            'fundadoEn' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'direccion' => ['nullable', 'string', 'max:150'],
            'sitioWeb' => ['nullable', 'string', 'max:150'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:100', Rule::unique('instituciones', 'email')->ignore($idInstitucion, 'idInstitucion')],
            'director' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function messages(): array
    {
        return [
            'id.required' => 'No se identificó la institución que se actualizará.',
            'id.integer' => 'La institución seleccionada no es válida.',
            'id.exists' => 'La institución seleccionada ya no existe.',
            'ruc.required' => 'El RUC es obligatorio.',
            'ruc.string' => 'El RUC debe ser texto.',
            'ruc.size' => 'El RUC debe tener 11 caracteres.',
            'ruc.unique' => 'Este RUC ya está registrado.',
            'nombre.required' => 'El nombre de la institución es obligatorio.',
            'nombre.string' => 'El nombre debe ser texto.',
            'nombre.max' => 'El nombre no puede superar 150 caracteres.',
            'nombre.unique' => 'Esta institución ya existe.',
            'fundadoEn.integer' => 'El año de fundación debe ser numérico.',
            'fundadoEn.min' => 'El año de fundación no es válido.',
            'fundadoEn.max' => 'El año de fundación no es válido.',
            'direccion.max' => 'La dirección no puede superar 150 caracteres.',
            'sitioWeb.max' => 'El sitio web no puede superar 150 caracteres.',
            'telefono.max' => 'El teléfono no puede superar 20 caracteres.',
            'email.email' => 'El email no tiene un formato válido.',
            'email.max' => 'El email no puede superar 100 caracteres.',
            'email.unique' => 'Este email ya está registrado.',
            'director.max' => 'El nombre del director no puede superar 150 caracteres.',
        ];
    }
}
