<?php

namespace Tests\Feature;

use App\Models\Estado;
use App\Models\Bien;
use App\Models\Grupo;
use App\Models\Institucion;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Programa_Estudio;
use App\Models\ReferenciaHistoricaBien;
use App\Models\Sala;
use App\Models\Tipo;
use App\Models\Usuario;
use App\Services\ImportadorBienesExcel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PDOException;
use Tests\TestCase;

class ImportacionBienesTest extends TestCase
{
    use RefreshDatabase;
    private array $archivosTemporales = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        foreach ($this->archivosTemporales as $ruta) {
            if (is_file($ruta)) {
                @unlink($ruta);
            }
        }
        parent::tearDown();
    }

    public function test_administrador_previsualiza_y_importa_bienes_y_referencias_sin_perder_texto(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        $grupo = Grupo::create(['idSala' => $sala->idSala, 'nombre' => 'Grupo importación']);
        $marca = Marca::create(['nombre' => 'Marca exacta']);
        $modelo = Modelo::create(['idMarca' => $marca->idMarca, 'nombre' => 'Modelo exacto']);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivo(['00001234']);
        $keys = (new ImportadorBienesExcel())->leer($archivo->getPathname(), ['MODULO I'])['filas'];

        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'archivo' => $archivo,
            'hojas' => ['MODULO I'],
        ])->assertRedirect(route('importacion-bienes.index'));
        $this->get('/modulo/importar-bienes')->assertOk()
            ->assertSee('"estadoExcel":"3"', false)
            ->assertSee('id="filtroSala"', false)
            ->assertSee('id="filtroMarca"', false)
            ->assertSee('id="filtroModelo"', false)
            ->assertSee('id="filtroEstadoExcel"', false)
            ->assertSee('id="seleccionarFiltradas"', false)
            ->assertSee('id="deshacerMasivo"', false);

        $fila = $keys[0];
        $token = session('importacion_bienes_preview.token');
        $payload = json_encode([
                $fila['key'] => [
                    'incluir' => true,
                    'confirmarObservaciones' => true,
                    'idSala' => $sala->idSala,
                    'idTipo' => $tipo->idTipo,
                    'idEstado' => $estado->idEstado,
                    'idGrupo' => $grupo->idGrupo,
                    'idMarca' => $marca->idMarca,
                    'idModelo' => $modelo->idModelo,
                    'valores' => [
                        'cbi' => '00001234',
                        'codigoPatrimonial' => 'S/C',
                        'descripcion' => 'Bien piloto de prueba',
                        'serieMedida' => 'S/N',
                        'color' => 'PLOMO',
                        'otrasEspecificaciones' => 'Detalle prueba',
                        'referencias' => [2025 => '000045', 2024 => 'S/C', 2023 => ''],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE);
        $respuestaImportacion = $this->post('/importacion-bienes/importar', [
            'token' => $token,
            'filas_json' => $payload,
        ])->assertRedirect(route('importacion-bienes.index'));
        $respuestaImportacion->assertSessionHas('importacion_bienes_resultado.creados', 1);

        $this->assertDatabaseHas('bienes', [
            'idSala' => $sala->idSala,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'idGrupo' => $grupo->idGrupo,
            'idMarca' => $marca->idMarca,
            'idModelo' => $modelo->idModelo,
            'cbi' => '00001234',
            'codigoPatrimonial' => 'S/C',
            'color' => 'PLOMO',
        ]);
        $this->get('/bien/listar')->assertOk()->assertJsonFragment([
            'cbi' => '00001234',
            'codigoPatrimonial' => 'S/C',
            'color' => 'PLOMO',
        ]);
        $bienId = DB::table('bienes')->where('cbi', '00001234')->value('idBien');
        $this->assertSame(['000045', 'S/C'], ReferenciaHistoricaBien::query()->where('idBien', $bienId)->orderBy('anioReferencia', 'desc')->pluck('valorOriginal')->all());
        $this->post('/importacion-bienes/importar', [
            'token' => $token,
            'filas_json' => $payload,
        ])->assertRedirect();
        $this->assertDatabaseCount('bienes', 1);
    }

    public function test_importa_filas_validas_y_clasifica_errores_exclusiones_observaciones_duplicados_y_revisiones(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        Bien::create([
            'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
            'cbi' => 'CBI-EXISTENTE', 'descripcion' => 'Bien previo', 'st_registro' => true,
        ]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivo(['CBI-EXISTENTE', 'CBI-INTERNO', 'CBI-INTERNO', '', 'CBI-ERROR', 'CBI-EXCLUIDO', 'CBI-VALIDO']);
        $filas = (new ImportadorBienesExcel())->leer($archivo->getPathname(), ['MODULO I'])['filas'];
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $payload = [];
        foreach ($filas as $i => $fila) {
            $payload[$fila['key']] = [
                'incluir' => $i !== 5, 'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => $fila['original']['cbi'], 'codigoPatrimonial' => '',
                    'descripcion' => $i === 4 ? '' : 'Descripción revisada ' . $i,
                    'serieMedida' => '', 'color' => '', 'otrasEspecificaciones' => '',
                    'referencias' => [2025 => $i === 6 ? '000045' : '', 2024 => $i === 6 ? 'S/C' : '', 2023 => ''],
                ],
            ];
        }

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect(route('importacion-bienes.index'))
            ->assertSessionHas('importacion_bienes_resultado.creados', 2)
            ->assertSessionHas('importacion_bienes_resultado.duplicados', 1)
            ->assertSessionHas('importacion_bienes_resultado.errores', 3)
            ->assertSessionHas('importacion_bienes_resultado.observaciones', 0)
            ->assertSessionHas('importacion_bienes_resultado.excluidos', 1);

        $this->assertDatabaseCount('bienes', 3);
        $this->assertDatabaseHas('bienes', ['cbi' => 'CBI-VALIDO']);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'CBI-INTERNO']);
        $this->assertDatabaseCount('referencias_historicas_bien', 2);
        $this->assertDatabaseHas('referencias_historicas_bien', ['valorOriginal' => '000045']);
        $this->assertDatabaseHas('referencias_historicas_bien', ['valorOriginal' => 'S/C']);
    }

    public function test_cbi_vacio_no_requiere_confirmacion_y_se_importa_como_null(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivo(['']);
        $fila = (new ImportadorBienesExcel())->leer($archivo->getPathname(), ['MODULO I'])['filas'][0];
        $this->post('/importacion-bienes/previsualizar', ['idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $entrada = [
            'incluir' => true, 'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
            'valores' => ['cbi' => '', 'codigoPatrimonial' => '', 'descripcion' => 'Bien sin identificadores', 'serieMedida' => '', 'color' => '', 'otrasEspecificaciones' => '', 'referencias' => []],
        ];
        $this->post('/importacion-bienes/importar', ['token' => $token, 'filas_json' => json_encode([$fila['key'] => $entrada])])
            ->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1)
            ->assertSessionHas('importacion_bienes_resultado.observaciones', 0);
        $this->assertDatabaseHas('bienes', ['cbi' => null, 'descripcion' => 'Bien sin identificadores']);
        $this->assertDatabaseHas('bienes', ['codigoPatrimonial' => null, 'descripcion' => 'Bien sin identificadores']);
    }

    public function test_exportacion_de_revision_muestra_lista_para_bien_sin_identificadores(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa exportar sin identificadores');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoBienesImportacion([
            ['numero' => '1', 'cbi' => 'S/N', 'codigoPatrimonial' => 'S/N', 'descripcion' => 'Mouse sin códigos', 'marca' => '', 'modelo' => '', 'serieMedida' => '', 'estado' => '3'],
        ]);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $fila = json_decode(Storage::disk('local')->get('importacion-bienes/previews/' . session('importacion_bienes_preview.token') . '.json'), true)['filas'][0];
        $payload = [$fila['key'] => [
            'incluir' => true, 'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
            'valores' => [
                'cbi' => 'S/N', 'codigoPatrimonial' => 'S/N', 'descripcion' => 'Mouse sin códigos', 'referencias' => [],
            ],
        ]];

        $respuesta = $this->post('/importacion-bienes/exportar', [
            'token' => session('importacion_bienes_preview.token'), 'exportar' => 'todo',
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertOk();
        $ruta = tempnam(sys_get_temp_dir(), 'inventra-exportar-sin-cbi-');
        $this->archivosTemporales[] = $ruta;
        file_put_contents($ruta, $respuesta->streamedContent());
        $libro = IOFactory::load($ruta);
        try {
            $hoja = $libro->getActiveSheet();
            $this->assertSame('Lista', $hoja->getCell('Y2')->getValue());
            $this->assertNull($hoja->getCell('Z2')->getValue());
            $this->assertSame('S/N', $hoja->getCell('L2')->getValue());
            $this->assertSame('S/N', $hoja->getCell('M2')->getValue());
        } finally {
            $libro->disconnectWorksheets();
        }
    }

    public function test_codigo_de_cod_patr_se_conserva_desde_preview_hasta_payload_exportacion_e_importacion(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa traza COD PATR');
        $tipo->update(['nombre' => 'MONITOR']);
        $estado->update(['nombre' => 'BUENO']);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoBloqueDosCodPatr();

        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'archivo' => $archivo,
        ])->assertRedirect();

        $token = session('importacion_bienes_preview.token');
        $rutaPreview = "importacion-bienes/previews/{$token}.json";
        $paquete = json_decode(Storage::disk('local')->get($rutaPreview), true, 512, JSON_THROW_ON_ERROR);
        $filas = collect($paquete['filas'])->keyBy('filaOrigen');
        $esperadas = [
            196 => ['53874', '266590'], 197 => ['53879', '266584'],
            198 => ['882225250396', '267782'], 201 => [null, 'S/N'],
            202 => ['53880', 'S/N'], 203 => ['53823', '267826'],
            204 => ['53787', '266492'], 205 => [null, '266511'], 206 => [null, '266381'],
        ];
        $this->assertCount(count($esperadas), $filas);
        foreach ($esperadas as $filaOrigen => [$codigoPatrimonial, $cbi]) {
            $fila = $filas[$filaOrigen];
            $this->assertSame(2, $fila['bloqueOrigen']);
            $this->assertSame($codigoPatrimonial, $fila['original']['codigoPatrimonial']);
            $this->assertSame($cbi, $fila['original']['cbi']);
            $this->assertSame($codigoPatrimonial ?? 'S/N', $fila['original']['codigoPatrimonialFuente'] ?? 'S/N');
        }

        $pagina = $this->get('/modulo/importar-bienes')->assertOk();
        $pagina->assertSee('"codigoPatrimonial":"53874"', false)
            ->assertSee('"cbi":"266590"', false)
            ->assertSee('"codigoPatrimonial":"882225250396"', false);

        // La interfaz inicializa valores desde original y serializa el objeto valores sin renombrar campos.
        $payload = [];
        foreach ($paquete['filas'] as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true,
                'confirmarObservaciones' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo,
                'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => $fila['original']['cbi'],
                    'codigoPatrimonial' => $fila['original']['codigoPatrimonial'] ?? '',
                    'descripcion' => $fila['original']['descripcion'],
                    'serieMedida' => '', 'color' => '', 'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ];
        }
        $this->assertSame('53874', $payload[$filas[196]['key']]['valores']['codigoPatrimonial']);
        $this->assertSame('266590', $payload[$filas[196]['key']]['valores']['cbi']);
        $this->assertSame('', $payload[$filas[201]['key']]['valores']['codigoPatrimonial']);
        $this->assertSame('S/N', $payload[$filas[201]['key']]['valores']['cbi']);

        $exportacion = $this->post('/importacion-bienes/exportar', [
            'token' => $token,
            'exportar' => 'todo',
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertOk();
        $rutaExportacion = tempnam(sys_get_temp_dir(), 'inventra-cod-patr-export-');
        $this->archivosTemporales[] = $rutaExportacion;
        file_put_contents($rutaExportacion, $exportacion->streamedContent());
        $libroExportado = IOFactory::load($rutaExportacion);
        try {
            $hoja = $libroExportado->getActiveSheet();
            foreach (array_values($esperadas) as $indice => [$codigoPatrimonial, $cbi]) {
                $filaExcel = $indice + 2;
                $this->assertSame($cbi === 'S/N' || $cbi === null ? 'S/N' : $cbi, $hoja->getCell("K{$filaExcel}")->getValue());
                $this->assertSame($cbi === 'S/N' || $cbi === null ? 'S/N' : $cbi, $hoja->getCell("L{$filaExcel}")->getValue());
                $this->assertSame($codigoPatrimonial ?? 'S/N', $hoja->getCell("M{$filaExcel}")->getValue());
                $this->assertSame($codigoPatrimonial ?? 'S/N', $hoja->getCell("AA{$filaExcel}")->getValue());
            }
        } finally {
            $libroExportado->disconnectWorksheets();
        }

        $this->post('/importacion-bienes/importar', [
            'token' => $token,
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', count($esperadas))
            ->assertSessionHas('importacion_bienes_resultado.errores', 0);

        $this->assertDatabaseHas('bienes', ['cbi' => '266590', 'codigoPatrimonial' => '53874']);
        $this->assertDatabaseHas('bienes', ['cbi' => '267782', 'codigoPatrimonial' => '882225250396']);
        $this->assertDatabaseHas('bienes', ['cbi' => null, 'codigoPatrimonial' => null, 'descripcion' => $filas[201]['original']['descripcion']]);
        $this->assertDatabaseHas('bienes', ['cbi' => '266511', 'codigoPatrimonial' => null]);
        $this->assertDatabaseHas('bienes', ['cbi' => '266381', 'codigoPatrimonial' => null]);
    }

    public function test_bien_existente_no_se_convierte_en_nuevo_al_corregir_su_cbi(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        Bien::create([
            'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
            'cbi' => 'CBI-ANTERIOR', 'descripcion' => 'Bien existente', 'st_registro' => true,
        ]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivo(['CBI-ANTERIOR']);
        $fila = (new ImportadorBienesExcel())->leer($archivo->getPathname(), ['MODULO I'])['filas'][0];
        $this->post('/importacion-bienes/previsualizar', ['idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo])->assertRedirect();
        $payload = [
            $fila['key'] => [
                'incluir' => true, 'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => 'CBI-CORREGIDO', 'codigoPatrimonial' => '', 'descripcion' => 'Bien con identificador corregido',
                    'serieMedida' => '', 'color' => '', 'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ],
        ];
        $this->post('/importacion-bienes/importar', [
            'token' => session('importacion_bienes_preview.token'), 'filas_json' => json_encode($payload),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 0)
            ->assertSessionHas('importacion_bienes_resultado.duplicados', 1);
        $this->assertDatabaseHas('bienes', ['cbi' => 'CBI-ANTERIOR', 'descripcion' => 'Bien existente']);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'CBI-CORREGIDO']);
    }

    public function test_importa_varias_filas_con_cbi_sin_numero_como_valores_sin_cbi(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        [$token, $payload] = $this->prepararImportacion(['S/N', ' s/n ', 'S/N'], $programa, $sala, $tipo, $estado);

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 3)
            ->assertSessionHas('importacion_bienes_resultado.duplicados', 0);

        $this->assertDatabaseCount('bienes', 3);
        $this->assertSame(3, DB::table('bienes')->whereNull('cbi')->count());
    }

    public function test_cbi_sin_numero_no_colisiona_con_un_bien_existente_con_s_n(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        Bien::create([
            'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
            'cbi' => 'S/N', 'descripcion' => 'Registro anterior sin CBI', 'st_registro' => true,
        ]);
        [$token, $payload, $filas] = $this->prepararImportacion(['S/N'], $programa, $sala, $tipo, $estado);
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);

        $this->assertFalse($paquete['filas'][0]['posibleDuplicadoCbi']);
        $this->assertNull($paquete['filas'][0]['idBienExistenteCbi']);
        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1)
            ->assertSessionHas('importacion_bienes_resultado.duplicados', 0);

        $this->assertDatabaseCount('bienes', 2);
        $this->assertDatabaseHas('bienes', ['cbi' => 'S/N', 'descripcion' => 'Registro anterior sin CBI']);
        $this->assertDatabaseHas('bienes', ['cbi' => null, 'descripcion' => 'Bien importado 0']);
    }

    public function test_cbi_real_repetido_sin_codigo_patrimonial_completo_requiere_revision(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        [$token, $payload] = $this->prepararImportacion(['CBI-REPETIDO', 'CBI-REPETIDO'], $programa, $sala, $tipo, $estado);

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 0)
            ->assertSessionHas('importacion_bienes_resultado.duplicados', 0)
            ->assertSessionHas('importacion_bienes_resultado.errores', 2)
            ->assertSessionHas('importacion_bienes_resultado.detalle.0.categoria', 'revision');

        $this->assertDatabaseCount('bienes', 0);
    }

    public function test_cbi_real_existente_en_base_se_omite_como_duplicado(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        Bien::create([
            'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
            'cbi' => 'CBI-REAL-EXISTENTE', 'descripcion' => 'Bien previo', 'st_registro' => true,
        ]);
        [$token, $payload, $filas] = $this->prepararImportacion(['CBI-REAL-EXISTENTE'], $programa, $sala, $tipo, $estado);
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $this->assertTrue($paquete['filas'][0]['posibleDuplicadoCbi']);
        $this->assertTrue($paquete['filas'][0]['coincideCbiBase']);
        $this->assertFalse($paquete['filas'][0]['repetidoCbiExcel']);

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 0)
            ->assertSessionHas('importacion_bienes_resultado.duplicados', 1);

        $this->assertDatabaseCount('bienes', 1);
    }

    public function test_bien_marcado_existente_no_se_importa_aunque_se_manipulen_los_identificadores(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        $existente = Bien::create([
            'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
            'cbi' => 'CBI-ORIGINAL-REGISTRADO', 'codigoPatrimonial' => 'PAT-ORIGINAL-REGISTRADO',
            'descripcion' => 'Bien original protegido', 'st_registro' => true,
        ]);
        [$token, $payload] = $this->prepararImportacion(['CBI-ORIGINAL-REGISTRADO'], $programa, $sala, $tipo, $estado);
        $clave = array_key_first($payload);
        $payload[$clave]['valores']['cbi'] = 'CBI-NUEVO-MANIPULADO';
        $payload[$clave]['valores']['codigoPatrimonial'] = 'PAT-NUEVO-MANIPULADO';
        $payload[$clave]['valores']['descripcion'] = 'Intento de crear otro registro';

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 0)
            ->assertSessionHas('importacion_bienes_resultado.duplicados', 1);

        $this->assertDatabaseCount('bienes', 1);
        $this->assertSame('CBI-ORIGINAL-REGISTRADO', $existente->fresh()->cbi);
        $this->assertSame('PAT-ORIGINAL-REGISTRADO', $existente->fresh()->codigoPatrimonial);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'CBI-NUEVO-MANIPULADO']);
    }

    public function test_cbi_vacios_no_se_consideran_duplicados_entre_si(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        [$token, $payload] = $this->prepararImportacion(['', '   '], $programa, $sala, $tipo, $estado);

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 2)
            ->assertSessionHas('importacion_bienes_resultado.duplicados', 0);

        $this->assertDatabaseCount('bienes', 2);
        $this->assertSame(2, DB::table('bienes')->whereNull('cbi')->count());
    }

    public function test_coordinador_no_puede_previsualizar_importacion_para_programa_ajeno(): void
    {
        [$autorizado] = $this->crearDestino('Programa autorizado');
        [$ajeno] = $this->crearDestino('Programa ajeno');
        $personal = \App\Models\Personal::create([
            'nombre' => 'Coordinador', 'apellido' => 'Prueba', 'dni' => '70000001', 'st_registro' => true,
        ]);
        $coordinador = $this->createUserForPersonal($personal, 'Coordinador de Area', [$autorizado->idProgramaEstudio]);
        $this->withAuthenticatedSession(['idUsuario' => $coordinador->idUsuario]);
        $archivo = $this->crearArchivo(['00002222']);

        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $ajeno->idProgramaEstudio,
            'archivo' => $archivo,
            'hojas' => ['MODULO I'],
        ])->assertForbidden();
        $this->assertDatabaseCount('bienes', 0);
    }

    public function test_peticion_manipulada_no_asigna_bienes_a_una_sala_de_otro_programa(): void
    {
        [$autorizado, $salaAutorizada, $tipo, $estado] = $this->crearDestino('Programa autorizado');
        [, $salaAjena] = $this->crearDestino('Programa ajeno');
        $personal = \App\Models\Personal::create([
            'nombre' => 'Coordinador', 'apellido' => 'Prueba', 'dni' => '70000002', 'st_registro' => true,
        ]);
        $coordinador = $this->createUserForPersonal($personal, 'Coordinador de Area', [$autorizado->idProgramaEstudio]);
        $this->withAuthenticatedSession(['idUsuario' => $coordinador->idUsuario]);
        $archivo = $this->crearArchivo(['00002223']);
        $fila = (new ImportadorBienesExcel())->leer($archivo->getPathname(), ['MODULO I'])['filas'][0];

        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $autorizado->idProgramaEstudio,
            'archivo' => $archivo,
            'hojas' => ['MODULO I'],
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');

        $this->post('/importacion-bienes/importar', [
            'token' => $token,
            'filas_json' => json_encode([
                $fila['key'] => [
                    'incluir' => true,
                    'idSala' => $salaAjena->idSala,
                    'idTipo' => $tipo->idTipo,
                    'idEstado' => $estado->idEstado,
                    'valores' => [
                        'cbi' => '00002223', 'codigoPatrimonial' => '', 'descripcion' => 'Intento de sala ajena',
                        'serieMedida' => '', 'color' => '', 'otrasEspecificaciones' => '',
                        'referencias' => [2025 => '', 2024 => '', 2023 => ''],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ])->assertRedirect();

        $this->assertDatabaseCount('bienes', 0);
    }

    public function test_coordinador_y_asistente_pueden_previsualizar_en_programa_autorizado(): void
    {
        [$programa] = $this->crearDestino();
        foreach (['Coordinador de Area', 'Asistente de Sala'] as $indice => $rol) {
            $personal = \App\Models\Personal::create([
                'nombre' => 'Usuario importación ' . $indice,
                'apellido' => 'Prueba',
                'dni' => (string) random_int(10000000, 99999999),
                'st_registro' => true,
            ]);
            $usuario = $this->createUserForPersonal($personal, $rol, [$programa->idProgramaEstudio]);
            $this->withAuthenticatedSession(['idUsuario' => $usuario->idUsuario]);
            $archivo = $this->crearArchivo(['0000410' . $indice]);

            $this->post('/importacion-bienes/previsualizar', [
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'archivo' => $archivo,
                'hojas' => ['MODULO I'],
            ])->assertRedirect(route('importacion-bienes.index'));
            $this->get('/modulo/importar-bienes')->assertOk();
        }
    }

    public function test_consulta_no_puede_abrir_la_pantalla_de_importacion(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Consulta'])
            ->get('/modulo/importar-bienes')
            ->assertForbidden();
    }

    public function test_catalogo_de_importacion_normaliza_y_reutiliza_coincidencias_sin_duplicar(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $creado = $this->postJson('/importacion-bienes/catalogo', [
            'catalogo' => 'tipo', 'nombre' => '  Monitor   LED  ',
        ])->assertCreated()->assertJsonPath('creado', true)->json('item');
        $this->assertSame('Monitor LED', $creado['nombre']);

        $reutilizado = $this->postJson('/importacion-bienes/catalogo', [
            'catalogo' => 'tipo', 'nombre' => ' monitor LED ',
        ])->assertOk()->assertJsonPath('creado', false)->json('item');
        $this->assertSame($creado['id'], $reutilizado['id']);
        $this->assertDatabaseCount('tipos', 1);
    }

    public function test_catalogo_de_importacion_no_crea_marca_o_modelo_s_m(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        foreach (['marca', 'modelo'] as $catalogo) {
            $datos = ['catalogo' => $catalogo, 'nombre' => ' s/m '];
            if ($catalogo === 'modelo') {
                $marca = Marca::create(['nombre' => 'Marca para S/M']);
                $datos['idMarca'] = $marca->idMarca;
            }
            $this->postJson('/importacion-bienes/catalogo', $datos)->assertUnprocessable();
        }

        $this->assertDatabaseCount('marcas', 1);
        $this->assertDatabaseCount('modelos', 0);
    }

    public function test_catalogo_no_crea_otro_registro_si_hay_una_coincidencia_aproximada(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        Tipo::create(['nombre' => 'Monitor LED']);

        $this->postJson('/importacion-bienes/catalogo', [
            'catalogo' => 'tipo', 'nombre' => 'Monitor LE',
        ])->assertStatus(409);

        $this->assertDatabaseCount('tipos', 1);
    }

    public function test_importa_bloque_sin_cbi_y_s_m_sin_crear_relaciones_ficticias(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoBloqueSinCbi();
        $fila = (new ImportadorBienesExcel())->leer($archivo->getPathname())['filas'][0];

        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'archivo' => $archivo,
        ])->assertRedirect();

        $payload = [
            $fila['key'] => [
                'incluir' => true,
                'confirmarObservaciones' => true,
                'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo,
                'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => '', 'codigoPatrimonial' => ' S/N ', 'descripcion' => 'SWITCH',
                    'serieMedida' => 'SERIE-DEMO', 'color' => '', 'otrasEspecificaciones' => 'Puertos',
                    'referencias' => [2025 => '000012', 2024 => '', 2023 => ''],
                ],
            ],
        ];

        $this->post('/importacion-bienes/importar', [
            'token' => session('importacion_bienes_preview.token'),
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1);

        $this->assertDatabaseHas('bienes', [
            'cbi' => null, 'codigoPatrimonial' => null, 'descripcion' => 'SWITCH',
            'idMarca' => null, 'idModelo' => null, 'serieMedida' => 'SERIE-DEMO',
        ]);
        $this->assertDatabaseHas('referencias_historicas_bien', ['valorOriginal' => '000012']);
        $this->assertDatabaseCount('marcas', 0);
        $this->assertDatabaseCount('modelos', 0);
    }

    public function test_s_n_y_no_tiene_en_modelo_son_ausencias_y_no_bloquean_una_marca_valida(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        $marca = Marca::create(['nombre' => 'Marca demostrativa']);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        foreach (['S/N', 'NO TIENE'] as $modeloFuente) {
            $archivo = $this->crearArchivoBloqueSinCbi('Marca demostrativa', $modeloFuente);
            $this->post('/importacion-bienes/previsualizar', [
                'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
            ])->assertRedirect();
            $token = session('importacion_bienes_preview.token');
            $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
            $fila = $paquete['filas'][0];
            $this->assertNull($fila['original']['modeloOriginal']);
            $this->assertSame($modeloFuente, $fila['original']['modeloOriginalFuente']);
            $payload = [
                $fila['key'] => [
                    'incluir' => true, 'confirmarObservaciones' => true,
                    'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                    'idMarca' => $marca->idMarca,
                    'valores' => [
                        'cbi' => '', 'codigoPatrimonial' => '', 'descripcion' => 'SWITCH',
                        'serieMedida' => 'SERIE-DEMO', 'color' => '', 'otrasEspecificaciones' => 'Puertos',
                        'referencias' => [2025 => '', 2024 => '', 2023 => ''],
                    ],
                ],
            ];
            $this->post('/importacion-bienes/importar', [
                'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1);
        }

        $this->assertDatabaseCount('bienes', 2);
        $this->assertSame(2, Bien::query()->where('idMarca', $marca->idMarca)->whereNull('idModelo')->count());
        $this->assertDatabaseCount('modelos', 0);
    }

    public function test_catalogo_de_importacion_rechaza_coincidencias_ambiguas_y_roles_sin_permiso(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        Tipo::create(['nombre' => 'Monitor']);
        Tipo::create(['nombre' => ' MONITOR  ']);

        $this->postJson('/importacion-bienes/catalogo', ['catalogo' => 'tipo', 'nombre' => 'monitor'])
            ->assertStatus(409);
        $this->assertDatabaseCount('tipos', 2);

        $this->withAuthenticatedSession(['nomRol' => 'Asistente de Sala'])
            ->postJson('/importacion-bienes/catalogo', ['catalogo' => 'tipo', 'nombre' => 'CASE'])
            ->assertForbidden();
        $this->assertDatabaseCount('tipos', 2);
    }

    public function test_catalogo_de_importacion_crea_modelo_solo_para_marca_activa(): void
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $marca = Marca::create(['nombre' => 'Marca para modelo']);
        $inactiva = Marca::create(['nombre' => 'Marca inactiva', 'st_registro' => false]);

        $this->postJson('/importacion-bienes/catalogo', [
            'catalogo' => 'modelo', 'idMarca' => $marca->idMarca, 'nombre' => 'Modelo uno',
        ])->assertCreated()->assertJsonPath('item.idMarca', $marca->idMarca);

        $this->postJson('/importacion-bienes/catalogo', [
            'catalogo' => 'modelo', 'idMarca' => $inactiva->idMarca, 'nombre' => 'Modelo inválido',
        ])->assertNotFound();
        $this->assertDatabaseCount('modelos', 1);
    }

    public function test_coordinador_solo_crea_catalogos_si_su_permiso_explicito_esta_habilitado(): void
    {
        [$programa] = $this->crearDestino();
        $personal = \App\Models\Personal::create([
            'nombre' => 'Coordinador catálogo', 'apellido' => 'Prueba', 'dni' => '70000101', 'st_registro' => true,
        ]);
        $coordinador = $this->createUserForPersonal($personal, 'Coordinador de Area', [$programa->idProgramaEstudio]);
        $this->withAuthenticatedSession(['idUsuario' => $coordinador->idUsuario]);
        DB::table('usuario_catalogos')->insert([
            'idUsuario' => $coordinador->idUsuario, 'catalogo' => 'tipo', 'puede_editar' => true,
        ]);
        $this->postJson('/importacion-bienes/catalogo', ['catalogo' => 'tipo', 'nombre' => 'Tipo coordinador'])
            ->assertCreated();
        $this->assertDatabaseHas('tipos', ['nombre' => 'Tipo coordinador']);

        DB::table('usuario_catalogos')->where('idUsuario', $coordinador->idUsuario)->where('catalogo', 'tipo')->update(['puede_editar' => false]);
        $this->postJson('/importacion-bienes/catalogo', ['catalogo' => 'tipo', 'nombre' => 'Tipo denegado'])
            ->assertForbidden();
        $this->assertDatabaseMissing('tipos', ['nombre' => 'Tipo denegado']);
    }

    public function test_previsualizacion_no_incluye_filas_de_hojas_historicas_en_el_paquete_importable(): void
    {
        [$programa] = $this->crearDestino();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivo(['00009101'], ['L.C.3-2015']);

        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();

        $meta = session('importacion_bienes_preview');
        $json = Storage::disk('local')->get("importacion-bienes/previews/{$meta['token']}.json");
        $paquete = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['MODULO I'], array_values(array_unique(array_column($paquete['filas'], 'hojaOrigen'))));
        $this->assertSame(1, $paquete['totalNumeradas']);
        $this->assertFalse($paquete['resumenHojas']['L.C.3-2015']['importable']);
    }

    public function test_vista_de_revision_tiene_campos_alertas_y_modal_fuera_de_surface_card(): void
    {
        [$programa] = $this->crearDestino();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivo(['00009102']);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $html = $this->get('/modulo/importar-bienes')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'id="resumenBienesUnicos"'));
        foreach (['id="editarFilaImportacion"', 'id="alertaEdicionFila"', 'id="camposEdicionFila"', 'id="guardarEdicionFila"', 'puedeCrearCatalogos'] as $texto) {
            $this->assertStringContainsString($texto, $html);
        }
        $documento = new \DOMDocument();
        $erroresLibxml = libxml_use_internal_errors(true);
        try {
            $documento->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($erroresLibxml);
        }
        $xpath = new \DOMXPath($documento);
        $modal = $xpath->query('//*[@id="editarFilaImportacion"]')->item(0);
        $this->assertNotNull($modal);
        for ($nodo = $modal->parentNode; $nodo; $nodo = $nodo->parentNode) {
            if ($nodo instanceof \DOMElement) {
                $this->assertStringNotContainsString('surface-card', $nodo->getAttribute('class'));
            }
        }
    }

    public function test_fallo_dentro_de_la_transaccion_revierte_todos_los_bienes(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivo(['00003101', '00003102']);
        $filas = (new ImportadorBienesExcel())->leer($archivo->getPathname(), ['MODULO I'])['filas'];

        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'archivo' => $archivo,
            'hojas' => ['MODULO I'],
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $payload = [];
        foreach ($filas as $indice => $fila) {
            $payload[$fila['key']] = [
                'incluir' => true,
                'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo,
                'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => $indice === 0 ? '00003101' : '00003102',
                    'codigoPatrimonial' => '',
                    'descripcion' => 'Bien de prueba ' . $indice,
                    'serieMedida' => '', 'color' => '', 'otrasEspecificaciones' => '',
                    'referencias' => [2025 => $indice === 0 ? '000031' : '', 2024 => '', 2023 => ''],
                ],
            ];
        }

        $intentos = 0;
        DB::listen(function (QueryExecuted $query) use (&$intentos) {
            if (str_starts_with(strtolower(ltrim($query->sql)), 'insert into "bienes"')) {
                $intentos++;
                if ($intentos === 2) {
                    throw new QueryException('sqlite', $query->sql, $query->bindings, new PDOException('fallo simulado de prueba'));
                }
            }
        });

        $this->post('/importacion-bienes/importar', [
            'token' => $token,
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect();

        $this->assertSame(2, $intentos);
        $this->assertDatabaseMissing('bienes', ['cbi' => '00003101']);
        $this->assertDatabaseMissing('bienes', ['cbi' => '00003102']);
        $this->assertDatabaseCount('referencias_historicas_bien', 0);
        $rutaMarca = "importacion-bienes/previews/{$token}.json.importing";
        Storage::disk('local')->assertExists($rutaMarca);
        $this->post('/importacion-bienes/importar', [
            'token' => $token,
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect();
        $this->assertDatabaseCount('bienes', 0);
        $this->post('/importacion-bienes/cancelar')->assertRedirect();
        Storage::disk('local')->assertMissing($rutaMarca);
    }

    public function test_doble_envio_simultaneo_con_cbi_vacio_solo_importa_una_vez(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivo(['']);
        $fila = (new ImportadorBienesExcel())->leer($archivo->getPathname(), ['MODULO I'])['filas'][0];
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'archivo' => $archivo,
            'hojas' => ['MODULO I'],
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $payload = json_encode([
            $fila['key'] => [
                'incluir' => true,
                'confirmarObservaciones' => true,
                'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo,
                'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => '', 'codigoPatrimonial' => '', 'descripcion' => 'Bien de doble envío',
                    'serieMedida' => '', 'color' => '', 'otrasEspecificaciones' => '',
                    'referencias' => [2025 => '', 2024 => '', 2023 => ''],
                ],
            ],
        ], JSON_UNESCAPED_UNICODE);

        $segundoEnvio = null;
        $intentado = false;
        DB::listen(function (QueryExecuted $query) use (&$segundoEnvio, &$intentado, $token, $payload) {
            if (!$intentado && str_starts_with(strtolower(ltrim($query->sql)), 'insert into "bienes"')) {
                $intentado = true;
                $segundoEnvio = $this->post('/importacion-bienes/importar', [
                    'token' => $token,
                    'filas_json' => $payload,
                ]);
            }
        });

        $this->post('/importacion-bienes/importar', [
            'token' => $token,
            'filas_json' => $payload,
        ])->assertRedirect(route('importacion-bienes.index'));

        $this->assertNotNull($segundoEnvio);
        $segundoEnvio->assertRedirect();
        $this->assertDatabaseCount('bienes', 1);
        $this->assertDatabaseHas('bienes', ['cbi' => null, 'descripcion' => 'Bien de doble envío']);
    }

    public function test_admin_importa_filas_de_una_hoja_a_salas_distintas(): void
    {
        [$programaUno, $salaUno, $tipoUno, $estadoUno] = $this->crearDestino('Programa destino uno');
        [$programaDos, $salaDos, $tipoDos, $estadoDos] = $this->crearDestino('Programa destino dos');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivo(['00005101', '00005102']);
        $filas = (new ImportadorBienesExcel())->leer($archivo->getPathname())['filas'];
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programaUno->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect(route('importacion-bienes.index'));

        $payload = [];
        foreach ($filas as $indice => $fila) {
            $programa = $indice === 0 ? $programaUno : $programaDos;
            $sala = $indice === 0 ? $salaUno : $salaDos;
            $tipo = $indice === 0 ? $tipoUno : $tipoDos;
            $estado = $indice === 0 ? $estadoUno : $estadoDos;
            $payload[$fila['key']] = [
                'incluir' => true, 'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => $fila['original']['cbi'], 'codigoPatrimonial' => '',
                    'descripcion' => 'Destino por fila ' . $indice, 'serieMedida' => '', 'color' => '',
                    'otrasEspecificaciones' => '', 'referencias' => [2025 => '', 2024 => '', 2023 => ''],
                ],
            ];
        }
        $this->post('/importacion-bienes/importar', [
            'token' => session('importacion_bienes_preview.token'),
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect(route('importacion-bienes.index'));

        $this->assertDatabaseHas('bienes', ['idSala' => $salaUno->idSala, 'cbi' => '00005101']);
        $this->assertDatabaseHas('bienes', ['idSala' => $salaDos->idSala, 'cbi' => '00005102']);
    }

    public function test_importa_grupos_detectados_una_vez_por_sala_y_reutiliza_sin_cruzar_salas(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa con grupos');
        [, $otraSala] = $this->crearDestino('Otro programa con grupos');
        $grupoExistente = Grupo::create(['idSala' => $sala->idSala, 'nombre' => 'MAQUINA 02', 'st_registro' => true]);
        $grupoAjeno = Grupo::create(['idSala' => $otraSala->idSala, 'nombre' => 'MAQUINA 01', 'st_registro' => true]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoConGrupos([
            ['grupo' => 'MAQUINA 01', 'cbis' => ['GRUPO-101', 'GRUPO-102']],
            ['grupo' => 'MAQUINA 02', 'cbis' => ['GRUPO-103']],
        ]);
        $filas = (new ImportadorBienesExcel())->leer($archivo->getPathname())['filas'];
        $this->assertCount(3, $filas);
        $this->assertSame(['MAQUINA 01', 'MAQUINA 01', 'MAQUINA 02'], array_column($filas, 'grupoDetectado'));
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $this->get('/modulo/importar-bienes')->assertOk()
            ->assertSee('<th>Grupo</th>', false)
            ->assertSee('gruposParaRevision', false)
            ->assertSee('MAQUINA 01', false)
            ->assertSee('MAQUINA 02', false);

        $payload = [];
        foreach ($filas as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'confirmarObservaciones' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                // Debe ignorarse una relación manipulada si la fuente trae un grupo detectado.
                'idGrupo' => $grupoAjeno->idGrupo,
                'valores' => [
                    'cbi' => $fila['original']['cbi'], 'codigoPatrimonial' => '',
                    'descripcion' => $fila['original']['descripcion'], 'serieMedida' => '', 'color' => '',
                    'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ];
        }
        $this->post('/importacion-bienes/importar', [
            'token' => session('importacion_bienes_preview.token'),
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 3)
            ->assertSessionHas('importacion_bienes_resultado.gruposCreados', 1)
            ->assertSessionHas('importacion_bienes_resultado.gruposReutilizados', 1)
            ->assertSessionHas('importacion_bienes_resultado.bienesAsignadosGrupo', 3)
            ->assertSessionHas('importacion_bienes_resultado.bienesSinGrupo', 0);

        $nuevo = Grupo::query()->where('idSala', $sala->idSala)->where('nombre', 'MAQUINA 01')->firstOrFail();
        $this->assertDatabaseCount('grupos', 3);
        $this->assertSame([$nuevo->idGrupo, $nuevo->idGrupo, $grupoExistente->idGrupo],
            Bien::query()->whereIn('cbi', ['GRUPO-101', 'GRUPO-102', 'GRUPO-103'])->orderBy('cbi')->pluck('idGrupo')->all());
        $this->assertSame((int) $otraSala->idSala, (int) $grupoAjeno->fresh()->idSala);
        $this->assertDatabaseMissing('bienes', ['idGrupo' => $grupoAjeno->idGrupo]);
    }

    public function test_bien_inequivocamente_compartido_en_dos_grupos_se_crea_una_vez(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa bienes compartidos');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoBienCompartido();
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $filas = $paquete['filas'];
        $payload = [];
        foreach ($filas as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo,
                'idEstado' => $estado->idEstado,
                'confirmarObservaciones' => true,
                'valores' => [
                    'cbi' => 'SHARED-CBI-01', 'codigoPatrimonial' => 'SHARED-PAT-01',
                    'descripcion' => 'Switch compartido', 'serieMedida' => 'SERIE-01',
                    'color' => 'NEGRO', 'otrasEspecificaciones' => '24 puertos',
                    'referencias' => [2025 => '', 2024 => '', 2023 => ''],
                ],
            ];
        }

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 0)
            ->assertSessionHas('importacion_bienes_resultado.observaciones', 2);
        $this->assertDatabaseCount('bienes', 0);

        $miembros = $filas[0]['filasCompartidasExcel'];
        sort($miembros, SORT_STRING);
        $resolucionManipulada = [implode('|', $miembros) => [
            'idSala' => $sala->idSala,
            'grupos' => [],
            'atributos' => ['otrasEspecificaciones' => 'valor inventado por el navegador'],
        ]];
        $this->post('/importacion-bienes/importar', [
            'token' => $token,
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'resoluciones_json' => json_encode($resolucionManipulada, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHasErrors('resoluciones_json');
        $this->assertDatabaseCount('bienes', 0);

        $resolucion = [implode('|', $miembros) => [
            'idSala' => $sala->idSala,
            'grupos' => [
                ['tipo' => 'nombre', 'valor' => 'MAQUINA 01'],
            ],
        ]];
        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'resoluciones_json' => json_encode($resolucion, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1)
            ->assertSessionHas('importacion_bienes_resultado.asociacionesNuevas', 1);

        $bien = Bien::query()->where('cbi', 'SHARED-CBI-01')->firstOrFail();
        $this->assertSame(1, Bien::query()->where('cbi', 'SHARED-CBI-01')->count());
        $this->assertSame(['MAQUINA 01'], $bien->grupos()->orderBy('nombre')->pluck('nombre')->all());
    }

    public function test_cbi_y_codigo_coincidentes_permiten_resolver_especificaciones_secundarias_y_grupos(): void
    {
        [$programa, $sala, , $estado] = $this->crearDestino('Programa especificaciones secundarias');
        $tipo = Tipo::create(['nombre' => 'CASE']);
        $marca = Marca::create(['nombre' => 'CASE']);
        $modelo = Modelo::create(['idMarca' => $marca->idMarca, 'nombre' => 'HP PRODESK 600 G3 SFF']);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoCasoCbi266492();
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();

        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $filas = $paquete['filas'];
        $this->assertCount(2, $filas[0]['filasCompartidasExcel']);
        $this->assertTrue($filas[0]['compartidoExcelCompatible']);
        $this->assertSame(['lab 01 2026', 'lab 01 2026'], array_column($filas, 'hojaOrigen'));
        $this->assertSame([123, 141], array_column($filas, 'filaOrigen'));
        $this->assertSame(['MAQUINA 19', 'MAQUINA 22'], array_column($filas, 'grupoDetectado'));
        $this->assertSame(['266492', '266492'], array_column(array_column($filas, 'original'), 'cbi'));
        $this->assertSame(['53787', '53787'], array_column(array_column($filas, 'original'), 'codigoPatrimonial'));
        $this->assertSame(['2', '2'], array_column(array_column($filas, 'original'), 'estadoExcel'));
        $payload = [];
        foreach ($filas as $indice => $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'confirmarObservaciones' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio, 'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'idMarca' => $marca->idMarca, 'idModelo' => $modelo->idModelo,
                'valores' => [
                    'cbi' => '266492', 'codigoPatrimonial' => '53787',
                    'descripcion' => $fila['original']['descripcion'], 'serieMedida' => $fila['original']['serieMedida'] ?? '',
                    'color' => '', 'otrasEspecificaciones' => $indice === 0 ? '2 puertos USB' : 'Conexión USB reforzada',
                    'referencias' => [],
                ],
            ];
        }

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 0)
            ->assertSessionHas('importacion_bienes_resultado.observaciones', 2);
        $this->assertDatabaseCount('bienes', 0);

        $miembros = $filas[0]['filasCompartidasExcel'];
        sort($miembros, SORT_STRING);
        $resolucion = [implode('|', $miembros) => [
            'idSala' => $sala->idSala,
            'grupos' => [
                ['tipo' => 'nombre', 'valor' => 'MAQUINA 19'],
                ['tipo' => 'nombre', 'valor' => 'MAQUINA 22'],
            ],
            'atributos' => ['otrasEspecificaciones' => '2 puertos USB'],
        ]];
        $this->post('/importacion-bienes/importar', [
            'token' => $token,
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'resoluciones_json' => json_encode($resolucion, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1)
            ->assertSessionHas('importacion_bienes_resultado.asociacionesNuevas', 2);

        $detalleConsolidado = collect(session('importacion_bienes_resultado.detalle', []))
            ->firstWhere('categoria', 'informacion');
        $this->assertStringContainsString('2 puertos USB.', $detalleConsolidado['motivo'] ?? '');
        $bien = Bien::query()->where('cbi', '266492')->firstOrFail();
        $this->assertSame('2 puertos USB', $bien->otrasEspecificaciones);
        $this->assertSame(['MAQUINA 19', 'MAQUINA 22'], $bien->grupos()->orderBy('nombre')->pluck('nombre')->all());
        $this->assertSame(1, Bien::query()->where('cbi', '266492')->where('codigoPatrimonial', '53787')->count());
    }

    public function test_dos_filas_independientes_editadas_al_mismo_cbi_no_se_fusionan(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa no fusionar por edicion');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivo(['ORIGINAL-CBI-A', 'ORIGINAL-CBI-B']);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();

        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $this->assertSame([[], []], array_column($paquete['filas'], 'filasCompartidasExcel'));
        $payload = [];
        foreach ($paquete['filas'] as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'confirmarObservaciones' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio, 'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => 'CBI-MANIPULADO-COMUN', 'codigoPatrimonial' => '',
                    'descripcion' => 'Equipo corregido igual', 'serieMedida' => 'SERIE-IGUAL',
                    'color' => 'NEGRO', 'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ];
        }

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 0)
            ->assertSessionHas('importacion_bienes_resultado.duplicados', 2)
            ->assertSessionHas('importacion_bienes_resultado.bienesUnicosIdentificados', 0);
        $this->assertDatabaseCount('bienes', 0);
    }

    public function test_bien_compartido_en_tres_grupos_se_importa_como_una_unidad(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa bien tres grupos');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoBienCompartido(['MAQUINA 01', 'MAQUINA 02', 'MAQUINA 03']);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $payload = [];
        foreach ($paquete['filas'] as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'confirmarObservaciones' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio, 'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => 'SHARED-CBI-01', 'codigoPatrimonial' => 'SHARED-PAT-01',
                    'descripcion' => 'Switch compartido', 'serieMedida' => 'SERIE-01',
                    'color' => 'NEGRO', 'otrasEspecificaciones' => '24 puertos', 'referencias' => [],
                ],
            ];
        }

        $miembros = $paquete['filas'][0]['filasCompartidasExcel'];
        sort($miembros, SORT_STRING);
        $resolucion = [implode('|', $miembros) => [
            'idSala' => $sala->idSala,
            'grupos' => array_map(fn ($nombre) => ['tipo' => 'nombre', 'valor' => $nombre], ['MAQUINA 01', 'MAQUINA 02', 'MAQUINA 03']),
        ]];
        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'resoluciones_json' => json_encode($resolucion, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1)
            ->assertSessionHas('importacion_bienes_resultado.asociacionesNuevas', 3);

        $bien = Bien::query()->where('cbi', 'SHARED-CBI-01')->firstOrFail();
        $this->assertSame(1, Bien::query()->where('cbi', 'SHARED-CBI-01')->count());
        $this->assertSame(['MAQUINA 01', 'MAQUINA 02', 'MAQUINA 03'], $bien->grupos()->orderBy('nombre')->pluck('nombre')->all());
    }

    public function test_ocho_apariciones_en_distintos_grupos_se_resuelven_como_un_bien(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa ocho apariciones');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $nombres = array_map(fn ($numero) => sprintf('MAQUINA %02d', $numero), range(1, 8));
        $archivo = $this->crearArchivoBienCompartido($nombres);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $filas = $paquete['filas'];
        $this->assertCount(8, $filas);
        $this->assertCount(8, $filas[0]['filasCompartidasExcel']);
        $payload = [];
        foreach ($filas as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'confirmarObservaciones' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio, 'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => 'SHARED-CBI-08', 'codigoPatrimonial' => 'SHARED-PAT-08',
                    'descripcion' => 'Switch compartido de ocho apariciones', 'serieMedida' => 'SERIE-08',
                    'color' => 'NEGRO', 'otrasEspecificaciones' => '24 puertos', 'referencias' => [],
                ],
            ];
        }
        $miembros = $filas[0]['filasCompartidasExcel'];
        sort($miembros, SORT_STRING);
        $resolucion = [implode('|', $miembros) => [
            'idSala' => $sala->idSala,
            'grupos' => array_map(fn ($nombre) => ['tipo' => 'nombre', 'valor' => $nombre], $nombres),
        ]];

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'resoluciones_json' => json_encode($resolucion, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1)
            ->assertSessionHas('importacion_bienes_resultado.asociacionesNuevas', 8);

        $bien = Bien::query()->where('cbi', 'SHARED-CBI-08')->firstOrFail();
        $this->assertSame(1, Bien::query()->where('cbi', 'SHARED-CBI-08')->count());
        $this->assertSame($nombres, $bien->grupos()->orderBy('nombre')->pluck('nombre')->all());
    }

    public function test_repeticiones_en_hojas_distintas_se_consolidan_y_no_duplican_el_bien(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa hojas compartidas');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoBienCompartidoEnHojas();
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $filas = $paquete['filas'];
        $this->assertCount(2, $filas);
        $this->assertCount(2, $filas[0]['filasCompartidasExcel']);
        $this->assertNotSame($filas[0]['hojaOrigen'], $filas[1]['hojaOrigen']);
        $payload = [];
        foreach ($filas as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'confirmarObservaciones' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio, 'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => 'CROSS-SHEET-CBI', 'codigoPatrimonial' => 'CROSS-SHEET-PAT',
                    'descripcion' => 'Bien compartido entre hojas', 'serieMedida' => 'SERIE-CS',
                    'color' => 'NEGRO', 'otrasEspecificaciones' => 'Uso común', 'referencias' => [],
                ],
            ];
        }
        $miembros = $filas[0]['filasCompartidasExcel'];
        sort($miembros, SORT_STRING);
        $resolucion = [implode('|', $miembros) => [
            'idSala' => $sala->idSala,
            'grupos' => [
                ['tipo' => 'nombre', 'valor' => 'MAQUINA 31'],
                ['tipo' => 'nombre', 'valor' => 'MAQUINA 32'],
            ],
        ]];

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'resoluciones_json' => json_encode($resolucion, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1);

        $bien = Bien::query()->where('cbi', 'CROSS-SHEET-CBI')->firstOrFail();
        $this->assertSame(['MAQUINA 31', 'MAQUINA 32'], $bien->grupos()->orderBy('nombre')->pluck('nombre')->all());
        $this->assertDatabaseCount('bienes', 1);
    }

    public function test_filas_excluidas_no_aportan_grupos_a_un_bien_repetido(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa excluir grupo repetido');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoBienCompartido(['MAQUINA 41', 'MAQUINA 42']);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get('importacion-bienes/previews/' . $token . '.json'), true);
        $filas = $paquete['filas'];
        $payload = [];
        foreach ($filas as $indice => $fila) {
            $payload[$fila['key']] = [
                'incluir' => $indice === 0, 'confirmarObservaciones' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio, 'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => 'EXCLUDED-SHARED-CBI', 'codigoPatrimonial' => 'EXCLUDED-SHARED-PAT',
                    'descripcion' => 'Bien con grupo excluido', 'serieMedida' => 'SERIE-EX',
                    'color' => 'NEGRO', 'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ];
        }

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1);

        $bien = Bien::query()->where('cbi', 'EXCLUDED-SHARED-CBI')->firstOrFail();
        $this->assertSame(['MAQUINA 41'], $bien->grupos()->pluck('nombre')->all());
        $this->assertDatabaseMissing('grupos', ['nombre' => 'MAQUINA 42']);
        $this->assertDatabaseCount('bienes', 1);
    }

    public function test_rechaza_grupos_manipulados_en_resolucion_de_bien_repetido(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa resolución manipulada');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoBienCompartido(['MAQUINA 19', 'MAQUINA 22']);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $payload = [];
        foreach ($paquete['filas'] as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'confirmarObservaciones' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio, 'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => 'SHARED-CBI-01', 'codigoPatrimonial' => 'SHARED-PAT-01',
                    'descripcion' => 'Switch compartido', 'serieMedida' => 'SERIE-01',
                    'color' => 'NEGRO', 'otrasEspecificaciones' => '24 puertos', 'referencias' => [],
                ],
            ];
        }
        $miembros = $paquete['filas'][0]['filasCompartidasExcel'];
        sort($miembros, SORT_STRING);
        $resolucion = [implode('|', $miembros) => [
            'idSala' => $sala->idSala,
            'grupos' => [['tipo' => 'nombre', 'valor' => 'GRUPO AJENO MANIPULADO']],
        ]];

        $this->post('/importacion-bienes/importar', [
            'token' => $token,
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'resoluciones_json' => json_encode($resolucion, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHasErrors('resoluciones_json');
        $this->assertDatabaseCount('bienes', 0);
        $this->assertDatabaseCount('grupos', 0);
    }

    public function test_rechaza_sala_de_resolucion_que_no_estaba_detectada_en_el_conjunto(): void
    {
        [$programa, $salaUno, $tipo, $estado] = $this->crearDestino('Programa sala de resolución manipulada');
        $salaDos = Sala::create(['idProgramaEstudio' => $programa->idProgramaEstudio, 'nombre' => 'Sala detectada']);
        $salaNoDetectada = Sala::create(['idProgramaEstudio' => $programa->idProgramaEstudio, 'nombre' => 'Sala no detectada']);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoCompartidoSinGrupos();
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $filas = $paquete['filas'];
        $payload = [];
        foreach ($filas as $indice => $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'confirmarObservaciones' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $indice === 0 ? $salaUno->idSala : $salaDos->idSala,
                'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => 'ROOM-CHOICE-CBI', 'codigoPatrimonial' => 'ROOM-CHOICE-PAT',
                    'descripcion' => 'Bien con sala por resolver', 'serieMedida' => 'SERIE-R',
                    'color' => 'NEGRO', 'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ];
        }
        $miembros = $filas[0]['filasCompartidasExcel'];
        sort($miembros, SORT_STRING);
        $resolucion = [implode('|', $miembros) => ['idSala' => $salaNoDetectada->idSala, 'grupos' => []]];

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'resoluciones_json' => json_encode($resolucion, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHasErrors('resoluciones_json');

        $this->assertDatabaseCount('bienes', 0);
        $this->assertDatabaseCount('grupos', 0);
    }

    public function test_complementa_identificadores_y_sala_de_filas_compartidas_sin_grupo(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa complemento compartido');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoCompartidoSinGrupos();
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $this->assertTrue($paquete['filas'][0]['compartidoExcelCompatible']);
        $payload = [];
        foreach ($paquete['filas'] as $indice => $fila) {
            $payload[$fila['key']] = [
                'incluir' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $indice === 0 ? $sala->idSala : '',
                'idTipo' => $tipo->idTipo,
                'idEstado' => $estado->idEstado,
                'confirmarObservaciones' => true,
                'valores' => [
                    'cbi' => 'COMPARTIDO-CBI',
                    'codigoPatrimonial' => $indice === 0 ? 'COMPARTIDO-PAT' : '',
                    'descripcion' => 'Switch compartido', 'serieMedida' => 'SERIE-01',
                    'color' => 'NEGRO', 'otrasEspecificaciones' => '24 puertos', 'referencias' => [],
                ],
            ];
        }

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1);

        $this->assertDatabaseCount('bienes', 1);
        $this->assertDatabaseHas('bienes', [
            'cbi' => 'COMPARTIDO-CBI', 'codigoPatrimonial' => 'COMPARTIDO-PAT',
            'idSala' => $sala->idSala, 'idGrupo' => null,
        ]);
        $this->assertDatabaseCount('grupos', 0);
    }

    public function test_repeticion_compatible_se_importa_como_un_bien_y_deja_trazabilidad_por_aparicion(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa trazabilidad consolidada');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoCompartidoSinGrupos();
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'archivo' => $archivo,
        ])->assertRedirect();

        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $filas = $paquete['filas'];
        $this->assertCount(2, $filas);
        $this->assertTrue($filas[0]['compartidoExcelCompatible']);
        $this->assertSame($filas[0]['filasCompartidasExcel'], $filas[1]['filasCompartidasExcel']);

        $payload = [];
        foreach ($filas as $indice => $fila) {
            $payload[$fila['key']] = [
                'incluir' => true,
                'confirmarObservaciones' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo,
                'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => 'COMPARTIDO-CBI',
                    'codigoPatrimonial' => $indice === 0 ? 'COMPARTIDO-PAT' : '',
                    'descripcion' => 'Switch compartido',
                    'serieMedida' => 'SERIE-01',
                    'color' => 'NEGRO',
                    'otrasEspecificaciones' => '24 puertos',
                    'referencias' => [],
                ],
            ];
        }

        $this->post('/importacion-bienes/importar', [
            'token' => $token,
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1)
            ->assertSessionHas('importacion_bienes_resultado.bienesUnicosIdentificados', 1)
            ->assertSessionHas('importacion_bienes_resultado.aparicionesConsolidadas', 1)
            ->assertSessionHas('importacion_bienes_resultado.conciliacionFilas.reconocidas', 2)
            ->assertSessionHas('importacion_bienes_resultado.conciliacionFilas.importadas', 1)
            ->assertSessionHas('importacion_bienes_resultado.conciliacionFilas.consolidadas', 1)
            ->assertSessionHas('importacion_bienes_resultado.trazabilidad.0.estado', 'importada_correctamente')
            ->assertSessionHas('importacion_bienes_resultado.trazabilidad.1.estado', 'consolidada_con_otro_bien');

        $this->assertDatabaseCount('bienes', 1);
        $this->assertSame(
            DB::table('bienes')->value('idBien'),
            session('importacion_bienes_resultado.trazabilidad.1.idBien')
        );
    }

    public function test_mouse_sin_cbi_ni_codigo_patrimonial_se_importa_con_tipo_confirmado(): void
    {
        [$programa, $sala, , $estado] = $this->crearDestino('Programa mouse sin identificadores');
        $tipo = Tipo::create(['nombre' => 'MOUSE']);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoMouseSinIdentificadores();
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'archivo' => $archivo,
        ])->assertRedirect();

        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $this->assertCount(1, $paquete['filas']);
        $fila = $paquete['filas'][0];
        $payload = [$fila['key'] => [
            'incluir' => true,
            'confirmarObservaciones' => true,
            'idProgramaEstudio' => $programa->idProgramaEstudio,
            'idSala' => $sala->idSala,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'valores' => [
                'cbi' => '', 'codigoPatrimonial' => '', 'descripcion' => 'MOUSE',
                'serieMedida' => '', 'color' => '', 'otrasEspecificaciones' => '', 'referencias' => [],
            ],
        ]];

        $this->post('/importacion-bienes/importar', [
            'token' => $token,
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1)
            ->assertSessionHas('importacion_bienes_resultado.trazabilidad.0.estado', 'importada_correctamente');

        $this->assertDatabaseHas('bienes', [
            'idSala' => $sala->idSala,
            'idTipo' => $tipo->idTipo,
            'idEstado' => $estado->idEstado,
            'cbi' => null,
            'codigoPatrimonial' => null,
            'descripcion' => 'MOUSE',
        ]);
    }

    public function test_dos_mouses_sin_identificadores_iguales_no_se_fusionan_automaticamente(): void
    {
        [$programa, $sala, , $estado] = $this->crearDestino('Programa mouse repetidos sin identificadores');
        $tipo = Tipo::create(['nombre' => 'MOUSE']);
        $marca = Marca::create(['nombre' => 'DELL']);
        $modelo = Modelo::create(['idMarca' => $marca->idMarca, 'nombre' => 'MS116t1']);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoMouseRepetidosSinIdentificadores();
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();

        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $this->assertCount(2, $paquete['filas']);
        $this->assertSame([null, null], array_column($paquete['filas'], 'grupoDetectado'));
        $payload = [];
        foreach ($paquete['filas'] as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio, 'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'idMarca' => $marca->idMarca, 'idModelo' => $modelo->idModelo,
                'valores' => [
                    'cbi' => '', 'codigoPatrimonial' => '', 'descripcion' => 'MOUSE',
                    'serieMedida' => 'MS116t1', 'color' => '', 'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ];
        }

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 2)
            ->assertSessionHas('importacion_bienes_resultado.bienesSinGrupo', 2);

        $this->assertDatabaseCount('bienes', 2);
        $this->assertSame(2, Bien::query()->whereNull('cbi')->whereNull('codigoPatrimonial')->where('descripcion', 'MOUSE')->count());
    }

    public function test_importa_los_29_mouses_piloto_sin_identificadores_en_grupos_independientes(): void
    {
        [$programa, $sala] = $this->crearDestino('Programa mouse piloto sin identificadores');
        $tipo = Tipo::create(['nombre' => 'MOUSE']);
        $estado = Estado::create(['nombre' => 'BUENO']);
        $marcas = [
            'HP' => Marca::create(['nombre' => 'HP']),
            'DELL' => Marca::create(['nombre' => 'DELL']),
        ];
        $modelos = [
            'HP|M-U0010-O' => Modelo::create(['idMarca' => $marcas['HP']->idMarca, 'nombre' => 'M-U0010-O']),
            'HP|MOFYUO' => Modelo::create(['idMarca' => $marcas['HP']->idMarca, 'nombre' => 'MOFYUO']),
            'DELL|MS116T1' => Modelo::create(['idMarca' => $marcas['DELL']->idMarca, 'nombre' => 'MS116T1']),
        ];
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $mousesFuente = [
            [18, 1, 'HP', 'M-U0010-O', 'FCMHHOAKZA1ITF'], [24, 2, 'HP', 'MOFYUO', 'S/S'],
            [30, 3, 'HP', 'MOFYUO', 'FCMHHA0A67991G9'], [36, 4, 'HP', 'MOFYUO', 'FCMHH0AKZA1J69'],
            [42, 5, 'HP', 'MOFYUO', 'FCMHHOA199CMR8'], [48, 6, 'DELL', 'MS116t1', 'CN-0PRDV9-LO300-97P-00X1'],
            [54, 7, 'HP', 'MOFYUO', 'S/N'], [60, 8, 'HP', 'MOFYUO', 'CT: FCMHH0AKZA01SA'],
            [66, 9, 'HP', 'MOFYUO', 'S/N'], [78, 11, 'HP', 'MOFYUO', 'FCMHHOA6799I8Z'],
            [84, 12, 'HP', 'MOFYUO', ' FCMHHOAKZA00N6'], [90, 13, 'HP', 'MOFYUO', 'FCMHHOAKZA0375'],
            [96, 14, 'HP', 'MOFYUO', 'FCMHHOAKZA032V'], [102, 15, 'HP', 'MOFYUO', 'CT: FCMHHOAKZ924Z3'],
            [108, 16, 'HP', 'MOFYUO', 'CT: FCMHHOAKZA00M3'], [114, 17, 'HP', 'MOFYUO', 'CT: FCMHHOAKZA1IS5'],
            [120, 18, 'HP', 'MOFYUO', 'CT: FCMHHOAKZA0GGD'], [126, 19, 'HP', 'MOFYUO', 'S/N'],
            [132, 20, 'HP', 'MOFYUO', 'CT: FCMHHOAKZA1J4U'], [138, 21, 'HP', 'MOFYUO', 'CT: FCMHHOA679916Z'],
            [144, 22, 'HP', 'MOFYUO', 'CT: FCMHHOAKZA1J41'], [150, 23, 'HP', 'MOFYUO', 'CT: FCMHHOA6799182'],
            [156, 24, 'HP', 'MOFYUO', 'CT: FCMHHOAKZA11UR'], [162, 25, 'HP', 'MOFYUO', 'S/N'],
            [168, 26, 'HP', 'MOFYUO', 'CT: FCMHHOA6799188'], [174, 27, 'HP', 'MOFYUO', 'CT: FCMHHOAKZA1J6F'],
            [180, 28, 'HP', 'MOFYUO', 'CT: FCMHH0CQW9LABP'], [186, 29, 'HP', 'MOFYUO', 'CT: FCMHHOAKZA0OLP'],
            [192, 30, 'DELL', 'MS116t1', 'CN-0PRDV9-LQ300-970-01TP'],
        ];
        $filasPiloto = array_map(fn (array $fila) => [
            'grupo' => sprintf('MAQUINA %02d', $fila[1]), 'numero' => (string) $fila[1],
            'cbi' => 'S/N', 'codigoPatrimonial' => 'S/N', 'descripcion' => 'MOUSE',
            'marca' => $fila[2], 'modelo' => $fila[3], 'serieMedida' => $fila[4], 'estado' => '2',
        ], $mousesFuente);
        $archivo = $this->crearArchivoBienesImportacion($filasPiloto);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();

        $paquete = json_decode(Storage::disk('local')->get('importacion-bienes/previews/' . session('importacion_bienes_preview.token') . '.json'), true);
        $this->assertCount(29, $paquete['filas']);
        $payload = [];
        foreach ($paquete['filas'] as $fila) {
            $marca = mb_strtoupper(trim((string) $fila['original']['marcaOriginalFuente']));
            $modelo = mb_strtoupper(trim((string) $fila['original']['modeloOriginalFuente']));
            $payload[$fila['key']] = [
                'incluir' => true, 'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'idMarca' => $marcas[$marca]->idMarca, 'idModelo' => $modelos[$marca . '|' . $modelo]->idModelo,
                'valores' => [
                    'cbi' => 'S/N', 'codigoPatrimonial' => 'S/N', 'descripcion' => 'MOUSE',
                    'serieMedida' => $fila['original']['serieMedida'] ?? '', 'color' => '', 'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ];
        }

        $this->post('/importacion-bienes/importar', [
            'token' => session('importacion_bienes_preview.token'),
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 29)
            ->assertSessionHas('importacion_bienes_resultado.observaciones', 0)
            ->assertSessionHas('importacion_bienes_resultado.errores', 0);

        $bienes = Bien::query()->with('grupos')->where('descripcion', 'MOUSE')->get();
        $this->assertCount(29, $bienes);
        $this->assertSame(29, $bienes->whereNull('cbi')->count());
        $this->assertSame(29, $bienes->whereNull('codigoPatrimonial')->count());
        $this->assertSame(29, DB::table('bien_grupo')->count());
        $this->assertSame(29, Grupo::query()->where('idSala', $sala->idSala)->count());
        $this->assertSame(29, $bienes->pluck('grupos')->flatten()->pluck('idGrupo')->unique()->count());
    }

    public function test_importa_monitores_piloto_sin_identificadores_como_bienes_independientes(): void
    {
        [$programa, $sala] = $this->crearDestino('Programa monitores piloto sin identificadores');
        $tipo = Tipo::create(['nombre' => 'MONITOR']);
        $estado = Estado::create(['nombre' => 'BUENO']);
        $marcas = [
            'LENOVO' => Marca::create(['nombre' => 'LENOVO']),
            'HP' => Marca::create(['nombre' => 'HP']),
        ];
        $modelos = [
            'LENOVO|E2054A / 60DF-AAR1-WW' => Modelo::create(['idMarca' => $marcas['LENOVO']->idMarca, 'nombre' => 'E2054A / 60DF-AAR1-WW']),
            'LENOVO|LT1953 WIDE / 1453-HB1' => Modelo::create(['idMarca' => $marcas['LENOVO']->idMarca, 'nombre' => 'LT1953 Wide / 1453-HB1']),
            'HP|V214A' => Modelo::create(['idMarca' => $marcas['HP']->idMarca, 'nombre' => 'V214A']),
        ];
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoBienesImportacion([
            ['grupo' => 'MAQUINA 09', 'numero' => '64', 'cbi' => 'S/N', 'codigoPatrimonial' => 'S/N', 'descripcion' => 'MONITOR', 'marca' => 'Lenovo', 'modelo' => 'E2054A / 60DF-AAR1-WW', 'serieMedida' => 'VK277829', 'estado' => '2'],
            ['grupo' => 'MAQUINA 27', 'numero' => '172', 'cbi' => 'S/N', 'codigoPatrimonial' => 'S/N', 'descripcion' => 'MONITOR', 'marca' => 'LENOVO', 'modelo' => 'LT1953 Wide / 1453-HB1', 'serieMedida' => 'V124803', 'estado' => '2'],
            ['grupo' => 'MAQUINA 30', 'numero' => '190', 'cbi' => 'S/N', 'codigoPatrimonial' => 'S/N', 'descripcion' => 'MONITOR', 'marca' => 'HP', 'modelo' => 'V214a', 'serieMedida' => 'CNC8222CGV', 'estado' => '2'],
        ]);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $paquete = json_decode(Storage::disk('local')->get('importacion-bienes/previews/' . session('importacion_bienes_preview.token') . '.json'), true);
        $this->assertCount(3, $paquete['filas']);
        $payload = [];
        foreach ($paquete['filas'] as $fila) {
            $marca = mb_strtoupper(trim((string) $fila['original']['marcaOriginalFuente']));
            $modelo = mb_strtoupper(trim((string) $fila['original']['modeloOriginalFuente']));
            $payload[$fila['key']] = [
                'incluir' => true, 'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'idMarca' => $marcas[$marca]->idMarca, 'idModelo' => $modelos[$marca . '|' . $modelo]->idModelo,
                'valores' => [
                    'cbi' => 'S/N', 'codigoPatrimonial' => 'S/N', 'descripcion' => 'MONITOR',
                    'serieMedida' => $fila['original']['serieMedida'] ?? '', 'referencias' => [],
                ],
            ];
        }
        $this->post('/importacion-bienes/importar', [
            'token' => session('importacion_bienes_preview.token'), 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 3)
            ->assertSessionHas('importacion_bienes_resultado.observaciones', 0);

        $this->assertDatabaseCount('bienes', 3);
        $this->assertSame(3, DB::table('bienes')->whereNull('cbi')->whereNull('codigoPatrimonial')->count());
        $this->assertSame(3, DB::table('bien_grupo')->count());
        $this->assertDatabaseHas('bienes', ['idModelo' => $modelos['LENOVO|E2054A / 60DF-AAR1-WW']->idModelo, 'serieMedida' => 'VK277829']);
        $this->assertDatabaseHas('bienes', ['idModelo' => $modelos['LENOVO|LT1953 WIDE / 1453-HB1']->idModelo, 'serieMedida' => 'V124803']);
    }

    public function test_importa_patch_panel_y_silla_sin_identificadores_y_sin_grupo(): void
    {
        [$programa, $sala] = $this->crearDestino('Programa bienes sin grupo piloto');
        $tipoPatch = Tipo::create(['nombre' => 'PATCH PANEL']);
        $tipoSilla = Tipo::create(['nombre' => 'SILLA FIJA DE MADERA']);
        $estado = Estado::create(['nombre' => 'REGULAR']);
        $marcaDixon = Marca::create(['nombre' => 'DIXON']);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoBienesImportacion([
            ['numero' => '201', 'cbi' => 'S/N', 'codigoPatrimonial' => '', 'descripcion' => 'PATCH PANEL ', 'marca' => 'DIXON', 'modelo' => 'S/M', 'serieMedida' => 'S/M', 'estado' => '3'],
            ['numero' => '240', 'cbi' => 'S/N', 'codigoPatrimonial' => '', 'descripcion' => 'SILLA FIJA DE MADERA', 'marca' => 'S/M', 'modelo' => 'S/M', 'serieMedida' => 'BASE DE MADERA', 'estado' => '3'],
        ]);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $paquete = json_decode(Storage::disk('local')->get('importacion-bienes/previews/' . session('importacion_bienes_preview.token') . '.json'), true);
        $this->assertCount(2, $paquete['filas']);
        $payload = [];
        foreach ($paquete['filas'] as $fila) {
            $esPatch = trim((string) $fila['original']['descripcion']) === 'PATCH PANEL';
            $payload[$fila['key']] = [
                'incluir' => true, 'idSala' => $sala->idSala,
                'idTipo' => ($esPatch ? $tipoPatch : $tipoSilla)->idTipo, 'idEstado' => $estado->idEstado,
                'idMarca' => $esPatch ? $marcaDixon->idMarca : null,
                'valores' => [
                    'cbi' => 'S/N', 'codigoPatrimonial' => 'S/N', 'descripcion' => $fila['original']['descripcion'],
                    'serieMedida' => $fila['original']['serieMedida'] ?? '', 'color' => '', 'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ];
        }
        $this->post('/importacion-bienes/importar', [
            'token' => session('importacion_bienes_preview.token'), 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 2)
            ->assertSessionHas('importacion_bienes_resultado.bienesSinGrupo', 2)
            ->assertSessionHas('importacion_bienes_resultado.errores', 0);

        $this->assertDatabaseCount('bienes', 2);
        $this->assertDatabaseCount('grupos', 0);
        $this->assertDatabaseCount('bien_grupo', 0);
        $this->assertDatabaseHas('bienes', ['descripcion' => 'PATCH PANEL', 'cbi' => null, 'codigoPatrimonial' => null, 'idMarca' => $marcaDixon->idMarca, 'idModelo' => null, 'serieMedida' => 'S/M']);
        $this->assertDatabaseHas('bienes', ['descripcion' => 'SILLA FIJA DE MADERA', 'cbi' => null, 'codigoPatrimonial' => null, 'idMarca' => null, 'idModelo' => null, 'serieMedida' => 'BASE DE MADERA']);
        $this->assertDatabaseCount('marcas', 1);
        $this->assertDatabaseCount('modelos', 0);
    }

    public function test_falta_de_estado_original_sigue_requiriendo_revision_y_no_bloquea_por_cbi_vacio(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa estado original pendiente');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoBienesImportacion([
            ['numero' => '1', 'cbi' => '', 'codigoPatrimonial' => '', 'descripcion' => 'Bien con estado no informado', 'marca' => '', 'modelo' => '', 'serieMedida' => '', 'estado' => ''],
        ]);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $fila = json_decode(Storage::disk('local')->get('importacion-bienes/previews/' . session('importacion_bienes_preview.token') . '.json'), true)['filas'][0];
        $payload = [$fila['key'] => [
            'incluir' => true, 'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
            'valores' => ['cbi' => '', 'codigoPatrimonial' => '', 'descripcion' => 'Bien con estado no informado', 'referencias' => []],
        ]];
        $this->post('/importacion-bienes/importar', [
            'token' => session('importacion_bienes_preview.token'), 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.observaciones', 1)
            ->assertSessionHas('importacion_bienes_resultado.creados', 0);
        $this->assertDatabaseCount('bienes', 0);
        $this->assertStringContainsString('estado original del Excel está vacío', session('importacion_bienes_resultado.trazabilidad.0.motivo'));
        $this->assertStringNotContainsString('CBI vacío', session('importacion_bienes_resultado.trazabilidad.0.motivo'));
    }

    public function test_codigo_de_estado_excel_sin_mapeo_requiere_asignacion_especifica_y_no_se_confunde_con_duplicidad(): void
    {
        [$programa, $sala, $tipo] = $this->crearDestino('Programa estado Excel pendiente');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoMouseSinIdentificadores('2');
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();

        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $fila = $paquete['filas'][0];
        $payload = [$fila['key'] => [
            'incluir' => true, 'confirmarObservaciones' => true,
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'idSala' => $sala->idSala,
            'idTipo' => $tipo->idTipo, 'idEstado' => '',
            'valores' => [
                'cbi' => '', 'codigoPatrimonial' => '', 'descripcion' => 'MOUSE',
                'serieMedida' => '', 'color' => '', 'otrasEspecificaciones' => '', 'referencias' => [],
            ],
        ]];

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.errores', 1)
            ->assertSessionHas('importacion_bienes_resultado.trazabilidad.0.estado', 'rechazada_por_validacion');

        $traza = session('importacion_bienes_resultado.trazabilidad.0');
        $this->assertStringContainsString('asigne manualmente el código de estado Excel', $traza['motivo']);
        $this->assertStringNotContainsString('CBI repetido', $traza['motivo']);
        $this->assertDatabaseCount('bienes', 0);
    }

    public function test_mismo_bien_con_salas_destino_distintas_se_bloquea_hasta_unificar_sala(): void
    {
        [$programa, $salaUno, $tipo, $estado] = $this->crearDestino('Programa salas compartido');
        $salaDos = Sala::create(['idProgramaEstudio' => $programa->idProgramaEstudio, 'nombre' => 'Sala alternativa']);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoCompartidoSinGrupos();
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $payload = [];
        foreach ($paquete['filas'] as $indice => $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $indice === 0 ? $salaUno->idSala : $salaDos->idSala,
                'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado, 'confirmarObservaciones' => true,
                'valores' => [
                    'cbi' => 'COMPARTIDO-CBI', 'codigoPatrimonial' => 'COMPARTIDO-PAT',
                    'descripcion' => 'Switch compartido', 'serieMedida' => 'SERIE-01',
                    'color' => 'NEGRO', 'otrasEspecificaciones' => '24 puertos', 'referencias' => [],
                ],
            ];
        }

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 0)
            ->assertSessionHas('importacion_bienes_resultado.errores', 0)
            ->assertSessionHas('importacion_bienes_resultado.observaciones', 2)
            ->assertSessionHas('importacion_bienes_resultado.detalle.0.categoria', 'advertencia');

        $this->assertDatabaseCount('bienes', 0);
        $this->assertDatabaseCount('grupos', 0);

        $miembros = $paquete['filas'][0]['filasCompartidasExcel'];
        sort($miembros, SORT_STRING);
        $resolucion = [implode('|', $miembros) => ['idSala' => $salaDos->idSala, 'grupos' => []]];
        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'resoluciones_json' => json_encode($resolucion, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1);
        $this->assertDatabaseHas('bienes', ['cbi' => 'COMPARTIDO-CBI', 'idSala' => $salaDos->idSala]);
        $this->assertDatabaseCount('bienes', 1);
        $this->assertDatabaseCount('grupos', 0);
    }

    public function test_mismo_codigo_patrimonial_complementa_cbi_ausente_desde_otra_fila(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa complemento CBI');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoIdentidadesCompartidas([
            ['cbi' => '', 'patrimonial' => 'PAT-COMPARTIDO'],
            ['cbi' => 'CBI-COMPLEMENTADO', 'patrimonial' => 'PAT-COMPARTIDO'],
        ]);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $payload = [];
        foreach ($paquete['filas'] as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'confirmarObservaciones' => true,
                'valores' => [
                    'cbi' => $fila['original']['cbi'] ?? '', 'codigoPatrimonial' => 'PAT-COMPARTIDO',
                    'descripcion' => 'Monitor compartido', 'serieMedida' => 'SERIE-1',
                    'color' => 'NEGRO', 'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ];
        }

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1);

        $this->assertDatabaseCount('bienes', 1);
        $this->assertDatabaseHas('bienes', ['cbi' => 'CBI-COMPLEMENTADO', 'codigoPatrimonial' => 'PAT-COMPARTIDO']);
    }

    public function test_mismo_cbi_complementa_codigo_patrimonial_s_n_sin_fusionar_por_el_marcador(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa marcador patrimonial');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoIdentidadesCompartidas([
            ['cbi' => 'CBI-MARCADOR', 'patrimonial' => 'S/N'],
            ['cbi' => 'CBI-MARCADOR', 'patrimonial' => 'PAT-REAL'],
        ]);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $payload = [];
        foreach ($paquete['filas'] as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'confirmarObservaciones' => true,
                'valores' => [
                    'cbi' => 'CBI-MARCADOR', 'codigoPatrimonial' => $fila['original']['codigoPatrimonial'] ?? '',
                    'descripcion' => 'Router', 'serieMedida' => 'SERIE-1', 'color' => '',
                    'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ];
        }

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1);

        $this->assertDatabaseCount('bienes', 1);
        $this->assertDatabaseHas('bienes', ['cbi' => 'CBI-MARCADOR', 'codigoPatrimonial' => 'PAT-REAL']);
    }

    public function test_repeticiones_a_traves_de_bloques_se_consolidan_y_filas_sin_identificadores_no(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa bloques importación');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoCompartidoEnBloques();
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $this->assertCount(2, $paquete['filas']);
        $this->assertSame(1, $paquete['filas'][0]['bloqueOrigen']);
        $this->assertSame(2, $paquete['filas'][1]['bloqueOrigen']);
        $payload = [];
        foreach ($paquete['filas'] as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'confirmarObservaciones' => true,
                'valores' => [
                    'cbi' => $fila['original']['cbi'], 'codigoPatrimonial' => 'PAT-BLOQUES',
                    'descripcion' => 'Monitor por bloques', 'serieMedida' => 'SERIE-BLOQUES',
                    'color' => '', 'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ];
        }

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1);
        $this->assertDatabaseCount('bienes', 1);

        $archivoSinIds = $this->crearArchivoIdentidadesCompartidas([
            ['cbi' => '', 'patrimonial' => ''], ['cbi' => 'S/N', 'patrimonial' => 'S/N'],
        ]);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivoSinIds,
        ])->assertRedirect();
        $tokenSinIds = session('importacion_bienes_preview.token');
        $paqueteSinIds = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$tokenSinIds}.json"), true);
        $payloadSinIds = [];
        foreach ($paqueteSinIds['filas'] as $indice => $fila) {
            $payloadSinIds[$fila['key']] = [
                'incluir' => true, 'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'confirmarObservaciones' => true,
                'valores' => [
                    'cbi' => '', 'codigoPatrimonial' => '', 'descripcion' => 'Bien sin identificador ' . $indice,
                    'serieMedida' => '', 'color' => '', 'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ];
        }
        $this->post('/importacion-bienes/importar', [
            'token' => $tokenSinIds, 'filas_json' => json_encode($payloadSinIds, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 2);
        $this->assertDatabaseCount('bienes', 3);
    }

    public function test_identificadores_validos_contradictorios_no_se_fusionan(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa conflicto identidad');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoIdentidadesCompartidas([
            ['cbi' => 'CBI-UNO', 'patrimonial' => 'PAT-CONFLICTO'],
            ['cbi' => 'CBI-DOS', 'patrimonial' => 'PAT-CONFLICTO'],
        ]);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $payload = [];
        foreach ($paquete['filas'] as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'confirmarObservaciones' => true,
                'valores' => [
                    'cbi' => $fila['original']['cbi'], 'codigoPatrimonial' => 'PAT-CONFLICTO',
                    'descripcion' => 'Monitor compartido', 'serieMedida' => 'SERIE-1',
                    'color' => 'NEGRO', 'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ];
        }

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 0)
            ->assertSessionHas('importacion_bienes_resultado.errores', 2);

        $this->assertDatabaseCount('bienes', 0);
    }

    public function test_atributo_fisico_contradictorio_se_muestra_y_no_bloquea_bienes_independientes(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa atributo contradictorio');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoConGrupos([[
            'grupo' => 'MAQUINA 51', 'cbis' => ['ATTR-REPETIDO', 'ATTR-REPETIDO', 'ATTR-INDEPENDIENTE'],
        ]]);
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $filas = $paquete['filas'];
        $repetidas = array_values(array_filter($filas, fn ($fila) => $fila['original']['cbi'] === 'ATTR-REPETIDO'));
        $this->assertCount(2, $repetidas);
        $this->assertFalse($repetidas[0]['conflictoIdentidadExcel']);
        $payload = [];
        foreach ($filas as $fila) {
            $repetida = $fila['original']['cbi'] === 'ATTR-REPETIDO';
            $payload[$fila['key']] = [
                'incluir' => true, 'confirmarObservaciones' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio, 'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => $fila['original']['cbi'], 'codigoPatrimonial' => '',
                    'descripcion' => $repetida ? 'Bien con serie contradictoria' : 'Bien independiente válido',
                    'serieMedida' => $repetida ? (end($repetidas)['key'] === $fila['key'] ? 'SERIE-B' : 'SERIE-A') : '',
                    'color' => '', 'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ];
        }

        $this->post('/importacion-bienes/importar', [
            'token' => $token, 'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1)
            ->assertSessionHas('importacion_bienes_resultado.errores', 2);

        $this->assertDatabaseCount('bienes', 1);
        $this->assertDatabaseHas('bienes', ['cbi' => 'ATTR-INDEPENDIENTE', 'descripcion' => 'Bien independiente válido']);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'ATTR-REPETIDO']);
    }

    public function test_bien_existente_por_codigo_patrimonial_no_recibe_nuevo_grupo(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa bien existente');
        $grupoExistente = Grupo::create(['idSala' => $sala->idSala, 'nombre' => 'Grupo original', 'st_registro' => true]);
        $bien = Bien::create([
            'idSala' => $sala->idSala, 'idGrupo' => $grupoExistente->idGrupo,
            'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
            'cbi' => 'CBI-ANTERIOR', 'codigoPatrimonial' => 'PAT-EXISTENTE',
            'descripcion' => 'Descripción original', 'st_registro' => true,
        ]);
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoConGrupos([['grupo' => 'Grupo nuevo', 'cbis' => ['CBI-EXCEL-DIFERENTE']]]);
        $filas = (new ImportadorBienesExcel())->leer($archivo->getPathname())['filas'];
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $fila = $filas[0];
        $payload = [$fila['key'] => [
            'incluir' => true, 'confirmarObservaciones' => true,
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'idSala' => $sala->idSala,
            'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
            'valores' => [
                'cbi' => 'CBI-EXCEL-DIFERENTE', 'codigoPatrimonial' => 'PAT-EXISTENTE',
                'descripcion' => 'Descripción Excel', 'referencias' => [],
            ],
        ]];

        $this->post('/importacion-bienes/importar', [
            'token' => session('importacion_bienes_preview.token'),
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 0)
            ->assertSessionHas('importacion_bienes_resultado.duplicados', 1);

        $this->assertDatabaseCount('bienes', 1);
        $this->assertSame('Descripción original', $bien->fresh()->descripcion);
        $this->assertSame([$grupoExistente->idGrupo], $bien->grupos()->pluck('grupos.idGrupo')->all());
        $this->assertDatabaseMissing('grupos', ['idSala' => $sala->idSala, 'nombre' => 'Grupo nuevo']);
    }

    public function test_exportacion_deja_trazabilidad_de_filas_compartidas_sin_marcarlas_como_error(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa exportar bien compartido');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoBienCompartido();
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $token = session('importacion_bienes_preview.token');
        $paquete = json_decode(Storage::disk('local')->get("importacion-bienes/previews/{$token}.json"), true);
        $payload = [];
        foreach ($paquete['filas'] as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true,
                'seleccionada' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo,
                'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => 'SHARED-CBI-01', 'codigoPatrimonial' => 'SHARED-PAT-01',
                    'descripcion' => 'Switch compartido', 'serieMedida' => 'SERIE-01',
                    'color' => 'NEGRO', 'otrasEspecificaciones' => '24 puertos', 'referencias' => [],
                ],
            ];
        }

        $miembros = $paquete['filas'][0]['filasCompartidasExcel'];
        sort($miembros, SORT_STRING);
        $resolucion = [implode('|', $miembros) => [
            'idSala' => $sala->idSala,
            'grupos' => [
                ['tipo' => 'nombre', 'valor' => 'MAQUINA 01'],
                ['tipo' => 'nombre', 'valor' => 'MAQUINA 02'],
            ],
        ]];

        $respuesta = $this->post('/importacion-bienes/exportar', [
            'token' => $token,
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'resoluciones_json' => json_encode($resolucion, JSON_UNESCAPED_UNICODE),
            'exportar' => 'seleccionadas',
        ])->assertOk();
        $ruta = tempnam(sys_get_temp_dir(), 'inventra-export-compartido-');
        $this->archivosTemporales[] = $ruta;
        file_put_contents($ruta, $respuesta->streamedContent());
        $libro = IOFactory::load($ruta);
        try {
            $hoja = $libro->getActiveSheet();
            $this->assertStringContainsString('fila principal', $hoja->getCell('Z2')->getValue());
            $this->assertStringContainsString('MAQUINA 01, MAQUINA 02', $hoja->getCell('Z2')->getValue());
            $this->assertStringContainsString('asociación adicional', $hoja->getCell('Z3')->getValue());
            $this->assertStringNotContainsString('Error', $hoja->getCell('Y2')->getValue());
            $this->assertStringNotContainsString('Error', $hoja->getCell('Y3')->getValue());
        } finally {
            $libro->disconnectWorksheets();
        }
    }

    public function test_no_crea_grupos_para_filas_excluidas_o_sin_sala_valida(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa sin grupo vacio');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);

        $archivoExcluido = $this->crearArchivoConGrupos([['grupo' => 'MAQUINA 03', 'cbis' => ['GRUPO-201']]]);
        $filaExcluida = (new ImportadorBienesExcel())->leer($archivoExcluido->getPathname())['filas'][0];
        $this->post('/importacion-bienes/previsualizar', ['idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivoExcluido])->assertRedirect();
        $this->post('/importacion-bienes/importar', [
            'token' => session('importacion_bienes_preview.token'),
            'filas_json' => json_encode([$filaExcluida['key'] => ['incluir' => false, 'valores' => []]]),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.gruposCreados', 0);
        $this->assertDatabaseCount('grupos', 0);

        $archivoSinSala = $this->crearArchivoConGrupos([['grupo' => 'MAQUINA 04', 'cbis' => ['GRUPO-202']]]);
        $filaSinSala = (new ImportadorBienesExcel())->leer($archivoSinSala->getPathname())['filas'][0];
        $this->post('/importacion-bienes/previsualizar', ['idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivoSinSala])->assertRedirect();
        $this->post('/importacion-bienes/importar', [
            'token' => session('importacion_bienes_preview.token'),
            'filas_json' => json_encode([$filaSinSala['key'] => [
                'incluir' => true, 'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => ['cbi' => 'GRUPO-202', 'descripcion' => 'Sin sala', 'referencias' => []],
            ]]),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.gruposCreados', 0)
            ->assertSessionHas('importacion_bienes_resultado.gruposPendientesRevision', 1);
        $this->assertDatabaseCount('grupos', 0);
        $this->assertDatabaseCount('bienes', 0);
        $this->assertNotNull($sala);
    }

    public function test_grupo_inactivo_o_eliminado_no_se_reactiva_ni_duplica(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa grupo inactivo');
        $grupo = Grupo::create(['idSala' => $sala->idSala, 'nombre' => 'MAQUINA 08', 'st_registro' => false]);
        $grupoEliminado = Grupo::create(['idSala' => $sala->idSala, 'nombre' => 'MAQUINA 09', 'st_registro' => true]);
        $grupoEliminado->delete();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoConGrupos([
            ['grupo' => 'MAQUINA 08', 'cbis' => ['GRUPO-801']],
            ['grupo' => 'MAQUINA 09', 'cbis' => ['GRUPO-901']],
        ]);
        $filas = (new ImportadorBienesExcel())->leer($archivo->getPathname())['filas'];
        $this->post('/importacion-bienes/previsualizar', ['idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo])->assertRedirect();
        $payload = [];
        foreach ($filas as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'confirmarObservaciones' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio, 'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => ['cbi' => $fila['original']['cbi'], 'descripcion' => $fila['original']['descripcion'], 'referencias' => []],
            ];
        }
        $this->post('/importacion-bienes/importar', [
            'token' => session('importacion_bienes_preview.token'),
            'filas_json' => json_encode($payload),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 0)
            ->assertSessionHas('importacion_bienes_resultado.errores', 2)
            ->assertSessionHas('importacion_bienes_resultado.gruposPendientesRevision', 2);

        $this->assertDatabaseCount('grupos', 2);
        $this->assertDatabaseHas('grupos', ['idGrupo' => $grupo->idGrupo, 'st_registro' => false]);
        $this->assertNotNull(Grupo::withTrashed()->findOrFail($grupoEliminado->idGrupo)->deleted_at);
        $this->assertDatabaseCount('bienes', 0);
    }

    public function test_fallo_de_importacion_retrocede_grupo_y_bienes_de_la_transaccion(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa rollback de grupos');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoConGrupos([['grupo' => 'MAQUINA 05', 'cbis' => ['GRUPO-301', 'GRUPO-302']]]);
        $filas = (new ImportadorBienesExcel())->leer($archivo->getPathname())['filas'];
        $this->post('/importacion-bienes/previsualizar', ['idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo])->assertRedirect();
        $payload = [];
        foreach ($filas as $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'confirmarObservaciones' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => ['cbi' => $fila['original']['cbi'], 'descripcion' => $fila['original']['descripcion'], 'referencias' => []],
            ];
        }
        $intentos = 0;
        DB::listen(function (QueryExecuted $query) use (&$intentos) {
            if (str_starts_with(strtolower(ltrim($query->sql)), 'insert into "bienes"') && ++$intentos === 2) {
                throw new QueryException('sqlite', $query->sql, $query->bindings, new PDOException('fallo de prueba'));
            }
        });

        $this->post('/importacion-bienes/importar', [
            'token' => session('importacion_bienes_preview.token'),
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect();

        $this->assertDatabaseCount('bienes', 0);
        $this->assertDatabaseCount('grupos', 0);
        $this->assertDatabaseCount('referencias_historicas_bien', 0);
    }

    public function test_error_de_un_grupo_no_impide_importar_una_fila_valida_de_otro_grupo(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa importacion parcial grupos');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivoConGrupos([
            ['grupo' => 'MAQUINA 06', 'cbis' => ['GRUPO-601']],
            ['grupo' => 'MAQUINA 07', 'cbis' => ['GRUPO-701']],
        ]);
        $filas = (new ImportadorBienesExcel())->leer($archivo->getPathname())['filas'];
        $this->post('/importacion-bienes/previsualizar', ['idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo])->assertRedirect();
        $payload = [];
        foreach ($filas as $indice => $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'confirmarObservaciones' => true,
                'idProgramaEstudio' => $programa->idProgramaEstudio, 'idSala' => $sala->idSala,
                'idTipo' => $tipo->idTipo, 'idEstado' => $indice === 0 ? 999999 : $estado->idEstado,
                'valores' => ['cbi' => $fila['original']['cbi'], 'descripcion' => $fila['original']['descripcion'], 'referencias' => []],
            ];
        }
        $this->post('/importacion-bienes/importar', [
            'token' => session('importacion_bienes_preview.token'),
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.creados', 1)
            ->assertSessionHas('importacion_bienes_resultado.errores', 1)
            ->assertSessionHas('importacion_bienes_resultado.gruposCreados', 1)
            ->assertSessionHas('importacion_bienes_resultado.gruposPendientesRevision', 1);

        $this->assertDatabaseHas('bienes', ['cbi' => 'GRUPO-701']);
        $this->assertDatabaseMissing('bienes', ['cbi' => 'GRUPO-601']);
        $this->assertDatabaseHas('grupos', ['idSala' => $sala->idSala, 'nombre' => 'MAQUINA 07']);
        $this->assertDatabaseMissing('grupos', ['idSala' => $sala->idSala, 'nombre' => 'MAQUINA 06']);
    }

    public function test_importa_bien_sin_grupo_sin_alterar_su_comportamiento(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino('Programa bien sin grupo');
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivo(['SIN-GRUPO-01']);
        $fila = (new ImportadorBienesExcel())->leer($archivo->getPathname())['filas'][0];
        $this->post('/importacion-bienes/previsualizar', ['idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo])->assertRedirect();
        $this->post('/importacion-bienes/importar', [
            'token' => session('importacion_bienes_preview.token'),
            'filas_json' => json_encode([$fila['key'] => [
                'incluir' => true, 'confirmarObservaciones' => true, 'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => ['cbi' => 'SIN-GRUPO-01', 'descripcion' => 'Sin grupo', 'referencias' => []],
            ]]),
        ])->assertRedirect()->assertSessionHas('importacion_bienes_resultado.bienesSinGrupo', 1);
        $this->assertDatabaseHas('bienes', ['cbi' => 'SIN-GRUPO-01', 'idGrupo' => null]);
        $this->assertDatabaseCount('grupos', 0);
    }

    public function test_exporta_filas_seleccionadas_con_codigos_con_ceros_como_texto(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivo(['00006101', '00006102']);
        $filas = (new ImportadorBienesExcel())->leer($archivo->getPathname())['filas'];
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();
        $payload = [];
        foreach ($filas as $indice => $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'seleccionada' => $indice === 0,
                'idProgramaEstudio' => $programa->idProgramaEstudio,
                'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => $fila['original']['cbi'], 'codigoPatrimonial' => '0000700' . $indice,
                    'descripcion' => 'ExportaciÃ³n de prueba ' . $indice, 'serieMedida' => '', 'color' => '',
                    'otrasEspecificaciones' => '', 'referencias' => [2025 => '0000088' . $indice, 2024 => '', 2023 => ''],
                ],
            ];
        }
        $respuesta = $this->post('/importacion-bienes/exportar', [
            'token' => session('importacion_bienes_preview.token'),
            'filas_json' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'exportar' => 'seleccionadas',
        ])->assertOk();
        $contenido = $respuesta->streamedContent();
        $this->assertStringStartsWith('PK', $contenido);
        $ruta = tempnam(sys_get_temp_dir(), 'inventra-export-test-');
        $this->archivosTemporales[] = $ruta;
        file_put_contents($ruta, $contenido);
        $libro = IOFactory::load($ruta);
        try {
            $hoja = $libro->getActiveSheet();
            $this->assertSame('00006101', $hoja->getCell('K2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $hoja->getCell('K2')->getDataType());
            $this->assertSame('00007000', $hoja->getCell('M2')->getValue());
            $this->assertSame('PAT-0', $hoja->getCell('AA2')->getValue());
            $this->assertSame('1', $hoja->getCell('AB2')->getValue());
            $this->assertSame('1', $hoja->getCell('AC2')->getValue());
            $this->assertSame(null, $hoja->getCell('K3')->getValue());
        } finally {
            $libro->disconnectWorksheets();
        }
    }

    public function test_exportacion_rechaza_programa_ajeno_manipulado_por_coordinador(): void
    {
        [$autorizado] = $this->crearDestino('Programa propio');
        [$ajeno, $salaAjena, $tipo, $estado] = $this->crearDestino('Programa ajeno');
        $personal = \App\Models\Personal::create([
            'nombre' => 'Coordinador exportacion', 'apellido' => 'Prueba', 'dni' => '70000003', 'st_registro' => true,
        ]);
        $coordinador = $this->createUserForPersonal($personal, 'Coordinador de Area', [$autorizado->idProgramaEstudio]);
        $this->withAuthenticatedSession(['idUsuario' => $coordinador->idUsuario]);
        $archivo = $this->crearArchivo(['00007101']);
        $fila = (new ImportadorBienesExcel())->leer($archivo->getPathname())['filas'][0];
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $autorizado->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();

        $this->post('/importacion-bienes/exportar', [
            'token' => session('importacion_bienes_preview.token'), 'exportar' => 'todo',
            'filas_json' => json_encode([$fila['key'] => [
                'incluir' => true, 'idProgramaEstudio' => $ajeno->idProgramaEstudio,
                'idSala' => $salaAjena->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => ['cbi' => '00007101', 'descripcion' => 'Prueba', 'referencias' => []],
            ]]),
        ])->assertForbidden();
    }

    public function test_exporta_errores_con_su_motivo_y_texto_seguro(): void
    {
        [$programa, $sala, $tipo, $estado] = $this->crearDestino();
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivo(['00008101', '00008102']);
        [$fila, $filaMalformada] = (new ImportadorBienesExcel())->leer($archivo->getPathname())['filas'];
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();

        $respuesta = $this->post('/importacion-bienes/exportar', [
            'token' => session('importacion_bienes_preview.token'), 'exportar' => 'errores',
            'filas_json' => json_encode([
                $fila['key'] => [
                    'incluir' => true, 'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                    'valores' => [
                        'cbi' => str_repeat('9', 21), 'codigoPatrimonial' => '0000-S/C',
                        'descripcion' => 'Fila con código demasiado largo', 'referencias' => [2025 => '0000123'],
                    ],
                ],
                $filaMalformada['key'] => [
                    'incluir' => true, 'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                    'valores' => ['cbi' => ['texto manipulado'], 'descripcion' => 'Dato malformado', 'referencias' => []],
                ],
            ]),
        ])->assertOk();
        $contenido = $respuesta->streamedContent();
        $ruta = tempnam(sys_get_temp_dir(), 'inventra-export-error-');
        $this->archivosTemporales[] = $ruta;
        file_put_contents($ruta, $contenido);
        $libro = IOFactory::load($ruta);
        try {
            $hoja = $libro->getActiveSheet();
            $this->assertSame('Error', $hoja->getCell('Y2')->getValue());
            $this->assertStringContainsString('cbi supera 20 caracteres', (string) $hoja->getCell('Z2')->getValue());
            $this->assertSame('0000-S/C', $hoja->getCell('M2')->getValue());
            $this->assertSame('Error', $hoja->getCell('Y3')->getValue());
            $this->assertStringContainsString('cbi debe ser texto', (string) $hoja->getCell('Z3')->getValue());
            $this->assertSame('["texto manipulado"]', $hoja->getCell('L3')->getValue());
        } finally {
            $libro->disconnectWorksheets();
        }
    }

    private function crearDestino(string $nombre = 'Programa importación')
    {
        $institucion = Institucion::create(['ruc' => (string) random_int(10000000000, 99999999999), 'nombre' => 'Institución importación ' . uniqid()]);
        $programa = Programa_Estudio::create(['idInstitucion' => $institucion->idInstitucion, 'nombre' => $nombre . ' ' . uniqid()]);
        $sala = Sala::create(['idProgramaEstudio' => $programa->idProgramaEstudio, 'nombre' => 'Sala importación ' . uniqid()]);
        $tipo = Tipo::create(['nombre' => 'Tipo importación ' . uniqid()]);
        $estado = Estado::create(['nombre' => 'Estado importación ' . uniqid()]);

        return [$programa, $sala, $tipo, $estado];
    }

    private function prepararImportacion(array $cbis, $programa, $sala, $tipo, $estado): array
    {
        $this->withAuthenticatedSession(['nomRol' => 'Administrador']);
        $archivo = $this->crearArchivo($cbis);
        $filas = (new ImportadorBienesExcel())->leer($archivo->getPathname(), ['MODULO I'])['filas'];
        $this->post('/importacion-bienes/previsualizar', [
            'idProgramaEstudio' => $programa->idProgramaEstudio, 'archivo' => $archivo,
        ])->assertRedirect();

        $token = session('importacion_bienes_preview.token');
        $payload = [];
        foreach ($filas as $indice => $fila) {
            $payload[$fila['key']] = [
                'incluir' => true, 'confirmarObservaciones' => true,
                'idSala' => $sala->idSala, 'idTipo' => $tipo->idTipo, 'idEstado' => $estado->idEstado,
                'valores' => [
                    'cbi' => $fila['original']['cbi'], 'codigoPatrimonial' => '',
                    'descripcion' => 'Bien importado ' . $indice, 'serieMedida' => '', 'color' => '',
                    'otrasEspecificaciones' => '', 'referencias' => [],
                ],
            ];
        }

        return [$token, $payload, $filas];
    }

    private function crearArchivo(array $cbis, array $hojasExtras = []): UploadedFile
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('MODULO I');
        $encabezados = ['Nº', '2025', '2024', '2023', 'CODIGO PATRIMONIAL', 'DESCRIPCIÓN DEL BIEN', 'CBI', 'MARCA', 'MODELO', 'SERIE/MEDIDA', 'ESTADO', 'COLOR', 'OTRAS ESPECIFICACIONES'];
        foreach ($encabezados as $indice => $valor) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '1', $valor);
        }
        foreach ($cbis as $indice => $cbi) {
            $row = $indice + 2;
            $valores = [(string) ($indice + 1), '000045', 'S/C', '', 'PAT-' . $indice, 'Bien importado ' . $indice, $cbi, '', '', '', '3', 'AZUL', ''];
            foreach ($valores as $columna => $valor) {
                $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($columna + 1) . $row, $valor, DataType::TYPE_STRING);
            }
        }

        foreach ($hojasExtras as $nombreHoja) {
            $hojaExtra = $libro->createSheet();
            $hojaExtra->setTitle($nombreHoja);
            foreach ($encabezados as $indice => $valor) {
                $hojaExtra->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '1', $valor);
            }
            $valores = ['1', '000045', 'S/C', '', 'PAT-HIST', 'Registro histórico', '00009999', '', '', '', '3', '', ''];
            foreach ($valores as $columna => $valor) {
                $hojaExtra->setCellValueExplicit(Coordinate::stringFromColumnIndex($columna + 1) . '2', $valor, DataType::TYPE_STRING);
            }
        }

        $base = tempnam(sys_get_temp_dir(), 'inventra-import-test-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();
        $this->archivosTemporales[] = $ruta;

        return new UploadedFile($ruta, 'inventario-prueba.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function crearArchivoBloqueDosCodPatr(): UploadedFile
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('lab 01 2026');
        foreach (['NRO', 'CBI', 'DESCRIPCION DEL BIEN'] as $indice => $encabezado) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '1', $encabezado);
        }

        $encabezados = ['NRO', 'INV 2025', 'INV 2024', 'INV 2023', 'COD. PATR.', 'CBI', 'DESCRIPCION DEL BIEN', 'MARCA', 'MODELO', 'SERIE/MEDIDA', 'ESTADO', 'OTRAS ESPECIFICACIONES'];
        foreach ($encabezados as $indice => $encabezado) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '195', $encabezado);
        }

        $filas = [
            196 => [1, '', '', '', 53874, 266590, 'MONITOR', '', '', '', 2, ''],
            197 => [2, '', '', '', 53879, 266584, 'MONITOR', '', '', '', 2, ''],
            198 => [3, '', '', '', 882225250396, 267782, 'MONITOR', '', '', '', 2, ''],
            201 => [4, '', '', '', 'S/N', 'S/N', 'MONITOR SIN IDENTIFICADORES', '', '', '', 2, ''],
            202 => [5, '', '', '', 53880, 'S/N', 'MONITOR', '', '', '', 2, ''],
            203 => [6, '', '', '', 53823, 267826, 'MONITOR', '', '', '', 2, ''],
            204 => [7, '', '', '', 53787, 266492, 'MONITOR', '', '', '', 2, ''],
            205 => [8, '', '', '', 'S/N', 266511, 'MONITOR', '', '', '', 2, ''],
            206 => [9, '', '', '', 'S/N', 266381, 'MONITOR', '', '', '', 2, ''],
        ];
        foreach ($filas as $numeroFila => $valores) {
            foreach ($valores as $indice => $valor) {
                $celda = Coordinate::stringFromColumnIndex($indice + 1) . $numeroFila;
                if (is_int($valor)) {
                    $hoja->setCellValue($celda, $valor);
                } else {
                    $hoja->setCellValueExplicit($celda, (string) $valor, DataType::TYPE_STRING);
                }
            }
        }

        $base = tempnam(sys_get_temp_dir(), 'inventra-bloque-cod-patr-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();
        $this->archivosTemporales[] = $ruta;

        return new UploadedFile($ruta, 'bloque-cod-patr.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function crearArchivoBienesImportacion(array $filas): UploadedFile
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('MODULO I');
        $encabezados = ['N°', 'CODIGO PATRIMONIAL', 'CBI', 'DESCRIPCION DEL BIEN', 'MARCA', 'MODELO', 'SERIE/MEDIDA', 'ESTADO', 'OTRAS ESPECIFICACIONES'];
        foreach ($encabezados as $indice => $valor) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '1', $valor);
        }

        $numeroFila = 2;
        foreach ($filas as $indice => $fila) {
            if (!empty($fila['grupo'])) {
                $hoja->setCellValue('D' . $numeroFila++, (string) $fila['grupo']);
            }
            $valores = [
                $fila['numero'] ?? (string) ($indice + 1), $fila['codigoPatrimonial'] ?? '', $fila['cbi'] ?? '',
                $fila['descripcion'] ?? '', $fila['marca'] ?? '', $fila['modelo'] ?? '', $fila['serieMedida'] ?? '',
                $fila['estado'] ?? '', $fila['otrasEspecificaciones'] ?? '',
            ];
            foreach ($valores as $columna => $valor) {
                $hoja->setCellValueExplicit(
                    Coordinate::stringFromColumnIndex($columna + 1) . $numeroFila,
                    (string) $valor,
                    DataType::TYPE_STRING
                );
            }
            $numeroFila++;
        }

        $base = tempnam(sys_get_temp_dir(), 'inventra-sin-identificadores-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();
        $this->archivosTemporales[] = $ruta;

        return new UploadedFile($ruta, 'bienes-sin-identificadores.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function crearArchivoMouseSinIdentificadores(string $estadoExcel = '3'): UploadedFile
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('MODULO I');
        $encabezados = ['NRO', 'CBI', 'CODIGO PATRIMONIAL', 'DESCRIPCION DEL BIEN', 'MARCA', 'MODELO', 'SERIE/MEDIDA', 'ESTADO'];
        foreach ($encabezados as $indice => $texto) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '1', $texto);
        }
        $valores = ['1', '', '', 'MOUSE', 'S/M', 'S/M', 'S/N', $estadoExcel];
        foreach ($valores as $indice => $valor) {
            $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($indice + 1) . '2', $valor, DataType::TYPE_STRING);
        }
        $base = tempnam(sys_get_temp_dir(), 'inventra-mouse-sin-id-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();
        $this->archivosTemporales[] = $ruta;

        return new UploadedFile($ruta, 'mouse-sin-identificadores.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function crearArchivoBienCompartido(
        array $nombresGrupos = ['MAQUINA 01', 'MAQUINA 02'],
        array $especificaciones = []
    ): UploadedFile
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('MODULO I');
        $encabezados = ['NRO', 'CBI', 'CODIGO PATRIMONIAL', 'DESCRIPCION DEL BIEN', 'SERIE/MEDIDA', 'COLOR', 'OTRAS ESPECIFICACIONES'];
        foreach ($encabezados as $indice => $texto) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '1', $texto);
        }
        $fila = 2;
        foreach ($nombresGrupos as $indice => $grupo) {
            $hoja->setCellValue('D' . $fila++, $grupo);
            $valores = ['' . ($indice + 1), 'SHARED-CBI-01', 'SHARED-PAT-01', 'Switch compartido', 'SERIE-01', 'NEGRO', $especificaciones[$indice] ?? '24 puertos'];
            foreach ($valores as $columna => $valor) {
                $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($columna + 1) . $fila, $valor, DataType::TYPE_STRING);
            }
            $fila++;
        }
        $base = tempnam(sys_get_temp_dir(), 'inventra-import-compartido-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();
        $this->archivosTemporales[] = $ruta;

        return new UploadedFile($ruta, 'bienes-compartidos.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function crearArchivoCasoCbi266492(): UploadedFile
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('lab 01 2026');
        $encabezados = ['N°', '2025', '2024', '2023', 'COD. PATRI.', 'CBI', 'DESCRIPCIÓN DEL BIEN', 'MARCA', 'MODELO', 'SERIE/MEDIDA', 'ESTADO', 'OTRAS ESPECIFICACIONES'];
        foreach ($encabezados as $indice => $texto) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '14', $texto);
        }
        foreach ([122 => 'MAQUINA 19', 140 => 'MAQUINA 22'] as $fila => $grupo) {
            $hoja->setCellValue('A' . $fila, $grupo);
        }
        foreach ([
            123 => ['1', '44766', '26909', '39475', '53787', '266492', 'CASE', 'CASE', 'HP PRODESK 600 G3 SFF', '', '2', 'Especificacion secundaria A'],
            141 => ['2', '44767', '26910', '39476', '53787', '266492', 'CASE', 'CASE', 'HP PRODESK 600 G3 SFF', '', '2', 'Especificacion secundaria B'],
        ] as $fila => $valores) {
            foreach ($valores as $columna => $valor) {
                $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($columna + 1) . $fila, $valor, DataType::TYPE_STRING);
            }
        }
        $base = tempnam(sys_get_temp_dir(), 'inventra-regresion-266492-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();
        $this->archivosTemporales[] = $ruta;

        return new UploadedFile($ruta, 'lab01-caso-regresion.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function crearArchivoMouseRepetidosSinIdentificadores(): UploadedFile
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('MODULO I');
        $encabezados = ['NRO', 'CBI', 'CODIGO PATRIMONIAL', 'DESCRIPCION DEL BIEN', 'MARCA', 'MODELO', 'SERIE/MEDIDA', 'ESTADO'];
        foreach ($encabezados as $indice => $texto) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '1', $texto);
        }
        foreach ([2, 3] as $fila) {
            $valores = [(string) ($fila - 1), '', '', 'MOUSE', 'DELL', 'MS116t1', 'S/N', '3'];
            foreach ($valores as $columna => $valor) {
                $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($columna + 1) . $fila, $valor, DataType::TYPE_STRING);
            }
        }
        $base = tempnam(sys_get_temp_dir(), 'inventra-mouse-duplicado-sin-id-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();
        $this->archivosTemporales[] = $ruta;

        return new UploadedFile($ruta, 'mouse-repetidos-sin-identificadores.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function crearArchivoBienCompartidoEnHojas(): UploadedFile
    {
        $libro = new Spreadsheet();
        foreach ([['MODULO I', 'MAQUINA 31'], ['MODULO II', 'MAQUINA 32']] as [$nombreHoja, $grupo]) {
            $hoja = $nombreHoja === 'MODULO I' ? $libro->getActiveSheet() : $libro->createSheet();
            $hoja->setTitle($nombreHoja);
            $encabezados = ['NRO', 'CBI', 'CODIGO PATRIMONIAL', 'DESCRIPCION DEL BIEN', 'SERIE/MEDIDA', 'COLOR', 'OTRAS ESPECIFICACIONES'];
            foreach ($encabezados as $indice => $texto) {
                $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '1', $texto);
            }
            $hoja->setCellValue('D2', $grupo);
            $valores = ['1', 'CROSS-SHEET-CBI', 'CROSS-SHEET-PAT', 'Bien compartido entre hojas', 'SERIE-CS', 'NEGRO', 'Uso común'];
            foreach ($valores as $columna => $valor) {
                $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($columna + 1) . '3', $valor, DataType::TYPE_STRING);
            }
        }
        $base = tempnam(sys_get_temp_dir(), 'inventra-import-hojas-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();
        $this->archivosTemporales[] = $ruta;

        return new UploadedFile($ruta, 'bienes-compartidos-hojas.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function crearArchivoConGrupos(array $secciones): UploadedFile
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('MODULO I');
        $encabezados = ['NRO', 'CBI', 'DESCRIPCION DEL BIEN'];
        foreach ($encabezados as $indice => $texto) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '1', $texto);
        }
        $fila = 2;
        $numero = 1;
        foreach ($secciones as $seccion) {
            $hoja->setCellValue('C' . $fila++, $seccion['grupo']);
            foreach ($seccion['cbis'] as $cbi) {
                $hoja->setCellValueExplicit('A' . $fila, (string) $numero++, DataType::TYPE_STRING);
                $hoja->setCellValueExplicit('B' . $fila, (string) $cbi, DataType::TYPE_STRING);
                $hoja->setCellValue('C' . $fila, 'Bien ' . $cbi);
                $fila++;
            }
        }
        $base = tempnam(sys_get_temp_dir(), 'inventra-import-grupos-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();
        $this->archivosTemporales[] = $ruta;

        return new UploadedFile($ruta, 'inventario-grupos-prueba.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function crearArchivoBloqueSinCbi(string $marca = ' S/M ', string $modelo = 's/m'): UploadedFile
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('MODULO I');
        $encabezados = ['INV 2025', 'INV 2024', 'NRO.', 'CODIGO PATRIMONIAL', 'DESCRIPCION DEL BIEN', 'MARCA', 'MODELO', 'SERIE/MEDIDA', 'ESTADO', 'OTRAS ESPECIFICACIONES'];
        foreach ($encabezados as $indice => $texto) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 3) . '4', $texto);
        }
        $valores = ['000012', 'S/C', '1', 'S/N', 'SWITCH', $marca, $modelo, 'SERIE-DEMO', '1', 'Puertos'];
        foreach ($valores as $indice => $valor) {
            $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($indice + 3) . '5', $valor, DataType::TYPE_STRING);
        }
        $base = tempnam(sys_get_temp_dir(), 'inventra-sin-cbi-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();
        $this->archivosTemporales[] = $ruta;

        return new UploadedFile($ruta, 'bloque-sin-cbi.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function crearArchivoCompartidoSinGrupos(): UploadedFile
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('MODULO I');
        $encabezados = ['NRO', 'CBI', 'CODIGO PATRIMONIAL', 'DESCRIPCION DEL BIEN', 'SERIE/MEDIDA', 'COLOR', 'OTRAS ESPECIFICACIONES'];
        foreach ($encabezados as $indice => $texto) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '1', $texto);
        }
        foreach ([2, 3] as $fila) {
            $valores = [(string) ($fila - 1), 'COMPARTIDO-CBI', $fila === 2 ? 'COMPARTIDO-PAT' : '', 'Switch compartido', 'SERIE-01', 'NEGRO', '24 puertos'];
            foreach ($valores as $columna => $valor) {
                $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($columna + 1) . $fila, $valor, DataType::TYPE_STRING);
            }
        }
        $base = tempnam(sys_get_temp_dir(), 'inventra-compartido-sin-grupo-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();
        $this->archivosTemporales[] = $ruta;

        return new UploadedFile($ruta, 'compartido-sin-grupo.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function crearArchivoIdentidadesCompartidas(array $identidades): UploadedFile
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('MODULO I');
        $encabezados = ['NRO', 'CBI', 'CODIGO PATRIMONIAL', 'DESCRIPCION DEL BIEN', 'SERIE/MEDIDA', 'COLOR', 'OTRAS ESPECIFICACIONES'];
        foreach ($encabezados as $indice => $texto) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . '1', $texto);
        }
        foreach ($identidades as $indice => $identidad) {
            $fila = $indice + 2;
            $valores = [(string) ($indice + 1), $identidad['cbi'], $identidad['patrimonial'], 'Monitor compartido', 'SERIE-1', 'NEGRO', ''];
            foreach ($valores as $columna => $valor) {
                $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($columna + 1) . $fila, (string) $valor, DataType::TYPE_STRING);
            }
        }
        $base = tempnam(sys_get_temp_dir(), 'inventra-identidad-compartida-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();
        $this->archivosTemporales[] = $ruta;

        return new UploadedFile($ruta, 'identidades-compartidas.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function crearArchivoCompartidoEnBloques(): UploadedFile
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('MODULO I');
        $encabezados = ['NRO', 'CBI', 'CODIGO PATRIMONIAL', 'DESCRIPCION DEL BIEN', 'SERIE/MEDIDA'];
        foreach ([1, 4] as $filaEncabezado) {
            foreach ($encabezados as $indice => $texto) {
                $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . $filaEncabezado, $texto);
            }
        }
        foreach ([2, 5] as $fila) {
            $valores = [(string) ($fila === 2 ? 1 : 2), 'CBI-BLOQUES', 'PAT-BLOQUES', 'Monitor por bloques', 'SERIE-BLOQUES'];
            foreach ($valores as $columna => $valor) {
                $hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($columna + 1) . $fila, $valor, DataType::TYPE_STRING);
            }
        }
        $base = tempnam(sys_get_temp_dir(), 'inventra-compartido-bloques-');
        $ruta = $base . '.xlsx';
        @unlink($base);
        (new Xlsx($libro))->save($ruta);
        $libro->disconnectWorksheets();
        $this->archivosTemporales[] = $ruta;

        return new UploadedFile($ruta, 'compartido-bloques.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }
}
