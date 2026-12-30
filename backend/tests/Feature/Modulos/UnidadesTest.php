<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CasoConBase;
use Tests\ConEmpresas;

class UnidadesTest extends CasoConBase
{
    use ConEmpresas;

    private function tracto(array $cambios = []): array
    {
        return $cambios + ['tipo' => 'TRACTO', 'placa' => 'V2J-841', 'configuracion' => 'T3', 'carga_util_kg' => null, 'marca' => 'Volvo', 'modelo' => 'FH 460', 'anio' => 2021, 'propio' => true];
    }

    private function carreta(array $cambios = []): array
    {
        return $cambios + ['tipo' => 'CARRETA', 'placa' => 'R1A-882', 'configuracion' => 'S3', 'carroceria' => 'PLATAFORMA', 'carga_util_kg' => 30000, 'marca' => null, 'modelo' => null, 'anio' => 2020, 'propio' => true];
    }

    private function camion(array $cambios = []): array
    {
        return $this->tracto($cambios + ['tipo' => 'CAMION', 'placa' => 'D1M-509', 'configuracion' => 'C2', 'carga_util_kg' => 12000, 'marca' => 'Hino', 'modelo' => '500', 'anio' => 2022]);
    }

    private function alta(array $datos): string
    {
        return $this->pedir('POST', '/unidades', $datos)->assertCreated()->json('data.id');
    }

    #[Test]
    public function taller_solo_mira_y_contabilidad_no_entra(): void
    {
        $id = $this->como($this->admin)->alta($this->tracto());
        $leer = ['/unidades', '/unidades/resumen', '/unidades/catalogos', '/unidades/exportacion', "/unidades/{$id}"];
        $escribir = [['POST', '/unidades'], ['PUT', "/unidades/{$id}"], ['POST', "/unidades/{$id}/desactivacion"], ['DELETE', "/unidades/{$id}/desactivacion"]];

        $this->como($this->persona('TALLER', 'Raúl'));
        foreach ($leer as $r) {
            $this->pedir('GET', $r)->assertOk();
        }
        foreach ($escribir as [$m, $r]) {
            $this->pedir($m, $r, $this->tracto())->assertForbidden();
        }
        $this->como($this->persona('CONTABILIDAD', 'Carla'));
        foreach ($leer as $r) {
            $this->pedir('GET', $r)->assertForbidden();
        }
        $this->como($this->persona('OPERACIONES', 'Omar'))->pedir('PUT', "/unidades/{$id}", $this->tracto(['anio' => 2020]))->assertOk();
    }

    #[Test]
    public function unidades_de_otra_empresa_no_existen(): void
    {
        [$ajena, $otroAdmin] = $this->empresa();
        $this->como($otroAdmin);
        $ids = [$this->alta($this->tracto()), $this->alta($this->carreta())];
        $this->como($this->admin);
        $this->pedir('GET', '/unidades')->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/unidades/resumen')->assertJsonPath('data.tractos', 0)->assertJsonPath('data.carretas', 0);
        foreach ($ids as $id) {
            foreach ([['GET', ''], ['PUT', ''], ['POST', '/desactivacion'], ['DELETE', '/desactivacion']] as [$m, $resto]) {
                $this->pedir($m, "/unidades/{$id}{$resto}", $this->tracto())->assertNotFound();
            }
        }
        // La misma placa puede estar en dos empresas, y la respuesta no delata a la otra.
        $this->alta($this->tracto(['tenant_id' => $ajena]));
        $this->alta($this->carreta(['tenant_id' => $ajena]));
        $this->pedir('GET', '/unidades')->assertJsonPath('meta.total', 2);
        // La segunda barrera: aunque el código olvide el filtro.
        foreach (['vehiculo', 'remolque'] as $tabla) {
            $this->assertSame(1, $this->contexto()->durante($this->tenant, fn () => DB::table($tabla)->count()));
            $this->assertSame(1, $this->contexto()->durante($ajena, fn () => DB::table($tabla)->count()));
        }
    }

    #[Test]
    public function el_tracto_y_la_carreta_guardan_cada_uno_su_parte(): void
    {
        $this->como($this->admin);
        $tracto = $this->alta($this->tracto(['placa' => ' v2j 841 ', 'carroceria' => 'TOLVA']));
        $carreta = $this->alta($this->carreta());
        $this->pedir('GET', "/unidades/{$tracto}")->assertJsonPath('data.placa', 'V2J-841')->assertJsonPath('data.configuracion', 'T3')
            ->assertJsonPath('data.carga_util_kg', null)->assertJsonPath('data.carroceria', null)->assertJsonMissingPath('data.tenant_id');
        $this->pedir('GET', "/unidades/{$carreta}")->assertJsonPath('data.configuracion', 'S3')->assertJsonPath('data.carroceria.nombre', 'Plataforma')->assertJsonPath('data.carga_util_kg', 30000);
        $this->contexto()->durante($this->tenant, function (): void {
            $this->assertSame(['V2J841'], Vehiculo::pluck('placa')->all());
            $this->assertSame(['R1A882'], Remolque::pluck('placa')->all());
        });

        $this->pedir('PUT', "/unidades/{$tracto}", $this->camion(['placa' => 'V2J-841']))->assertOk();
        $this->pedir('PUT', "/unidades/{$tracto}", $this->carreta())->assertUnprocessable()->assertJsonPath('error.codigo', 'TIPO_NO_CAMBIA')->assertJsonPath('error.campo', 'tipo');
        $this->pedir('PUT', "/unidades/{$carreta}", $this->tracto(['placa' => 'R1A-882']))->assertUnprocessable()->assertJsonPath('error.codigo', 'TIPO_NO_CAMBIA');
    }

