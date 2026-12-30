<?php

namespace Tests\Feature\Compartido;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\ContextoTenant;
use App\Compartido\Tenencia\PerteneceATenant;
use App\Compartido\Tenencia\SinTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\CasoConBase;

class AislamientoTest extends CasoConBase
{
    private const A = '01900000-0000-7000-8000-00000000000a';

    private const B = '01900000-0000-7000-8000-00000000000b';

    protected function setUp(): void
    {
        parent::setUp();
        $dueno = DB::connection('pgsql_dueno');
        $dueno->statement('DROP TABLE IF EXISTS dato_de_prueba');
        $dueno->statement('CREATE TABLE dato_de_prueba (id uuid PRIMARY KEY, tenant_id uuid NOT NULL, nombre text NOT NULL)');
        $dueno->select("SELECT aislar_por_tenant('dato_de_prueba')");

        foreach ([self::A => 'de A', self::B => 'de B'] as $tenant => $nombre) {
            $this->contexto()->fijar($tenant);
            DatoDePrueba::create(['nombre' => $nombre]);
        }
        $this->contexto()->limpiar();
    }

    protected function tearDown(): void
    {
        DB::connection('pgsql_dueno')->statement('DROP TABLE IF EXISTS dato_de_prueba');
        parent::tearDown();
    }

    private function contexto(): ContextoTenant
    {
        return $this->app->make(ContextoTenant::class);
    }

    private function fallaEnLaBase(string $estado, callable $accion): void
    {
        try {
            $accion();
        } catch (QueryException $e) {
            $this->assertSame($estado, $e->getCode());

            return;
        }
        $this->fail('PostgreSQL debió rechazarlo.');
    }

    #[Test]
    public function cada_empresa_ve_solo_lo_suyo(): void
    {
        $this->contexto()->fijar(self::A);
        $this->assertSame(['de A'], DatoDePrueba::pluck('nombre')->all());

        $this->contexto()->fijar(self::B);
        $this->assertSame(['de B'], DatoDePrueba::pluck('nombre')->all());
    }

    #[Test]
    public function la_base_bloquea_aunque_el_codigo_olvide_el_filtro(): void
    {
        $this->contexto()->fijar(self::A);

        $this->assertSame(['de A'], DB::table('dato_de_prueba')->pluck('nombre')->all());
        $this->assertSame(['de A'], DatoDePrueba::withoutGlobalScopes()->pluck('nombre')->all());
        $this->assertSame(0, DB::table('dato_de_prueba')->where('tenant_id', self::B)->count());
    }

    #[Test]
    public function sin_empresa_fijada_no_se_ve_nada(): void
    {
        $this->assertSame(0, DB::table('dato_de_prueba')->count());
        $this->expectException(SinTenant::class);
        DatoDePrueba::count();
    }

    #[Test]
    public function no_se_puede_escribir_en_otra_empresa(): void
    {
        $this->contexto()->fijar(self::A);

        $this->assertSame(0, DB::table('dato_de_prueba')->where('nombre', 'de B')->update(['nombre' => 'robado']));
        $this->fallaEnLaBase('42501', fn () => DB::table('dato_de_prueba')
            ->insert(['id' => (new DatoDePrueba)->newUniqueId(), 'tenant_id' => self::B, 'nombre' => 'intruso']));
        $this->fallaEnLaBase('42501', fn () => DB::table('dato_de_prueba')->update(['tenant_id' => self::B]));
    }

    #[Test]
    public function el_modelo_ignora_la_empresa_recibida_y_no_deja_cambiarla(): void
    {
        $this->contexto()->fijar(self::A);
        $dato = DatoDePrueba::create(['nombre' => 'nuevo', 'tenant_id' => self::B]);
        $this->assertSame(self::A, $dato->tenant_id);

        $this->expectException(LogicException::class);
        $dato->update(['tenant_id' => self::B]);
    }

