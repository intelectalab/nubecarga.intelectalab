<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CasoConBase;
use Tests\ConEmpresas;

class RutasTest extends CasoConBase
{
    use ConEmpresas;

    private function datos(array $cambios = []): array
    {
        return $cambios + ['nombre' => 'Ruta del Sur', 'origen_ubigeo' => $this->distrito('Ate'), 'destino_ubigeo' => $this->distrito('Cayma'), 'km_reales' => 1012];
    }

    private function distrito(string $nombre, string $departamento = '%'): string
    {
        return DB::table('ubigeo')->whereRaw('lower(distrito) = lower(?)', [$nombre])->whereRaw('lower(departamento) LIKE lower(?)', [$departamento])->orderBy('codigo')->value('codigo');
    }

    private function ruta(array $cambios = []): string
    {
        return $this->pedir('POST', '/rutas', $this->datos($cambios))->assertCreated()->json('data.id');
    }

    #[Test]
    public function contabilidad_solo_las_ve_y_taller_ni_eso(): void
    {
        $id = $this->como($this->admin)->ruta();
        $leer = [['GET', '/rutas'], ['GET', '/rutas/resumen'], ['GET', '/rutas/exportacion'], ['GET', "/rutas/{$id}"]];
        $escribir = [['POST', '/rutas'], ['PUT', "/rutas/{$id}"], ['POST', "/rutas/{$id}/desactivacion"], ['DELETE', "/rutas/{$id}/desactivacion"]];
        foreach (['TALLER' => [false, false], 'CONTABILIDAD' => [true, false], 'OPERACIONES' => [true, true]] as $rol => [$ve, $gestiona]) {
            $this->como($this->persona($rol, $rol));
            foreach ($leer as [$m, $r]) {
                $this->assertSame($ve ? 200 : 403, $this->pedir($m, $r)->getStatusCode(), "{$rol} {$m} {$r}");
            }
            foreach ($escribir as [$m, $r]) {
                $estado = $this->pedir($m, $r, $this->datos($m === 'POST' ? ['nombre' => "De {$rol}"] : []))->getStatusCode();
                $this->assertSame($gestiona, $estado < 300, "{$rol} {$m} {$r}: {$estado}");
                $gestiona ?: $this->assertSame(403, $estado);
            }
        }
    }

    #[Test]
    public function las_rutas_de_otra_empresa_no_existen(): void
    {
        [, $otro] = $this->empresa();
        $id = $this->como($otro)->ruta();
        $this->como($this->admin);
        $this->pedir('GET', '/rutas')->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/rutas/resumen')->assertJsonPath('data', ['activas' => 0, 'inactivas' => 0, 'con_tramo' => 0]);
        foreach ([['GET', ''], ['PUT', ''], ['POST', '/desactivacion'], ['DELETE', '/desactivacion']] as [$m, $resto]) {
            $this->pedir($m, "/rutas/{$id}{$resto}", $this->datos())->assertNotFound();
        }
        $this->ruta(); // El mismo nombre sirve en las dos empresas.
        $this->assertSame(1, $this->contexto()->durante($this->tenant, fn () => DB::table('ruta')->count()));
    }

    #[Test]
    #[TestWith([['nombre' => '  '], 'nombre'])]
    #[TestWith([['nombre' => null], 'nombre'])]
    #[TestWith([['origen_ubigeo' => 'Lima'], 'origen_ubigeo'])]
    #[TestWith([['origen_ubigeo' => '15'], 'origen_ubigeo'])]
    #[TestWith([['destino_ubigeo' => '999999'], 'destino_ubigeo'])]
    #[TestWith([['destino_ubigeo' => null], 'destino_ubigeo'])]
    #[TestWith([['km_reales' => null], 'km_reales'])]
    #[TestWith([['km_reales' => 0], 'km_reales'])]
    #[TestWith([['km_reales' => 5001], 'km_reales'])]
    #[TestWith([['km_reales' => 10.5], 'km_reales'])]
    #[TestWith([['km_reales' => 'mil'], 'km_reales'])]
    public function rechaza_datos_malos(array $malo, string $campo): void
    {
        $r = $this->como($this->admin)->pedir('POST', '/rutas', $this->datos($malo))->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        $this->assertStringNotContainsString('_', $r->json('error.mensaje'));
    }

