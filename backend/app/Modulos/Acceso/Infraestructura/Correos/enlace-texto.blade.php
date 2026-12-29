NUBECARGA

Hola, {!! $nombre !!}.

{!! $tipo === 'INVITACION' ? $empresa.' le dio acceso a su cuenta. Para empezar, cree su contraseña:' : 'Recibimos un pedido para cambiar la contraseña de su cuenta en '.$empresa.'. Cree una nueva aquí:' !!}

{!! $direccion !!}

{!! $tipo === 'INVITACION' ? 'El enlace vence en '.config('acceso.invitacion_dias').' días y sirve una sola vez. Si no conoce a esta empresa, ignore este correo.' : 'El enlace vence en '.config('acceso.recuperacion_minutos').' minutos y sirve una sola vez. Si no lo pidió, ignore este correo: su contraseña no cambia.' !!}

NubeCarga nunca le pedirá su contraseña por correo.
