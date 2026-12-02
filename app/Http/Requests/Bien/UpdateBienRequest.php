<?php

namespace App\Http\Requests\Bien;

use App\Models\Bien;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBienRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $cbi = $this->input('cbi');
        if (is_string($cbi) && (trim($cbi) === '' || mb_strtoupper(trim($cbi)) === 'S/N')) {
            $this->merge(['cbi' => null]);
        }
        $codigoPatrimonial = $this->input('codigoPatrimonial');
        if (is_string($codigoPatrimonial) && (trim($codigoPatrimonial) === '' || mb_strtoupper(trim($codigoPatrimonial)) === 'S/N')) {
            $this->merge(['codigoPatrimonial' => null]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idSala' => $this->reglasRelacionSalaGrupo('idSala', 'salas', 'idSala'),
            'idGrupo' => $this->reglasRelacionSalaGrupo('idGrupo', 'grupos', 'idGrupo'),
            'idGrupos' => ['sometimes', 'array'],
            'idGrupos.*' => ['required', 'integer', 'distinct', Rule::exists('grupos', 'idGrupo')],
            'idTipo' => $this->reglasCatalogo('idTipo', 'tipos', 'idTipo'),
            'idEstado' => $this->reglasCatalogo('idEstado', 'estados', 'idEstado'),
            'idMarca' => $this->reglasCatalogo('idMarca', 'marcas', 'idMarca', false),
            'idModelo' => $this->reglasCatalogo('idModelo', 'modelos', 'idModelo', false),
            'cbi' => ['nullable', 'string', 'max:20', Rule::unique('bienes', 'cbi')->ignore($this->input('id'), 'idBien')],
            'codigoPatrimonial' => ['nullable', 'string', 'max:30'],
            'descripcion' => ['required', 'string', 'max:150'],
            'serieMedida' => ['nullable', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'max:60'],
            'otrasEspecificaciones' => ['nullable', 'string', 'max:250'],
        ];
    }

    private function reglasCatalogo(string $campo, string $tabla, string $columna, bool $obligatorio = true): array
    {
        $reglas = $obligatorio
            ? ['required', 'integer']
            : ['sometimes', 'nullable', 'integer'];

        $bien = Bien::query()->find((int) $this->input('id'));
        $valorEnviado = $this->input($campo);
        $relacionSinCambios = $bien
            && $valorEnviado !== null
            && $valorEnviado !== ''
            && (int) $valorEnviado === (int) $bien->{$campo};

        $existe = Rule::exists($tabla, $columna);

        if (!$relacionSinCambios) {
            $existe->where('st_registro', true)->whereNull('deleted_at');
        }

        $reglas[] = $existe;

        return $reglas;
    }

    private function reglasRelacionSalaGrupo(string $campo, string $tabla, string $columna): array
    {
        $reglas = ['nullable', 'integer'];
        $bien = Bien::query()->find((int) $this->input('id'));
        $valorEnviado = $this->input($campo);
        $relacionSinCambios = $bien
            && (($valorEnviado === null || $valorEnviado === '')
                ? $bien->{$campo} === null
                : (int) $valorEnviado === (int) $bien->{$campo});
        $existe = Rule::exists($tabla, $columna);

        if (!$relacionSinCambios) {
            $existe->where('st_registro', true)->whereNull('deleted_at');
        }

        $reglas[] = $existe;

        return $reglas;
    }

    public function messages(): array
    {
        return [
            'idTipo.required' => 'Debe seleccionar un tipo.',
            'idTipo.integer' => 'El tipo seleccionado es inválido.',
            'idTipo.exists' => 'El tipo seleccionado no existe.',
            'idEstado.required' => 'Debe seleccionar un estado.',
            'idEstado.integer' => 'El estado seleccionado es inválido.',
            'idEstado.exists' => 'El estado seleccionado no existe.',
            'idSala.integer' => 'La sala seleccionada es inválida.',
            'idSala.exists' => 'La sala seleccionada no existe.',
            'idGrupo.integer' => 'El grupo seleccionado es inválido.',
            'idGrupo.exists' => 'El grupo seleccionado no existe.',
            'idMarca.integer' => 'La marca seleccionada es inválida.',
            'idMarca.exists' => 'La marca seleccionada no existe.',
            'idModelo.integer' => 'El modelo seleccionado es inválido.',
            'idModelo.exists' => 'El modelo seleccionado no existe.',
            'cbi.string' => 'El CBI debe ser texto.',
            'cbi.max' => 'El CBI no puede superar 20 caracteres.',
            'cbi.unique' => 'Ese CBI ya está registrado.',
            'codigoPatrimonial.string' => 'El código patrimonial debe ser texto.',
            'codigoPatrimonial.max' => 'El código patrimonial no puede superar 30 caracteres.',
            'descripcion.required' => 'La descripción del bien es obligatoria.',
            'descripcion.string' => 'La descripción debe ser texto.',
            'descripcion.max' => 'La descripción no puede superar 150 caracteres.',
            'serieMedida.string' => 'La serie/medida debe ser texto.',
            'serieMedida.max' => 'La serie/medida no puede superar 100 caracteres.',
            'color.string' => 'El color debe ser texto.',
            'color.max' => 'El color no puede superar 60 caracteres.',
            'otrasEspecificaciones.string' => 'Las especificaciones deben ser texto.',
            'otrasEspecificaciones.max' => 'Las especificaciones no pueden superar 250 caracteres.',
        ];
    }
}
