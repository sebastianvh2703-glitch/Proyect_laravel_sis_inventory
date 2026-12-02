<?php

namespace Database\Seeders;

use App\Models\Bien;
use App\Models\Estado;
use App\Models\Grupo;
use App\Models\Institucion;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Sala;
use App\Models\Tipo;
use App\Models\Usuario;
use App\Models\Usuario_Programaestudio;
use Illuminate\Database\Seeder;

class CatalogosSeeder extends Seeder
{
    public function run(): void
    {
        $estadoBueno = $this->registrarEstados();

        $institucion = Institucion::firstOrCreate(
            ['ruc' => '20123456789'],
            [
                'nombre' => 'Institución Principal',
                'direccion' => 'Av. Universitaria 123',
                'telefono' => '056-123456',
                'email' => 'info@institucion.edu.pe',
                'pcTerminalCrea' => 'SEEDER',
                'st_registro' => true,
            ]
        );

        $coordinador = $this->buscarOCrearPersonal('Coordinador', 'Área', 'coordinador@institucion.edu.pe');
        $asistente = $this->buscarOCrearPersonal('Asistente', 'Área', 'asistente@institucion.edu.pe');

        $programas = [
            'Ingeniería de Sistemas' => 'Programa académico principal.',
            'Enfermería' => 'Programa de salud y atención.',
        ];

        foreach ($programas as $nombre => $descripcion) {
            $programa = Programa_Estudio::firstOrCreate(
                ['idInstitucion' => $institucion->idInstitucion, 'nombre' => $nombre],
                [
                    'descripcion' => $descripcion,
                    'idCoordinadorArea' => $coordinador->idPersonal,
                    'idAsistenteAreaT1' => $asistente->idPersonal,
                    'pcTerminalCrea' => 'SEEDER',
                    'st_registro' => true,
                ]
            );

            $sala = Sala::firstOrCreate(
                ['idProgramaEstudio' => $programa->idProgramaEstudio, 'nombre' => 'Laboratorio ' . str($nombre)->limit(3, '')->upper()],
                [
                    'ubicacion' => 'Piso 1',
                    'pcTerminalCrea' => 'SEEDER',
                    'st_registro' => true,
                ]
            );

            $grupo = Grupo::firstOrCreate(
                ['idSala' => $sala->idSala, 'nombre' => 'Grupo A'],
                [
                    'observacion' => 'Grupo base para bienes del laboratorio.',
                    'pcTerminalCrea' => 'SEEDER',
                    'st_registro' => true,
                ]
            );

            $tipo = Tipo::firstOrCreate(
                ['nombre' => 'Computadora'],
                ['pcTerminalCrea' => 'SEEDER', 'st_registro' => true]
            );

            $marca = Marca::firstOrCreate(
                ['nombre' => 'Dell'],
                ['pcTerminalCrea' => 'SEEDER', 'st_registro' => true]
            );

            $modelo = Modelo::firstOrCreate(
                ['idMarca' => $marca->idMarca, 'nombre' => 'OptiPlex 7080'],
                ['pcTerminalCrea' => 'SEEDER', 'st_registro' => true]
            );

            Bien::firstOrCreate(
                ['cbi' => sprintf('CBI-%s-01', $programa->idProgramaEstudio)],
                [
                    'idSala' => $sala->idSala,
                    'idGrupo' => $grupo->idGrupo,
                    'idTipo' => $tipo->idTipo,
                    'idEstado' => $estadoBueno->idEstado,
                    'idMarca' => $marca->idMarca,
                    'idModelo' => $modelo->idModelo,
                    'descripcion' => 'Equipo de laboratorio ' . $nombre,
                    'serieMedida' => 'SN-' . $programa->idProgramaEstudio,
                    'otrasEspecificaciones' => 'Intel i7, 16GB RAM',
                    'pcTerminalCrea' => 'SEEDER',
                    'st_registro' => true,
                ]
            );

            $admin = Usuario::where('nickname', 'admin')->first();
            if ($admin) {
                Usuario_Programaestudio::firstOrCreate(
                    [
                        'idUsuario' => $admin->idUsuario,
                        'idProgramaEstudio' => $programa->idProgramaEstudio,
                    ],
                    [
                        'acceso' => true,
                        'pcTerminalCrea' => 'SEEDER',
                    ]
                );
            }
        }
    }

    protected function registrarEstados(): Estado
    {
        foreach (['NUEVO', 'BUENO', 'REGULAR', 'MALO'] as $nombre) {
            Estado::firstOrCreate(
                ['nombre' => $nombre],
                ['pcTerminalCrea' => 'SEEDER', 'st_registro' => true]
            );
        }

        return Estado::where('nombre', 'BUENO')->firstOrFail();
    }

    private function buscarOCrearPersonal(string $apellido, string $nombre, string $email): Personal
    {
        $coincidencias = Personal::withTrashed()
            ->where('apellido', $apellido)
            ->where('nombre', $nombre)
            ->get();

        if ($coincidencias->count() > 1) {
            throw new \RuntimeException("Hay más de un Personal {$nombre} {$apellido}; se requiere revisión manual.");
        }

        if ($coincidencias->isNotEmpty()) {
            $personal = $coincidencias->first();
            if ($personal->trashed()) {
                throw new \RuntimeException("El Personal {$nombre} {$apellido} está eliminado; no se creó otro registro.");
            }

            return $personal;
        }

        return Personal::create([
            'apellido' => $apellido,
            'nombre' => $nombre,
            'email' => $email,
            'st_registro' => true,
            'pcTerminalCrea' => 'SEEDER',
        ]);
    }
}
