<?php

namespace Tests;

use App\Compartido\Tenencia\ContextoTenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Pruebas contra PostgreSQL real, porque el bloqueo entre empresas es parte de lo que se prueba. */
abstract class CasoConBase extends TestCase
{
    private static bool $preparada = false;

    protected function setUp(): void
    {
        parent::setUp();

        // Seguro: esto borra y rehace la base. Nunca en otra que no sea la de pruebas.
        foreach (['pgsql', 'pgsql_dueno', 'pgsql_plataforma'] as $nombre) {
            $base = DB::connection($nombre)->selectOne('SELECT current_database() AS base')->base;
            if ($base !== 'nubecarga_prueba') {
                throw new RuntimeException("Las pruebas solo corren en nubecarga_prueba y «{$nombre}» apunta a «{$base}». No se borró nada.");
            }
        }

        if (! self::$preparada) {
            Artisan::call('migrate:fresh', ['--database' => 'pgsql_dueno', '--force' => true]);
            self::$preparada = true;
        }

        $this->app->make(ContextoTenant::class)->limpiar();
    }

    protected function tearDown(): void
    {
        DB::disconnect('pgsql');
        DB::disconnect('pgsql_dueno');
        DB::disconnect('pgsql_plataforma');
        parent::tearDown();
    }
}