    #[Test]
    public function el_nombre_no_se_repite_pero_el_camino_si(): void
    {
        $id = $this->como($this->admin)->ruta(['nombre' => '  Ruta   del Sur ']);
        $this->pedir('GET', "/rutas/{$id}")->assertJsonPath('data.nombre', 'Ruta del Sur')->assertJsonPath('data.km_reales', 1012)->assertJsonPath('data.origen.distrito', DB::table('ubigeo')->where('codigo', $this->distrito('Ate'))->value('distrito'));
        foreach (['ruta del sur', 'RUTA DEL SÚR'] as $igual) {
            $this->pedir('POST', '/rutas', $this->datos(['nombre' => $igual]))->assertUnprocessable()->assertJsonPath('error.codigo', 'RUTA_REPETIDA')->assertJsonPath('error.campo', 'nombre');
        }
        $otra = $this->ruta(['nombre' => 'Ruta del Sur por la sierra', 'km_reales' => 1180]);
        $this->pedir('PUT', "/rutas/{$otra}", $this->datos())->assertUnprocessable()->assertJsonPath('error.codigo', 'RUTA_REPETIDA');
        $this->pedir('PUT', "/rutas/{$id}", $this->datos(['nombre' => 'Ruta del sur', 'km_reales' => 1000]))->assertOk();
        $this->pedir('POST', "/rutas/{$id}/desactivacion")->assertOk();
        $this->assertStringContainsString('Está inactiva', $this->pedir('POST', '/rutas', $this->datos())->assertUnprocessable()->json('error.mensaje'));
        // Dentro del mismo distrito también se hacen viajes.
        $this->ruta(['nombre' => 'Local', 'destino_ubigeo' => $this->distrito('Ate'), 'km_reales' => 12]);
    }

    #[Test]
    public function un_distrito_que_dejo_de_existir_no_bloquea_corregir_la_ruta(): void
    {
        $id = $this->como($this->admin)->ruta();
        $cayma = $this->distrito('Cayma');
        $dueno = DB::connection('pgsql_dueno')->table('ubigeo')->where('codigo', $cayma);
        $dueno->clone()->update(['vigente_hasta' => '2026-01-01']);
        try {
            $this->pedir('PUT', "/rutas/{$id}", $this->datos(['km_reales' => 990]))->assertOk();
            $this->pedir('POST', '/rutas', $this->datos(['nombre' => 'Nueva']))->assertUnprocessable()->assertJsonPath('error.campo', 'destino_ubigeo');
            $this->pedir('PUT', "/rutas/{$id}", $this->datos(['origen_ubigeo' => $cayma]))->assertUnprocessable()->assertJsonPath('error.campo', 'origen_ubigeo');
        } finally {
            $dueno->update(['vigente_hasta' => null]);
        }
    }

