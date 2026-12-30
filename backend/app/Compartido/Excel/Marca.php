<?php

namespace App\Compartido\Excel;

/** Un estado con su color, como las etiquetas de la pantalla. */
final readonly class Marca
{
    /** @param 'ok'|'alerta'|'critico'|'neutro' $tono */
    public function __construct(public string $texto, public string $tono) {}
}
