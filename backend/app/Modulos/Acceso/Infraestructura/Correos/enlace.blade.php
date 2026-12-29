@php
    // Los programas de correo no entienden variables ni hojas de estilo: aquí los colores del tema van escritos.
    $invitacion = $tipo === 'INVITACION';
    $letra = 'font-family:Arial,Helvetica,sans-serif;';
    $plazo = $invitacion ? config('acceso.invitacion_dias').' días' : config('acceso.recuperacion_minutos').' minutos';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width">
<title>{{ $invitacion ? "$empresa le dio acceso a NubeCarga" : 'Cree una contraseña nueva en NubeCarga' }}</title>
</head>
<body bgcolor="#f4f6fa" style="margin:0;padding:0;background-color:#f4f6fa">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f4f6fa">
<tr><td align="center" style="padding:32px 12px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="max-width:520px;border:1px solid #dce3ee">
    <tr><td bgcolor="#ffffff" style="padding:24px 28px 20px 28px;border-bottom:3px solid #0b2a5b">
        <img src="{{ $message->embed($logo) }}" width="180" height="60" alt="NubeCarga" border="0" style="{{ $letra }}font-size:22px;font-weight:bold;color:#0b2a5b">
    </td></tr>
    <tr><td style="{{ $letra }}padding:28px 28px 0 28px;font-size:22px;line-height:28px;font-weight:bold;color:#0b2a5b">
        {{ $invitacion ? 'Le dieron acceso a NubeCarga' : 'Cree una contraseña nueva' }}
    </td></tr>
    <tr><td style="{{ $letra }}padding:14px 28px 0 28px;font-size:16px;line-height:25px;color:#0d1626">
        Hola, {{ $nombre }}.<br>
        @if ($invitacion)
            {{ $empresa }} le dio acceso a su cuenta. Para empezar, cree su contraseña.
        @else
            Recibimos un pedido para cambiar la contraseña de su cuenta en {{ $empresa }}.
        @endif
    </td></tr>
    <tr><td style="padding:24px 28px 0 28px">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
            <td align="center" bgcolor="#0b2a5b" style="padding:14px 24px;border-radius:4px"><a href="{{ $direccion }}" style="{{ $letra }}font-size:16px;line-height:20px;font-weight:bold;color:#ffffff;text-decoration:none">Crear contraseña</a></td>
        </tr></table>
    </td></tr>
    <tr><td style="{{ $letra }}padding:24px 28px 0 28px;font-size:14px;line-height:22px;color:#5b6778">
        El enlace vence en {{ $plazo }} y sirve una sola vez.
        {{ $invitacion ? 'Si no conoce a esta empresa, ignore este correo.' : 'Si no lo pidió, ignore este correo: su contraseña no cambia.' }}
    </td></tr>
    <tr><td style="{{ $letra }}padding:18px 28px 28px 28px;font-size:14px;line-height:22px;color:#5b6778">
        Si el botón no funciona, copie esta dirección en su navegador:<br>
        <a href="{{ $direccion }}" style="color:#0b2a5b;word-break:break-all">{{ $direccion }}</a>
    </td></tr>
    </table>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:520px">
    <tr><td align="center" style="{{ $letra }}padding:18px 28px 0 28px;font-size:13px;line-height:20px;color:#5b6778">
        NubeCarga nunca le pedirá su contraseña por correo.
    </td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
