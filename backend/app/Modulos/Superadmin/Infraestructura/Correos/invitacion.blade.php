@extends('acceso::marco')
@php($letra = 'font-family:Arial,Helvetica,sans-serif;')
@section('titulo', 'Active su acceso a la administración de NubeCarga')
@section('cuerpo')
    <tr><td style="{{ $letra }}padding:28px 28px 0 28px;font-size:22px;line-height:28px;font-weight:bold;color:#0b2a5b">
        Active su acceso
    </td></tr>
    <tr><td style="{{ $letra }}padding:14px 28px 0 28px;font-size:16px;line-height:25px;color:#0d1626">
        Hola, {{ $nombre }}.<br>
        Le dieron acceso a la administración de NubeCarga. Para activarlo, cree su contraseña y vincule una app de códigos en su celular, como Google Authenticator.
    </td></tr>
    <tr><td style="padding:24px 28px 0 28px">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
            <td align="center" bgcolor="#0b2a5b" style="padding:14px 24px;border-radius:4px"><a href="{{ $direccion }}" style="{{ $letra }}font-size:16px;line-height:20px;font-weight:bold;color:#ffffff;text-decoration:none">Activar mi acceso</a></td>
        </tr></table>
    </td></tr>
    <tr><td style="{{ $letra }}padding:24px 28px 0 28px;font-size:14px;line-height:22px;color:#5b6778">
        El enlace vence en {{ $horas }} horas y sirve una sola vez. No lo reenvíe: quien lo abra puede quedarse con su acceso. Si no esperaba este correo, ignórelo.
    </td></tr>
    <tr><td style="{{ $letra }}padding:18px 28px 28px 28px;font-size:14px;line-height:22px;color:#5b6778">
        Si el botón no funciona, copie esta dirección en su navegador:<br>
        <a href="{{ $direccion }}" style="color:#0b2a5b;word-break:break-all">{{ $direccion }}</a>
    </td></tr>
@endsection
