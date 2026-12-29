<?php

return [
    'defaults' => ['guard' => 'web', 'passwords' => null],

    // La sesión se guarda en la tabla «sesion»; la reconoce AccesoServiceProvider.
    'guards' => ['web' => ['driver' => 'sesion-nubecarga']],

    'providers' => [],
    'passwords' => [],
];