    #[Test]
    public function el_bloqueo_tambien_vale_para_el_dueno_de_las_tablas(): void
    {
        $this->assertSame(0, DB::connection('pgsql_dueno')->table('dato_de_prueba')->count());
    }

    #[Test]
    public function la_app_no_puede_borrar_ni_cambiar_la_estructura_ni_quitar_el_bloqueo(): void
    {
        $this->contexto()->fijar(self::A);

        $this->fallaEnLaBase('42501', fn () => DB::table('dato_de_prueba')->delete());
        $this->fallaEnLaBase('42501', fn () => DB::statement('TRUNCATE dato_de_prueba'));
        $this->fallaEnLaBase('42501', fn () => DB::statement('ALTER TABLE dato_de_prueba DISABLE ROW LEVEL SECURITY'));
        $this->fallaEnLaBase('42501', fn () => DB::statement('CREATE TABLE otra (id int)'));
        $this->fallaEnLaBase('42501', fn () => DB::statement('SET ROLE nubecarga_dueno'));
        $this->fallaEnLaBase('42501', fn () => DB::select('SELECT * FROM migrations'));
    }

    #[Test]
    public function los_usuarios_de_la_base_no_tienen_privilegios_especiales(): void
    {
        foreach (['pgsql' => 'nubecarga_app', 'pgsql_dueno' => 'nubecarga_dueno', 'pgsql_plataforma' => 'nubecarga_plataforma'] as $conexion => $usuario) {
            $rol = DB::connection($conexion)->selectOne('SELECT rolname, rolsuper, rolbypassrls, rolcreaterole FROM pg_roles WHERE rolname = current_user');
            $this->assertSame([$usuario, false, false, false], array_values((array) $rol));
        }
    }

    #[Test]
    public function ninguna_tabla_con_tenant_queda_sin_bloqueo(): void
    {
        $dueno = DB::connection('pgsql_dueno');
        $this->assertSame([], $dueno->table('tabla_sin_aislamiento')->pluck('tabla')->all());

        $dueno->beginTransaction();
        $dueno->statement('CREATE TABLE olvidada (tenant_id uuid NOT NULL)');
        $this->assertSame(['olvidada'], $dueno->table('tabla_sin_aislamiento')->pluck('tabla')->all());
        $dueno->rollBack();
    }

    #[Test]
    public function la_empresa_se_mantiene_si_la_conexion_se_reabre(): void
    {
        $this->contexto()->fijar(self::A);
        DB::purge('pgsql');
        $this->assertSame(['de A'], DB::table('dato_de_prueba')->pluck('nombre')->all());

        DB::connection()->disconnect();
        $this->assertSame(['de A'], DB::table('dato_de_prueba')->pluck('nombre')->all());
    }

    #[Test]
    public function deshacer_una_transaccion_no_devuelve_la_empresa_anterior(): void
    {
        $this->contexto()->fijar(self::A);
        DB::beginTransaction();
        $this->contexto()->limpiar();
        DB::rollBack();
        $this->assertSame(0, DB::table('dato_de_prueba')->count());

        DB::beginTransaction();
        $this->contexto()->fijar(self::B);
        DB::rollBack();
        $this->assertSame(['de B'], DB::table('dato_de_prueba')->pluck('nombre')->all());
    }

    #[Test]
    public function una_tarea_en_cola_no_hereda_la_empresa_anterior(): void
    {
        $tarea = new SyncJob($this->app, '{}', 'redis', 'default');

        $this->contexto()->fijar(self::A);
        event(new JobProcessing('sync', $tarea));
        $this->assertSame(self::A, $this->contexto()->id());

        event(new JobProcessing('redis', $tarea));
        $this->assertNull($this->contexto()->id());
        $this->assertSame(0, DB::table('dato_de_prueba')->count());
    }
}

class DatoDePrueba extends Model
{
    use ConUlid, PerteneceATenant;

    protected $table = 'dato_de_prueba';

    public $timestamps = false;

    protected $guarded = [];
}
