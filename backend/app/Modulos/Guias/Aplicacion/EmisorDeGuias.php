<?php

namespace App\Modulos\Guias\Aplicacion;

use App\Modulos\Guias\Infraestructura\Modelos\Guia;

/** Quien firma y envía a SUNAT. NubeCarga no lo hace: arma la guía y se la entrega (doc 03). */
interface EmisorDeGuias
{
    public function disponible(): bool;

    /** Lo que emite no tiene validez. */
    public function esDePrueba(): bool;

    /**
     * La clave de la guía va siempre con ella: enviarla dos veces no la emite dos veces.
     *
     * @throws EmisorNoResponde
     */
    public function emitir(Guia $guia): Respuesta;

    /** @throws EmisorNoResponde */
    public function consultar(Guia $guia): Respuesta;

    /**
     * De una guía aceptada. Null en el que todavía no tenga.
     *
     * @return array{pdf: ?string, xml: ?string, cdr: ?string}
     *
     * @throws EmisorNoResponde
     */
    public function archivos(Guia $guia): array;
}
