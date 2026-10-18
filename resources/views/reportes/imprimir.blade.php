<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventario institucional</title>
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        :root {
            --azul: #1d4ed8;
            --azul-oscuro: #0f172a;
            --gris: #e5e7eb;
            --gris-texto: #475569;
            --fondo: #f8fafc;
            --fondo-cabecera: #dfeafc;
            --fondo-grupo: #fbd4b4;
            --texto: #111827;
        }

        body {
            font-family: Arial, sans-serif;
            margin: 0;
            color: var(--texto);
            background: #fff;
        }

        .contenedor {
            padding: 14px;
        }

        .encabezado {
            border: 1px solid var(--gris);
            border-radius: 12px;
            background: var(--fondo);
            padding: 12px 14px;
            margin-bottom: 14px;
        }

        .encabezado h1 {
            margin: 0 0 4px;
            font-size: 26px;
            color: var(--azul-oscuro);
        }

        .muted {
            color: var(--gris-texto);
            font-size: 12px;
        }

        .datos-principales {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0 18px;
            table-layout: fixed;
        }

        .datos-principales th,
        .datos-principales td {
            border: 1px solid var(--gris);
            padding: 8px 10px;
            font-size: 12px;
            vertical-align: top;
            text-align: left;
        }

        .datos-principales th {
            width: 18%;
            background: var(--fondo-cabecera);
            font-weight: 700;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            table-layout: fixed;
        }

        th, td {
            border: 1px solid #d1d5db;
            padding: 7px 8px;
            text-align: left;
            font-size: 11px;
            vertical-align: top;
            word-wrap: break-word;
        }

        th {
            background: #edf4ff;
            font-weight: 700;
        }

        .grupo {
            background: var(--fondo-grupo);
            font-weight: 700;
            text-transform: uppercase;
        }

        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 999px;
            background: #dbeafe;
            color: #1e3a8a;
            font-size: 11px;
            font-weight: 700;
        }

        @media print {
            body {
                margin: 0;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            button {
                display: none;
            }
        }
    </style>
</head>
<body>
    @php
        $inventario = $inventarioSeleccionado ?? ($inventarios[0] ?? null);
        $detalles = $detalles ?? collect();
    @endphp

    <div class="contenedor">
        @if (empty($inventario))
            <div class="encabezado">
                <h1>Reporte de inventarios</h1>
                <div class="muted">No se encontró información para imprimir.</div>
            </div>
        @else
            <div class="encabezado">
                <h1>Inventario {{ $inventario['sala']['nombre'] ?? 'S/M' }}</h1>
                <div class="muted">Emitido: {{ now()->format('d/m/Y H:i') }}</div>
            </div>

            <table class="datos-principales">
                <tr>
                    <th>Programa</th>
                    <td>{{ $inventario['programaEstudio']['nombre'] ?? 'S/M' }}</td>
                    <th>Correlativo</th>
                    <td>{{ (($inventario['serie'] ?? '') . '-' . ($inventario['numero'] ?? '')) ?: 'S/M' }}</td>
                </tr>
                <tr>
                    <th>Sala</th>
                    <td>{{ $inventario['sala']['nombre'] ?? 'S/M' }}</td>
                    <th>Fecha entrega</th>
                    <td>{{ !empty($inventario['fechaEntrega']) ? \Carbon\Carbon::parse($inventario['fechaEntrega'])->format('d/m/Y') : 'S/M' }}</td>
                </tr>
                <tr>
                    <th>Coordinador</th>
                    <td>{{ trim((($inventario['coordinadorArea']['nombre'] ?? '') . ' ' . ($inventario['coordinadorArea']['apellido'] ?? ''))) ?: 'S/M' }}</td>
                    <th>Responsable</th>
                    <td>{{ trim((($inventario['asistenteAreaT1']['nombre'] ?? '') . ' ' . ($inventario['asistenteAreaT1']['apellido'] ?? ''))) ?: 'S/M' }}</td>
                </tr>
                <tr>
                    <th>Estado</th>
                    <td><span class="badge">{{ $inventario['st_inventario'] ?? 'S/M' }}</span></td>
                    <th>Observación</th>
                    <td>{{ $inventario['observacion'] ?: 'S/M' }}</td>
                </tr>
            </table>

            @if ($detalles->isNotEmpty())
                <table>
                    <thead>
                        <tr>
                            <th style="width: 6%;">N°</th>
                            <th style="width: 10%;">CBI</th>
                            <th style="width: 25%;">Descripción</th>
                            <th style="width: 12%;">Marca</th>
                            <th style="width: 12%;">Modelo</th>
                            <th style="width: 14%;">Serie/Medida</th>
                            <th style="width: 11%;">Estado</th>
                            <th style="width: 10%;">Especificaciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $agrupado = $detalles->groupBy(fn ($detalle) => $detalle->nombreGrupo ?: 'OTROS BIENES');
                            $indiceGeneral = 1;
                        @endphp

                        @foreach ($agrupado as $grupo => $items)
                            @if ($grupo !== 'OTROS BIENES')
                                <tr>
                                    <td colspan="8" class="grupo">{{ strtoupper($grupo) }}</td>
                                </tr>
                            @endif

                            @foreach ($items as $detalle)
                                <tr>
                                    <td>{{ $indiceGeneral++ }}</td>
                                    <td>{{ $detalle->cbi ?: 'S/M' }}</td>
                                    <td>{{ $detalle->descripcion ?: 'S/M' }}</td>
                                    <td>{{ $detalle->nombreMarca ?: 'S/M' }}</td>
                                    <td>{{ $detalle->nombreModelo ?: 'S/M' }}</td>
                                    <td>{{ $detalle->serieMedida ?: 'S/M' }}</td>
                                    <td>{{ $detalle->nombreEstado ?: 'S/M' }}</td>
                                    <td>{{ $detalle->otrasEspecificaciones ?: 'S/M' }}</td>
                                </tr>
                            @endforeach
                        @endforeach

                        @if ($agrupado->has('OTROS BIENES'))
                            <tr>
                                <td colspan="8" class="grupo">OTROS BIENES</td>
                            </tr>
                            @foreach ($agrupado['OTROS BIENES'] as $detalle)
                                <tr>
                                    <td>{{ $indiceGeneral++ }}</td>
                                    <td>{{ $detalle->cbi ?: 'S/M' }}</td>
                                    <td>{{ $detalle->descripcion ?: 'S/M' }}</td>
                                    <td>{{ $detalle->nombreMarca ?: 'S/M' }}</td>
                                    <td>{{ $detalle->nombreModelo ?: 'S/M' }}</td>
                                    <td>{{ $detalle->serieMedida ?: 'S/M' }}</td>
                                    <td>{{ $detalle->nombreEstado ?: 'S/M' }}</td>
                                    <td>{{ $detalle->otrasEspecificaciones ?: 'S/M' }}</td>
                                </tr>
                            @endforeach
                        @endif
                    </tbody>
                </table>
            @endif
        @endif
    </div>

    <script>
        window.onload = function () {
            window.print();
        };
    </script>
</body>
</html>
