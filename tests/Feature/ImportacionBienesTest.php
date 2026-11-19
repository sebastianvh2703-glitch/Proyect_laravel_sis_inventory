<?php

namespace Tests\Feature;

use App\Models\Estado;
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
        $this->post('/importacion-bienes/importar', [
            'token' => $token,
            'filas_json' => $payload,
        ])->assertRedirect(route('importacion-bienes.index'));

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
                    'referencias' => [2025 => '', 2024 => '', 2023 => ''],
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
}
