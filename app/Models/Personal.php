<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class Personal extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected $table = 'personales';
    protected $primaryKey = 'idPersonal';
    public $timestamps = false;

    protected $fillable = [
        'apellido',
        'nombre',
        'dni',
        'email',
        'telefono',
        'direccion',
        'st_registro',
        'idUsuarioCrea',
        'fechaCrea',
        'pcTerminalCrea',
        'idUsuarioModifica',
        'fechaModifica',
        'pcTerminalModifica',
    ];

    protected $casts = [
        'st_registro' => 'boolean',
        'fechaCrea' => 'datetime',
        'fechaModifica' => 'datetime',
    ];

    protected $hidden = ['dni'];

    public function usuario()
    {
        return $this->hasOne(Usuario::class, 'idPersonal', 'idPersonal'); // 1:1 por el unique()
    }

    public function documentoIdentidad()
    {
        return $this->hasOne(DocumentoPersonal::class, 'idPersonal', 'idPersonal');
    }

    /**
     * Compatibilidad temporal para seeders y código interno legado.
     * El DNI físico solo es una proyección del documento normalizado.
     */
    public function save(array $options = []): bool
    {
        if (!$this->isDirty('dni')) {
            return parent::save($options);
        }

        $dni = $this->getAttribute('dni');
        if ($dni !== null && !preg_match('/^[0-9]{8}$/D', (string) $dni)) {
            throw new RuntimeException('El campo legado DNI solo admite ocho dígitos; el documento no se guardó.');
        }

        return DB::transaction(function () use ($dni, $options): bool {
            $guardado = parent::save($options);
            if (!$guardado) {
                return false;
            }

            $documentoActual = $this->documentoIdentidad()->lockForUpdate()->first();

            if ($dni === null) {
                if ($documentoActual?->tipoDocumento?->codigo === 'DNI') {
                    $documentoActual->delete();
                }
                return true;
            }

            if ($documentoActual && $documentoActual->tipoDocumento?->codigo !== 'DNI') {
                throw new RuntimeException('El registro ya tiene otro tipo de documento; actualícelo desde el módulo Personal.');
            }

            $tipoDni = TipoDocumento::query()
                ->where('codigo', 'DNI')
                ->where('st_registro', true)
                ->firstOrFail();
            $this->documentoIdentidad()->updateOrCreate([], [
                'idTipoDocumento' => $tipoDni->idTipoDocumento,
                'numeroDocumento' => (string) $dni,
            ]);

            return true;
        });
    }

    public function programasComoCoordinador()
    {
        return $this->hasMany(Programa_Estudio::class, 'idCoordinadorArea', 'idPersonal');
    }

    public function programasComoAsistenteT1()
    {
        return $this->hasMany(Programa_Estudio::class, 'idAsistenteAreaT1', 'idPersonal');
    }

    public function programasComoAsistenteT2()
    {
        return $this->hasMany(Programa_Estudio::class, 'idAsistenteAreaT2', 'idPersonal');
    }

    public function inventariosComoCoordinador()
    {
        return $this->hasMany(Inventario::class, 'idCoordinadorArea', 'idPersonal');
    }

    public function inventariosComoAsistenteT1()
    {
        return $this->hasMany(Inventario::class, 'idAsistenteAreaT1', 'idPersonal');
    }

    public function inventariosComoAsistenteT2()
    {
        return $this->hasMany(Inventario::class, 'idAsistenteAreaT2', 'idPersonal');
    }
}
