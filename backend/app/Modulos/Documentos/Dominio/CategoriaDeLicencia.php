<?php

namespace App\Modulos\Documentos\Dominio;

/**
 * Las categorías del doc 45. Falta la tabla de qué configuración habilita cada una:
 * se carga desde la norma vigente, con su fuente, antes de asignar conductores a viajes.
 */
enum CategoriaDeLicencia: string
{
    case A2b = 'A-IIb';
    case A3a = 'A-IIIa';
    case A3b = 'A-IIIb';
    case A3c = 'A-IIIc';
}
