@extends('acceso::marco')
@php($letra = 'font-family:Arial,Helvetica,sans-serif;')
@section('titulo', $encabezado)
@section('cuerpo')
    <tr><td style="{{ $letra }}padding:28px 28px 8px 28px;font-size:22px;line-height:28px;font-weight:bold;color:#0b2a5b">{{ $encabezado }}</td></tr>
    @foreach ($parrafos as $parrafo)
    <tr><td style="{{ $letra }}padding:8px 28px 4px 28px;font-size:16px;line-height:24px;color:#0d1626">{!! nl2br(e($parrafo)) !!}</td></tr>
    @endforeach
    @foreach ($filas as $nombre => $valor)
    <tr><td style="{{ $letra }}padding:10px 28px 0 28px;font-size:16px;line-height:24px;color:#0d1626">
        <span style="font-size:14px;color:#5b6778">{{ $nombre }}</span><br>{!! nl2br(e($valor)) !!}
    </td></tr>
    @endforeach
    @if ($boton)
    <tr><td style="padding:24px 28px 0 28px">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
            <td align="center" bgcolor="#0b2a5b" style="padding:14px 24px;border-radius:4px"><a href="{{ $boton[1] }}" style="{{ $letra }}font-size:16px;line-height:20px;font-weight:bold;color:#ffffff;text-decoration:none">{{ $boton[0] }}</a></td>
        </tr></table>
    </td></tr>
    @endif
    <tr><td style="{{ $letra }}padding:22px 28px 28px 28px;font-size:14px;line-height:22px;color:#5b6778">{{ $nota }}</td></tr>
@endsection
