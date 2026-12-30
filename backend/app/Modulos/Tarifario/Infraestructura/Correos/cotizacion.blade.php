{{-- Los programas de correo no entienden variables ni hojas de estilo: los colores van escritos. --}}
@php($letra = 'font-family:Arial,Helvetica,sans-serif;')
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width">
<title>Cotización {{ $numero }}</title>
</head>
<body bgcolor="#f4f6fa" style="margin:0;padding:0;background-color:#f4f6fa">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f4f6fa">
<tr><td align="center" style="padding:32px 12px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="max-width:520px;border:1px solid #dce3ee">
    <tr><td style="{{ $letra }}padding:22px 28px 18px 28px;border-bottom:3px solid #0b2a5b;font-size:18px;line-height:24px;font-weight:bold;color:#0b2a5b">
        {{ $empresa }}
    </td></tr>
    <tr><td style="{{ $letra }}padding:26px 28px 0 28px;font-size:22px;line-height:28px;font-weight:bold;color:#0b2a5b">
        Cotización {{ $numero }}
    </td></tr>
    <tr><td style="{{ $letra }}padding:14px 28px 0 28px;font-size:16px;line-height:25px;color:#0d1626">
        {!! nl2br(e($mensaje), false) !!}
    </td></tr>
    <tr><td style="{{ $letra }}padding:18px 28px 28px 28px;font-size:14px;line-height:22px;color:#5b6778">
        La cotización completa está en el PDF adjunto. Si responde este correo, le llega a {{ $responde }}.
    </td></tr>
    </table>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:520px">
    <tr><td align="center" style="{{ $letra }}padding:18px 28px 0 28px;font-size:13px;line-height:20px;color:#5b6778">Enviado con NubeCarga.</td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
