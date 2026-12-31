<?php

namespace App\Modulos\Guias\Dominio;

/** Qué debe contestar el emisor simulado, para ver cada caso. */
enum RespuestaDePrueba: string
{
    case Acepta = 'ACEPTA';
    case Rechaza = 'RECHAZA';
    case NoResponde = 'NO_RESPONDE';
}
