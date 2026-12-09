<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $m['titulo'] }}</title>
    <style>
        @page { size: A4 landscape; margin: 8mm 9mm 12mm; }
        * { box-sizing: border-box; }
        body { font-family: "Times New Roman", Times, serif; margin: 0; color: #000; background: #e9edf3; font-size: 10pt; }
        .barra { position: sticky; top: 0; z-index: 5; display: flex; gap: .6rem; align-items: center; justify-content: space-between; padding: .6rem 1rem; background: #0f172a; color: #fff; font-family: system-ui, Arial, sans-serif; font-size: 14px; }
        .barra span { opacity: .8; }
        .barra button, .barra a { font: inherit; border: 0; border-radius: 8px; padding: .5rem 1rem; cursor: pointer; text-decoration: none; }
        .barra .imprimir { background: #2563eb; color: #fff; font-weight: 600; }
        .barra .volver { background: #1e293b; color: #e2e8f0; }
        .hoja { width: 297mm; max-width: 100%; margin: 1rem auto; padding: 8mm 9mm 10mm; background: #fff; box-shadow: 0 6px 24px rgba(15, 23, 42, .15); }

        .cabecera { display: grid; grid-template-columns: 26mm 1fr 92mm; gap: 6mm; align-items: stretch; margin-bottom: 3mm; }
        .drelm { display: flex; align-items: center; justify-content: center; }
        .drelm img { max-height: 22mm; max-width: 100%; object-fit: contain; }
        .institucion { display: flex; align-items: center; gap: 4mm; justify-content: center; border: 1.5px solid #000; border-radius: 3mm; padding: 2mm 4mm; max-width: 96mm; margin-inline: auto; width: 100%; }
        .institucion img { height: 18mm; width: 18mm; object-fit: contain; flex: none; }
        .institucion strong { font-size: 12pt; line-height: 1.25; text-align: center; flex: 1; }
        .titulo { display: flex; align-items: center; justify-content: center; border: 1.5px solid #000; border-radius: 3mm; background: #e7e6e6; padding: 2mm 4mm; text-align: center; font-size: 15pt; font-weight: bold; line-height: 1.2; }

        .datos { display: grid; grid-template-columns: 38mm 1fr 20mm 1fr; gap: 1.5mm 3mm; align-items: center; margin-bottom: 3mm; }
        .datos b { font-size: 10.5pt; }
        .datos .cargo { text-align: center; }
        .datos .caja { border: 1.5px solid #000; padding: 1mm 2mm; text-align: center; min-height: 6mm; overflow-wrap: anywhere; }

        table.bienes { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.bienes th, table.bienes td { border: 1px solid #000; padding: .8mm 1.2mm; text-align: center; vertical-align: middle; overflow-wrap: anywhere; font-size: 9pt; }
        table.bienes thead { display: table-header-group; }
        table.bienes thead th { font-size: 9pt; padding: 1.4mm 1mm; }
        table.bienes tr { break-inside: avoid; page-break-inside: avoid; }
        table.bienes td.l { text-align: left; }
        tr.seccion td { background: #fcd5b4; font-weight: bold; font-size: 10pt; padding: 1mm; }
        .c-n, .c-codigoPatrimonial, .c-estado { background: #bfbfbf; }
        .c-cbi { background: #e36c09; color: #fff; }
        .c-descripcion { background: #9bbb59; }
        .c-marca, .c-modelo { background: #c5d9f1; }
        .c-serie { background: #4f81bd; color: #fff; }
        .c-otras, .c-detalle { background: #948a54; color: #fff; }
        .vacio { padding: 6mm !important; font-style: italic; }

        .cierre { break-inside: avoid; page-break-inside: avoid; margin-top: 3mm; }
        .leyenda { font-size: 9.5pt; line-height: 1.35; }
        .leyenda b { font-family: Arial, sans-serif; }
        .firmas { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10mm; margin-top: 8mm; text-align: center; font-size: 9.5pt; }
        .firma .linea { border-top: 1px solid #000; padding-top: 1.5mm; margin: 0 6mm; min-height: 4mm; }
        .firma .nombre { font-weight: bold; min-height: 5mm; }
        .pie { margin-top: 6mm; display: flex; justify-content: space-between; font-family: Arial, sans-serif; font-size: 7.5pt; color: #555; }

        @media print {
            body { background: #fff; }
            .barra { display: none; }
            .hoja { width: auto; margin: 0; padding: 0; box-shadow: none; }
            * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
        @media (max-width: 900px) { .hoja { padding: 4mm; overflow-x: auto; } }
    </style>
</head>
<body>
@php
    $columnas = $m['columnas'];
    $logoDrelm = \App\Services\ReporteBienesService::rutaLogo('drelm') ? asset('img/reportes/logo-drelm.jpg') : null;
    $logoInst = \App\Services\ReporteBienesService::rutaLogo('institucion') ? asset('img/reportes/logo-institucion.png') : null;
@endphp
    <div class="barra">
        <span>Vista previa del reporte · A4 horizontal. En «Destino» elija «Guardar como PDF» o su impresora.</span>
        <div>
            <a class="volver" href="{{ route('reporte.index') }}">Volver</a>
            <button type="button" class="imprimir" onclick="window.print()">Imprimir / Guardar PDF</button>
        </div>
    </div>
    <main class="hoja">
        <header class="cabecera">
            <div class="drelm">@if($logoDrelm)<img src="{{ $logoDrelm }}" alt="Dirección Regional de Educación de Lima Metropolitana">@endif</div>
            <div class="institucion">
                @if($logoInst)<img src="{{ $logoInst }}" alt="Logo de la institución">@endif
                <strong>{{ $m['institucion'] }}</strong>
            </div>
            <div class="titulo">{{ $m['titulo'] }}</div>
        </header>

        <section class="datos" aria-label="Datos del reporte">
            @foreach($m['cabecera'] as [$etq1, $val1, $etq2, $val2])
                <b>{{ $etq1 }}</b><div class="caja">{{ $val1 }}</div>
                <b class="cargo">{{ $etq2 }}</b><div class="caja">{{ $val2 }}</div>
            @endforeach
        </section>

        <table class="bienes">
            <colgroup>
                @foreach($columnas as $c)<col style="width: {{ $c[2] }}%">@endforeach
            </colgroup>
            <thead>
                <tr>@foreach($columnas as $c)<th class="c-{{ $c[0] }}" scope="col">{{ $c[1] }}</th>@endforeach</tr>
            </thead>
            <tbody>
                @forelse($m['secciones'] as $seccion)
                    <tr class="seccion"><td colspan="{{ count($columnas) }}">{{ $seccion['titulo'] }}</td></tr>
                    @foreach($seccion['filas'] as $fila)
                        <tr>
                            @foreach($columnas as $c)
                                <td class="{{ $c[3] === 'l' ? 'l' : '' }}">{{ $fila[$c[0]] ?? '' }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                @empty
                    <tr><td colspan="{{ count($columnas) }}" class="vacio">No hay bienes que cumplan estas condiciones.</td></tr>
                @endforelse
            </tbody>
        </table>

        <section class="cierre">
            <div class="leyenda">
                <div><b>TOTAL DE BIENES:</b> {{ $m['total'] }}</div>
                @foreach($m['leyenda'] as [$etq, $txt])
                    <div><b>{{ $etq }}:</b> {{ $txt }}</div>
                @endforeach
                @if(!empty($m['observacion']))<div><b>OBSERVACIÓN:</b> {{ $m['observacion'] }}</div>@endif
            </div>
            <div class="firmas">
                @foreach($m['firmas'] as $f)
                    <div class="firma">
                        <div class="linea"></div>
                        <div class="nombre">{{ $f['nombre'] }}</div>
                        <div>{{ $f['cargo'] }}</div>
                        @if($f['turno'])<div>{{ $f['turno'] }}</div>@endif
                    </div>
                @endforeach
            </div>
            <div class="pie">
                <span>{{ $m['institucion'] }}</span>
                @foreach($m['extra'] as [$etq, $val])<span>{{ $etq }}: {{ $val }}</span>@endforeach
                <span>Emitido {{ $m['emitido'] }}</span>
            </div>
        </section>
    </main>
</body>
</html>
