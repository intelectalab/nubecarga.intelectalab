Hola, {!! $nombre !!}

{!! $tipo === 'INVITACION' ? $empresa.' le dio acceso a NubeCarga. Para empezar, cree su contraseña:' : 'Recibimos un pedido para crear otra contraseña de su cuenta en '.$empresa.':' !!}

{!! $direccion !!}

{!! $tipo === 'INVITACION' ? 'Vence en '.config('acceso.invitacion_dias').' días y sirve una sola vez.' : 'Vence en '.config('acceso.recuperacion_minutos').' minutos y sirve una sola vez. Si no lo pidió, ignore este correo.' !!}