    #[Test]
    public function busca_filtra_ordena_y_exporta(): void
    {
        $this->como($this->admin);
        $this->ruta();
        $trujillo = DB::table('tramo_anexo_ii')->where('destino', 'Trujillo')->value('id');
        $this->ruta(['nombre' => 'Norte corto', 'tramo_anexo_ii_id' => $trujillo, 'destino_ubigeo' => $this->distrito('Huanchaco'), 'km_reales' => 560]);
        $vuelta = $this->ruta(['nombre' => 'Vuelta del norte', 'origen_ubigeo' => $this->distrito('Huanchaco'), 'destino_ubigeo' => $this->distrito('Ate'), 'km_reales' => 565]);
        $this->pedir('POST', "/rutas/{$vuelta}/desactivacion")->assertOk();
        $de = fn (string $q) => array_column($this->pedir('GET', "/rutas?{$q}")->assertOk()->json('data'), 'nombre');
        $this->assertSame(['Norte corto', 'Ruta del Sur', 'Vuelta del norte'], $de(''));
        $this->assertSame(['Ruta del Sur', 'Vuelta del norte', 'Norte corto'], $de('orden=km&direccion=desc'));
        $this->assertSame(['Norte corto', 'Vuelta del norte'], $de('buscar=huanchaco'));
        $this->assertSame(['Ruta del Sur'], $de('buscar=arequípa'));
        $this->assertSame(['Norte corto'], $de('destino=13'));
        $this->assertSame(['Vuelta del norte'], $de('origen=13&estado=INACTIVO'));
        $this->assertSame([], $de('origen=13&estado=ACTIVO'));
        foreach (['origen', 'destino', 'estado', 'nombre'] as $orden) {
            $this->assertCount(3, $de("orden={$orden}&direccion=desc"));
        }
        foreach (['estado=X', 'origen=Lima', 'orden=tenant_id'] as $malo) {
            $this->pedir('GET', "/rutas?{$malo}")->assertUnprocessable();
        }
        $this->pedir('GET', '/rutas/resumen')->assertJsonPath('data', ['activas' => 2, 'inactivas' => 1, 'con_tramo' => 1]);

        $leer = function (string $q): array {
            $lector = new Reader;
            $lector->open($this->pedir('GET', "/rutas/exportacion?{$q}")->assertOk()->baseResponse->getFile()->getPathname());
            $filas = [];
            foreach ($lector->getSheetIterator() as $hoja) {
                foreach ($hoja->getRowIterator() as $fila) {
                    $filas[] = $fila->toArray();
                }
            }
            $lector->close();

            return $filas;
        };
        $filas = $leer('orden=km');
        $fila = array_values(array_filter($filas, fn ($f) => ($f[0] ?? null) === 'Vuelta del norte'))[0];
        $this->assertSame([565, 'Inactiva'], [$fila[7], $fila[12]]);
        $conTramo = array_values(array_filter($filas, fn ($f) => ($f[0] ?? null) === 'Norte corto'))[0];
        $this->assertSame([560, 'Trujillo', 'Lima - Aguas Verdes', 557.24, 157.48, 'Activa'], array_slice($conTramo, 7));
        $this->assertNotContains('Ruta del Sur', array_column($leer('origen=13'), 0));
    }

    #[Test]
    public function la_auditoria_lo_cuenta_en_palabras(): void
    {
        $id = $this->como($this->admin)->ruta();
        $this->travel(1)->seconds();
        $this->pedir('PUT', "/rutas/{$id}", $this->datos())->assertOk(); // Guardar sin cambios no deja registro.
        $this->pedir('PUT', "/rutas/{$id}", $this->datos(['km_reales' => 1020, 'destino_ubigeo' => $this->distrito('Huanchaco')]))->assertOk();
        $this->travel(1)->seconds();
        $this->pedir('POST', "/rutas/{$id}/desactivacion")->assertOk();
        $this->travel(1)->seconds();
        $this->pedir('DELETE', "/rutas/{$id}/desactivacion")->assertOk();
        $filas = $this->pedir('GET', '/auditoria?grupo=RUTAS&buscar=ruta del sur&orden=fecha&direccion=asc')->assertOk()->json('data');
        $this->assertSame(['Creó', 'Modificó', 'Desactivó', 'Activó'], array_column($filas, 'accion'));
        $this->assertSame(['Ruta del Sur'], array_values(array_unique(array_column($filas, 'sobre'))));
        $this->assertStringContainsString('Kilómetros reales: 1,012 km', $filas[1]['antes']);
        $this->assertStringContainsString('Kilómetros reales: 1,020 km', $filas[1]['despues']);
        $this->assertStringContainsStringIgnoringCase('Destino: Huanchaco, Trujillo, La Libertad', $filas[1]['despues']);
        $this->assertSame(1, $this->contexto()->durante($this->tenant, fn () => Ruta::count()));
    }
}
