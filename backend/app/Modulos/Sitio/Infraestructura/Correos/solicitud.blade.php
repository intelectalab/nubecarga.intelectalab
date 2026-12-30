@extends('acceso::marco')
@php($letra = 'font-family:Arial,Helvetica,sans-serif;')
@section('titulo', 'Solicitud de demostración')
@section('cuerpo')
    <tr><td style="{{ $letra }}padding:28px 28px 8px 28px;font-size:22px;line-height:28px;font-weight:bold;color:#0b2a5b">
        Pidieron una demostración
    </td></tr>
    @foreach ($filas as $nombre => $valor)
    <tr><td style="{{ $letra }}padding:10px 28px 0 28px;font-size:16px;line-height:24px;color:#0d1626">
        <span style="font-size:14px;color:#5b6778">{{ $nombre }}</span><br>{!! nl2br(e($valor)) !!}
    </td></tr>
    @endforeach
    <tr><td style="padding:24px 28px 0 28px">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
            <td align="center" bgcolor="#0b2a5b" style="padding:14px 24px;border-radius:4px"><a href="{{ $direccion }}" style="{{ $letra }}font-size:16px;line-height:20px;font-weight:bold;color:#ffffff;text-decoration:none">Abrir la solicitud</a></td>
        </tr></table>
    </td></tr>
    <tr><td style="{{ $letra }}padding:22px 28px 28px 28px;font-size:14px;line-height:22px;color:#5b6778">
        Llegó por el formulario de la página. Si responde este correo, le llegará a la persona.
    </td></tr>
@endsection
