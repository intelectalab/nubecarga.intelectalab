{{-- Todo lo que escribió una persona sale con {{ }}, que lo escapa. Aquí nunca llegan el costo ni el margen. --}}
@php($soles = fn (int $c) => \App\Compartido\Dinero::escrito($c))
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Cotización {{ $numero ?? 'en borrador' }}</title>
<style>
    @page { margin: 40px 42px 58px 42px; }
    body { font-family: 'DejaVu Sans'; font-size: 9.5px; line-height: 1.45; color: #0d1626; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; text-align: left; padding: 0; }
    .gris { color: #5b6778; }
    .derecha { text-align: right; white-space: nowrap; }
    .cabecera { border-bottom: 2px solid #0b2a5b; }
    .cabecera td { padding-bottom: 14px; }
    .empresa { font-size: 13px; font-weight: bold; color: #0b2a5b; }
    .numero { font-size: 19px; font-weight: bold; color: #0b2a5b; line-height: 1.2; }
    .titulo { font-size: 8px; color: #5b6778; padding-bottom: 2px; }
    .bloque { margin-top: 16px; }
    .conceptos { margin-top: 18px; }
    .conceptos th { background: #0b2a5b; color: #ffffff; padding: 7px 10px; font-size: 9px; }
    .conceptos td { padding: 8px 10px; border-bottom: 1px solid #dce3ee; }
    .conceptos tr { page-break-inside: avoid; }
    .totales { margin-top: 6px; page-break-inside: avoid; }
    .totales td { padding: 4px 10px; }
    .totales .total { background: #eaf0fa; color: #0b2a5b; font-size: 12.5px; font-weight: bold; padding: 8px 10px !important; }
    .condiciones { margin-top: 20px; }
    .condiciones strong { color: #0b2a5b; }
    .marca { position: fixed; top: 330px; left: 0; width: 100%; text-align: center; font-size: 88px; font-weight: bold; color: #edf0f5; z-index: -1; }
</style>
</head>
<body>
@if ($numero === null)<div class="marca">BORRADOR</div>@endif
<table class="cabecera"><tr>
    <td style="width:62%;padding-right:20px">
        @if ($logo)<img src="{{ $logo }}" alt="" style="max-width:190px;max-height:70px;margin-bottom:8px"><br>@endif
        <span class="empresa">{{ $empresa['nombre'] }}</span><br>
        @if ($empresa['nombre'] !== $empresa['razon_social']){{ $empresa['razon_social'] }}<br>@endif
        RUC {{ $empresa['ruc'] }}
        @if ($empresa['direccion'])<br>{{ $empresa['direccion'] }}@endif
        @if ($empresa['telefono'] || $empresa['correo'])<br>{{ implode(' · ', array_filter([$empresa['telefono'], $empresa['correo']])) }}@endif
    </td>
    <td style="text-align:right">
        <span class="gris">Cotización</span><br>
        <span class="numero">{{ $numero ?? 'Borrador' }}</span><br>
        {{ $fecha }}<br>
        <strong>Válida hasta el {{ $valida }}</strong>
    </td>
</tr></table>

<table class="bloque"><tr>
    <td style="width:50%;padding-right:20px">
        <div class="titulo">Cliente</div>
        <strong>{{ $cliente['nombre'] }}</strong><br>
        {{ $cliente['documento'] }}
        @if ($cliente['atencion'])<br>Atención: {{ $cliente['atencion'] }}@endif
    </td>
    <td>
        <div class="titulo">Servicio de transporte</div>
        <strong>{{ $ruta }}</strong><br>
        Unidad: {{ $unidad }}<br>
        Carga: {{ mb_strtolower($carga) }}@if ($peso), {{ $peso }}@endif
        @if ($detalle)<br>{{ $detalle }}@endif
    </td>
</tr></table>

<table class="conceptos">
    <thead><tr><th>Concepto</th><th class="derecha" style="width:120px">Importe</th></tr></thead>
    <tbody>
    @foreach ($lineas as $l)
        <tr><td>{{ $l['concepto'] }}@if ($l['detalle'])<br><span class="gris">{{ $l['detalle'] }}</span>@endif</td><td class="derecha">{{ $soles($l['monto']) }}</td></tr>
    @endforeach
    </tbody>
</table>
<table class="totales">
    <tr><td></td><td style="width:130px">Subtotal</td><td class="derecha" style="width:120px">{{ $soles($subtotal) }}</td></tr>
    <tr><td></td><td>IGV ({{ $porcentaje_igv }} %)</td><td class="derecha">{{ $soles($igv) }}</td></tr>
    <tr><td></td><td class="total">Total</td><td class="total derecha">{{ $soles($total) }}</td></tr>
</table>

@if ($condiciones)
<div class="condiciones"><strong>Condiciones</strong><br>{!! nl2br(e($condiciones), false) !!}</div>
@endif
<p class="gris" style="margin-top:22px">Preparada por {{ $preparada_por }}. Importes en soles.</p>
</body>
</html>
