<?php

return [
    /*
     * Quién emite las guías: «simulado» responde como si fuera SUNAT, sin salir de NubeCarga y sin validez; «ninguno» no emite.
     * La conexión con GestorPro360 se agrega aquí. En producción el simulado nunca se usa, aunque se pida.
     */
    'emisor' => env('GUIAS_EMISOR', in_array(env('APP_ENV'), ['local', 'testing'], true) ? 'simulado' : 'ninguno'),

    // Desde cuántos minutos en espera se avisa: puede ser una caída del servicio (doc 12).
    'minutos_de_alerta' => 10,
];