    #[Test]
    public function una_placa_es_de_una_sola_unidad_aunque_sea_carreta(): void
    {
        $this->como($this->admin);
        $tracto = $this->alta($this->tracto());
        $carreta = $this->alta($this->carreta());
        $this->pedir('POST', '/unidades', $this->camion(['placa' => 'V2J841']))->assertUnprocessable()->assertJsonPath('error.campo', 'placa')
            ->assertJsonPath('error.mensaje', 'Ya tiene registrada la placa V2J-841, de un tracto. Búsquela en la lista en vez de crear otra.');
        $this->pedir('POST', '/unidades', $this->carreta(['placa' => 'V2J-841']))->assertUnprocessable()->assertJsonPath('error.codigo', 'PLACA_REPETIDA');
        $this->pedir('PUT', "/unidades/{$tracto}", $this->tracto(['placa' => 'R1A-882']))->assertUnprocessable()->assertJsonPath('error.codigo', 'PLACA_REPETIDA');
        $this->pedir('POST', "/unidades/{$carreta}/desactivacion")->assertOk();
        $this->assertStringContainsString('Está inactiva', $this->pedir('POST', '/unidades', $this->tracto(['placa' => 'R1A-882']))->assertUnprocessable()->json('error.mensaje'));
        $this->pedir('GET', '/unidades')->assertJsonPath('meta.total', 2);
    }

    #[Test]
    #[TestWith([['placa' => 'V2J-84'], 'placa', 'La placa tiene 6 letras y números, y escribió 5.'])]
    #[TestWith([['placa' => ['x']], 'placa', null])]
    #[TestWith([['tipo' => 'MOTO'], 'tipo', null])]
    #[TestWith([['tipo' => ['CAMION']], 'tipo', null])]
    #[TestWith([['configuracion' => 'T3S3'], 'configuracion', 'Esa configuración no corresponde a un camión. Elija una de la lista.'])]
    #[TestWith([['configuracion' => 'S3'], 'configuracion', null])]
    #[TestWith([['tipo' => 'CARRETA', 'configuracion' => 'S3'], 'carroceria', 'Falta la carrocería.'])]
    #[TestWith([['tipo' => 'CARRETA', 'configuracion' => 'S3', 'carroceria' => 'OTRA'], 'carroceria', null])]
    #[TestWith([['carga_util_kg' => null], 'carga_util_kg', 'Falta la carga útil.'])]
    #[TestWith([['carga_util_kg' => 0], 'carga_util_kg', null])]
    #[TestWith([['carga_util_kg' => 12.5], 'carga_util_kg', null])]
    #[TestWith([['anio' => 1900], 'anio', null])]
    #[TestWith([['anio' => 2090], 'anio', null])]
    #[TestWith([['propio' => null], 'propio', null])]
    public function rechaza_datos_malos_y_dice_cual(array $malo, string $campo, ?string $mensaje): void
    {
        $r = $this->como($this->admin)->pedir('POST', '/unidades', $this->camion($malo))->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        if ($mensaje !== null) {
            $r->assertJsonPath('error.mensaje', $mensaje);
        }
        $this->assertStringNotContainsString('_', $r->json('error.mensaje'));
        $this->pedir('GET', '/unidades')->assertJsonPath('meta.total', 0);
    }

