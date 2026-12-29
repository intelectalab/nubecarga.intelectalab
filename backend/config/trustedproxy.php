<?php

return [
    // Direcciones desde las que se acepta la IP que informa el servidor web, separadas por comas.
    // Ese servidor debe reemplazar X-Forwarded-For, no completarla: si no, el navegador podría inventar su IP.
    'proxies' => array_filter(explode(',', (string) env('PROXIES_DE_CONFIANZA', ''))),
];
