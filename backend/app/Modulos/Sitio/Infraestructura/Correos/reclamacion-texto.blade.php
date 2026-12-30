NUBECARGA

{!! $encabezado !!}

@foreach ($parrafos as $parrafo)
{!! $parrafo !!}

@endforeach
@foreach ($filas as $nombre => $valor)
{!! $nombre !!}: {!! $valor !!}
@endforeach

@if ($boton)
{!! $boton[0] !!}: {!! $boton[1] !!}

@endif
{!! $nota !!}
