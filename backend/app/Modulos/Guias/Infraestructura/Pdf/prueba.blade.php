{{-- Solo la arma el emisor simulado. La guía de verdad llega ya hecha del emisor, con su código QR. --}}
@php($doc = fn (array $p) => "{$p['tipo_documento']} {$p['numero_documento']}")
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Guía de prueba {{ $numero }}</title>
<style>
    @page { margin: 40px 42px 58px 42px; }
    body { font-family: 'DejaVu Sans'; font-size: 9.5px; line-height: 1.45; color: #0d1626; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; text-align: left; padding: 0 16px 10px 0; width: 50%; }
    .gris { color: #5b6778; }
    .cabecera { border-bottom: 2px solid #0b2a5b; }
    .empresa { font-size: 13px; font-weight: bold; color: #0b2a5b; }
    .numero { font-size: 19px; font-weight: bold; color: #0b2a5b; line-height: 1.2; }
    .titulo { font-size: 8px; color: #5b6778; padding-bottom: 2px; }
    .grupo { margin-top: 14px; font-size: 11px; font-weight: bold; color: #0b2a5b; border-bottom: 1px solid #dce3ee; padding-bottom: 4px; margin-bottom: 8px; }
    .aviso { margin-top: 14px; padding: 8px 10px; background: #fdf1dc; font-weight: bold; }
    .marca { position: fixed; top: 300px; left: 0; width: 100%; text-align: center; font-size: 100px; font-weight: bold; color: #edf0f5; z-index: -1; }
</style>
</head>
<body>
<div class="marca">PRUEBA<br>SIN VALIDEZ</div>
<table class="cabecera"><tr>
    <td><span class="empresa">{{ $transportista['nombre'] ?? $remitente['nombre'] }}</span><br>RUC {{ $transportista['ruc'] ?? $remitente['numero_documento'] }}@if ($transportista['registro_mtc'] ?? null)<br>Registro MTC {{ $transportista['registro_mtc'] }}@endif</td>
    <td style="text-align:right;padding-right:0"><span class="gris">Guía de remisión del {{ $transportista === null ? 'remitente' : 'transportista' }}</span><br><span class="numero">{{ $numero }}</span><br>Emitida el {{ $emitida }}</td>
</tr></table>
<div class="aviso">PRUEBA, sin validez. No fue enviada a SUNAT y no ampara ningún traslado.</div>
<div class="grupo">Quién envía y quién recibe</div>
<table><tr>
    <td><div class="titulo">Remitente</div><strong>{{ $remitente['nombre'] }}</strong><br>{{ $doc($remitente) }}</td>
    <td><div class="titulo">Destinatario</div><strong>{{ $destinatario['nombre'] }}</strong><br>{{ $doc($destinatario) }}</td>
</tr></table>
@if (($documentos ?? []) || ($pagador ?? null))
<table><tr>
    <td>@if ($documentos ?? [])<div class="titulo">Documentos relacionados</div>@foreach ($documentos as $d)<strong>{{ $d['numero'] }}</strong> <span class="gris">{{ $d['nombre'] }}</span><br>@endforeach @endif</td>
    <td>@if ($pagador ?? null)<div class="titulo">Paga el flete</div><strong>{{ $pagador['nombre'] }}</strong><br>{{ $doc($pagador) }}@endif</td>
</tr></table>
@endif
<div class="grupo">Traslado</div>
<table>@if ($motivo ?? null)<tr>
    <td><div class="titulo">Motivo del traslado</div><strong>{{ $motivo['nombre'] }}</strong>@if ($motivo['detalle'])<br>{{ $motivo['detalle'] }}@endif</td>
    <td>@if ($proveedor ?? null)<div class="titulo">Proveedor</div><strong>{{ $proveedor['nombre'] }}</strong><br>{{ $doc($proveedor) }}@else<div class="titulo">Modalidad</div><strong>Transporte privado</strong>@endif</td>
</tr>@endif<tr>
    <td><div class="titulo">Punto de partida</div><strong>{{ $partida['direccion'] }}</strong><br>{{ $partida['distrito'] }}, ubigeo {{ $partida['ubigeo'] }}@if ($partida['codigo'] ?? null)<br>{{ $partida['local'] }}, establecimiento {{ $partida['codigo'] }}@endif</td>
    <td><div class="titulo">Punto de llegada</div><strong>{{ $llegada['direccion'] }}</strong><br>{{ $llegada['distrito'] }}, ubigeo {{ $llegada['ubigeo'] }}@if ($llegada['codigo'] ?? null)<br>{{ $llegada['local'] }}, establecimiento {{ $llegada['codigo'] }}@endif</td>
</tr><tr>
    <td><div class="titulo">Inicio del traslado</div><strong>{{ $inicio }}</strong></td>
    <td><div class="titulo">Orden de viaje</div><strong>{{ $orden }}</strong></td>
</tr></table>
<div class="grupo">Unidad y conductor</div>
<table><tr>
    <td><div class="titulo">Vehículo</div><strong>{{ implode(' + ', array_filter([$vehiculo['placa'], $vehiculo['carreta']])) }}</strong><br>{{ $vehiculo['configuracion'] }}@if ($hab = implode(' y ', array_filter([$vehiculo['habilitacion'] ?? null, $vehiculo['habilitacion_carreta'] ?? null])))<br>Habilitación MTC {{ $hab }}@endif</td>
    <td><div class="titulo">Conductor</div><strong>{{ $conductor['nombre'] }}</strong><br>{{ $doc($conductor) }}. Licencia {{ $conductor['licencia'] }}</td>
</tr></table>
<div class="grupo">Carga</div>
<table><tr>
    <td><div class="titulo">Qué se lleva</div><strong>{{ $carga['descripcion'] }}</strong></td>
    <td><div class="titulo">Peso y bultos</div><strong>{{ number_format($carga['peso_kg']) }} kg</strong>@if ($carga['bultos'])<br>{{ number_format($carga['bultos']) }} {{ $carga['bultos'] === 1 ? 'bulto' : 'bultos' }}@endif</td>
</tr></table>
</body>
</html>
