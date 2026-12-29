<?php

return [
    // Dirección de la web que va en los correos. Nunca se toma de la petición.
    'url_web' => rtrim((string) env('WEB_URL', 'http://localhost:3030'), '/'),

    'clave_minimo' => 12,
    'clave_maximo' => 128,

    // Pausa por intentos fallidos: a los 5, y cada vez más larga si se repite en 24 horas.
    'intentos' => 5,
    'intentos_por_correo' => 25, // desde cualquier lugar, por si se reparten entre muchas IP
    'pausas_minutos' => [5, 15, 30, 60],

    // Un ingreso rechazado tarda al menos esto. Debe superar lo que tarda revisar una contraseña en el servidor.
    'demora_minima_ms' => (int) env('INGRESO_DEMORA_MS', 600),

    'segundo_factor_minutos' => 5, // para escribir el código después de la contraseña
    'recuperacion_minutos' => 60,
    'invitacion_dias' => 7,

    // El acceso dura poco y se renueva solo. Sin uso, la sesión se cierra a las 12 horas; con uso, a los 7 días.
    'acceso_minutos' => 15,
    'inactividad_horas' => 12,
    'sesion_dias' => 7,
    'cookie_segura' => (bool) env('COOKIE_SEGURA', true),
];
