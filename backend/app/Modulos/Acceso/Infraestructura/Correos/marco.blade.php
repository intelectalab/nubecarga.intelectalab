{{-- Diseño común de los correos. Sus programas no entienden variables ni hojas de estilo: los colores van escritos. --}}
@php($letra = 'font-family:Arial,Helvetica,sans-serif;')
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width">
<title>@yield('titulo')</title>
</head>
<body bgcolor="#f4f6fa" style="margin:0;padding:0;background-color:#f4f6fa">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f4f6fa">
<tr><td align="center" style="padding:32px 12px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="max-width:520px;border:1px solid #dce3ee">
    <tr><td bgcolor="#ffffff" style="padding:24px 28px 20px 28px;border-bottom:3px solid #0b2a5b">
        <img src="{{ $message->embed($logo) }}" width="180" height="60" alt="NubeCarga" border="0" style="{{ $letra }}font-size:22px;font-weight:bold;color:#0b2a5b">
    </td></tr>
    @yield('cuerpo')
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
