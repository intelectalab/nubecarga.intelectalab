@extends('acceso::marco')
@php($letra = 'font-family:Arial,Helvetica,sans-serif;')
@section('titulo', 'Cambio en el tarifario')
@section('cuerpo')
    <tr><td style="{{ $letra }}padding:28px 28px 0 28px;font-size:22px;line-height:28px;font-weight:bold;color:#0b2a5b">
        Cambio en el tarifario
    </td></tr>
    <tr><td style="{{ $letra }}padding:14px 28px 0 28px;font-size:16px;line-height:25px;color:#0d1626">
        Hola, {{ $nombre }}.<br>
        {{ $que }}
    </td></tr>
    <tr><td style="{{ $letra }}padding:18px 28px 28px 28px;font-size:14px;line-height:22px;color:#5b6778">
        Le avisamos porque es administrador de {{ $empresa }}. El detalle, con el antes y el después, está en «Auditoría».
    </td></tr>
@endsection
