<?php

use App\Modulos\Acceso\Infraestructura\AccesoServiceProvider;
use App\Modulos\Guias\Infraestructura\GuiasServiceProvider;
use App\Modulos\Sitio\Infraestructura\SitioServiceProvider;
use App\Modulos\Superadmin\Infraestructura\SuperadminServiceProvider;
use App\Modulos\Tarifario\Infraestructura\TarifarioServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    AccesoServiceProvider::class,
    GuiasServiceProvider::class,
    SitioServiceProvider::class,
    SuperadminServiceProvider::class,
    TarifarioServiceProvider::class,
];