    #[Test]
    public function los_cambios_quedan_en_la_auditoria_en_palabras(): void
    {
        $this->como($this->admin);
        $this->travel(1)->seconds();
        $id = $this->alta($this->carreta());
        $this->travel(1)->seconds();
        $this->pedir('PUT', "/unidades/{$id}", $this->carreta())->assertOk(); // Sin cambios no se registra nada.
        $this->pedir('PUT', "/unidades/{$id}", $this->carreta(['carroceria' => 'CAMA_BAJA', 'carga_util_kg' => 28500, 'propio' => false, 'placa' => 'R1A-883']))->assertOk();
        $this->travel(1)->seconds();
        $this->pedir('POST', "/unidades/{$id}/desactivacion")->assertOk();
        $this->pedir('POST', "/unidades/{$id}/desactivacion")->assertOk();
        $this->travel(1)->seconds();
        $this->pedir('DELETE', "/unidades/{$id}/desactivacion")->assertOk();
        $this->assertSame(['INGRESO', 'CREO', 'MODIFICO', 'DESACTIVO', 'ACTIVO'], $this->auditoria());

        $filas = $this->pedir('GET', '/auditoria?grupo=UNIDADES&buscar=r1a-88&orden=fecha&direccion=asc')->assertJsonPath('meta.total', 4)->json('data');
        $this->assertSame('R1A-883', $filas[1]['sobre']);
        $this->assertSame('Placa: R1A-882. Carrocería: Plataforma. Carga útil: 30,000 kg. Propia: sí', $filas[1]['antes']);
        $this->assertSame('Placa: R1A-883. Carrocería: Cama baja. Carga útil: 28,500 kg. Propia: no', $filas[1]['despues']);
        $this->assertStringContainsString('Tipo: Carreta. Configuración: S3', $filas[0]['despues']);
        $this->pedir('GET', '/auditoria?grupo=CLIENTES')->assertJsonPath('meta.total', 0);
    }

    #[Test]
    public function la_lista_junta_todo_busca_filtra_ordena_pagina_y_exporta(): void
    {
        $this->como($this->admin);
        $this->alta($this->tracto());
        $this->alta($this->carreta());
        $this->alta($this->carreta(['placa' => 'R2A-118', 'carroceria' => 'CISTERNA', 'carga_util_kg' => 28000]));
        for ($i = 10; $i < 20; $i++) {
            $this->alta($this->camion(['placa' => "D1M-5{$i}", 'carga_util_kg' => $i * 1000, 'marca' => '=1+1']));
        }
        $placas = fn (string $q) => array_column($this->pedir('GET', "/unidades?{$q}")->assertOk()->json('data'), 'placa');
        $this->assertSame(['V2J-841'], $placas('buscar=v2j-8'));
        $this->assertSame(['V2J-841'], $placas('buscar=V2J8'));
        $this->assertSame(['V2J-841'], $placas('buscar=volvo%20fh'));
        $this->assertSame(['R1A-882', 'R2A-118'], $placas('tipo=CARRETA'));
        $this->assertSame(['R2A-118'], $placas('carroceria=CISTERNA'));
        $this->assertSame(['V2J-841'], $placas('configuracion=T3'));
        $this->assertSame(['R1A-882', 'R2A-118', 'D1M-519'], array_slice($placas('orden=carga_util&direccion=desc&por_pagina=10'), 0, 3));
        $todas = [...$placas('por_pagina=10'), ...$placas('por_pagina=10&pagina=2')];
        $this->assertCount(13, array_unique($todas));
        foreach (['orden=tenant_id', 'tipo=OTRO', 'carroceria=X', 'configuracion=X', 'estado=X'] as $malo) {
            $this->pedir('GET', "/unidades?{$malo}")->assertUnprocessable();
        }
        $this->pedir('GET', '/unidades/resumen')->assertJsonPath('data', ['tractos' => 1, 'camiones' => 10, 'carretas' => 2, 'inactivas' => 0, 'por_carroceria' => $this->pedir('GET', '/unidades/resumen')->json('data.por_carroceria')])
            ->assertJsonCount(2, 'data.por_carroceria');

        $lector = new Reader;
        $lector->open($this->pedir('GET', '/unidades/exportacion?tipo=CAMION')->assertOk()->baseResponse->getFile()->getPathname());
        $texto = '';
        foreach ($lector->getSheetIterator() as $hoja) {
            foreach ($hoja->getRowIterator() as $fila) {
                $texto .= json_encode($fila->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
            }
        }
        $lector->close();
        $this->assertStringContainsString('"D1M-510","Camión","C2","",10000,"=1+1","500","2022","Propia","Activa"', $texto);
        $this->assertStringNotContainsString('V2J-841', $texto);
        $this->assertContains('EXPORTO', $this->auditoria());
    }

    #[Test]
    public function los_catalogos_son_cerrados(): void
    {
        $d = $this->como($this->admin)->pedir('GET', '/unidades/catalogos')->assertOk()->json('data');
        $this->assertCount(8, $d['carrocerias']);
        $this->assertSame(['T2', 'T3'], array_column(array_filter($d['configuraciones'], fn ($c) => $c['tipo'] === 'TRACTO'), 'codigo'));
        foreach (['pieza_vehicular', 'tipo_carroceria'] as $tabla) {
            $this->assertFalse(DB::selectOne("SELECT has_table_privilege('{$tabla}', 'INSERT') OR has_table_privilege('{$tabla}', 'UPDATE') OR has_table_privilege('{$tabla}', 'DELETE') AS x")->x);
        }
        $this->expectException(QueryException::class);
        $this->contexto()->durante($this->tenant, fn () => Vehiculo::create(['placa' => 'V2J841', 'tipo' => 'TRACTO', 'configuracion' => 'C2', 'propio' => true]));
    }
}
