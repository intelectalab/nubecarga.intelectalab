<!DOCTYPE html>
<html lang="es-PE">
<body style="margin:0;padding:32px 16px;background:#f4f6fa;font-family:Arial,sans-serif;font-size:16px;line-height:1.55;color:#0d1626">
<div style="max-width:480px;margin:0 auto;padding:32px;background:#ffffff;border:1px solid #dce3ee;border-radius:6px">
    <p style="margin:0 0 16px;font-size:20px;font-weight:bold;color:#0b2a5b">Hola, {{ $nombre }}</p>
    @if ($tipo === 'INVITACION')
        <p>{{ $empresa }} le dio acceso a NubeCarga. Para empezar, cree su contraseña.</p>
    @else
        <p>Recibimos un pedido para crear otra contraseña de su cuenta en {{ $empresa }}.</p>
    @endif
    <p style="margin:24px 0"><a href="{{ $direccion }}" style="display:inline-block;padding:12px 20px;background:#0b2a5b;color:#ffffff;font-weight:bold;text-decoration:none;border-radius:4px">Crear contraseña</a></p>
    @if ($tipo === 'INVITACION')
        <p style="color:#5b6778;font-size:14px">El enlace vence en {{ config('acceso.invitacion_dias') }} días y sirve una sola vez. Si no conoce a esta empresa, ignore este correo.</p>
    @else
        <p style="color:#5b6778;font-size:14px">El enlace vence en {{ config('acceso.recuperacion_minutos') }} minutos y sirve una sola vez. Si no lo pidió, ignore este correo: su contraseña no cambia.</p>
    @endif
</div>
</body>
</html>
