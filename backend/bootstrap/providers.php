<?php

use App\Modulos\Acceso\Infraestructura\AccesoServiceProvider;
use App\Modulos\Sitio\Infraestructura\SitioServiceProvider;
use App\Modulos\Superadmin\Infraestructura\SuperadminServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    AccesoServiceProvider::class,
    SitioServiceProvider::class,
    SuperadminServiceProvider::class,
];
