<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidatorInstance;

/**
 * Reglas compartidas para alta, edición y consultas de identidad.
 */
final class ReglasDocumentoPersonal
{
    public static function normalizar(mixed $tipo, mixed $numero): array
    {
        return [
            'idTipoDocumento' => $tipo === null || (is_scalar($tipo) && trim((string) $tipo) === '')
                ? null
                : (is_scalar($tipo) ? trim((string) $tipo) : $tipo),
            'numeroDocumento' => $numero === null || (is_scalar($numero) && trim((string) $numero) === '')
                ? null
                : (is_scalar($numero) ? mb_strtoupper(trim((string) $numero)) : $numero),
        ];
    }

    public static function reglas(
        ?int $idPersonal = null,
        bool $obligatorio = false,
        mixed $entradaTipo = null
    ): array
    {
        $idTipo = is_scalar($entradaTipo) && ctype_digit(trim((string) $entradaTipo))
            ? (int) $entradaTipo
            : 0;

        $reglaUnica = Rule::unique('documentos_personal', 'numeroDocumento')
            ->where(fn ($query) => $query->where('idTipoDocumento', $idTipo));

        if ($idPersonal !== null) {
            $reglaUnica->ignore($idPersonal, 'idPersonal');
        }

        return [
            'idTipoDocumento' => [
                $obligatorio ? 'required' : 'nullable',
                'integer',
                'required_with:numeroDocumento',
                Rule::exists('tipos_documento', 'idTipoDocumento')->where(fn ($query) => $query
                    ->whereIn('codigo', ['DNI', 'CE', 'PASAPORTE'])
                    ->where('st_registro', true)),
            ],
            'numeroDocumento' => [
                $obligatorio ? 'required' : 'nullable',
                'string',
                'max:30',
                'regex:/^[A-Z0-9][A-Z0-9.\\/-]{0,29}$/',
                'required_with:idTipoDocumento',
                $reglaUnica,
            ],
        ];
    }

    public static function mensajes(): array
    {
        return [
            'idTipoDocumento.required' => 'Seleccione un tipo de documento permitido y activo.',
            'idTipoDocumento.required_with' => 'Seleccione el tipo del documento ingresado.',
            'idTipoDocumento.exists' => 'Seleccione un tipo de documento permitido y activo.',
            'numeroDocumento.required' => 'Ingrese el número del documento seleccionado.',
            'numeroDocumento.required_with' => 'Ingrese el número del documento seleccionado.',
            'numeroDocumento.regex' => 'El número debe contener letras o números y solo puede incluir punto, guion o barra.',
            'numeroDocumento.unique' => 'Este documento ya está registrado, incluso si pertenece a un registro inactivo.',
        ];
    }

    public static function validarParaConsulta(
        mixed $idTipoDocumento,
        mixed $numeroDocumento,
        ?int $idPersonal = null
    ): array
    {
        $datos = self::normalizar($idTipoDocumento, $numeroDocumento);
        $validador = Validator::make(
            $datos,
            self::reglas(
                idPersonal: $idPersonal,
                obligatorio: true,
                entradaTipo: $datos['idTipoDocumento']
            ),
            self::mensajes()
        );
        $validador->after(static fn (ValidatorInstance $validator) => self::validarFormatoDniParaDatos($validator, $datos));

        return $validador->validate();
    }

    public static function validarFormatoDniParaDatos(ValidatorInstance $validator, array $datos): void
    {
        $idTipo = $datos['idTipoDocumento'] ?? null;
        $numero = $datos['numeroDocumento'] ?? null;

        if (!is_scalar($idTipo) || !ctype_digit(trim((string) $idTipo)) || !is_scalar($numero) || trim((string) $numero) === '') {
            return;
        }

        self::agregarErrorDni($validator, (int) $idTipo, (string) $numero);
    }

    private static function agregarErrorDni(ValidatorInstance $validator, int $idTipo, string $numero): void
    {
        $codigo = \Illuminate\Support\Facades\DB::table('tipos_documento')
            ->where('idTipoDocumento', $idTipo)
            ->where('st_registro', true)
            ->value('codigo');

        if ($codigo === 'DNI' && !preg_match('/^[0-9]{8}$/D', $numero)) {
            $validator->errors()->add('numeroDocumento', 'El DNI debe contener exactamente 8 dígitos.');
        }
    }
}
