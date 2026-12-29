<?php

// Cada módulo declara sus rutas en app/Modulos/<Modulo>/Interfaz/rutas.php y se cargan solas bajo /api/v1.

foreach (glob(app_path('Modulos/*/Interfaz/rutas.php')) ?: [] as $rutas) {
    require $rutas;
}
