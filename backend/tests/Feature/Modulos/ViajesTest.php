<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Auditoria\Dominio\Accion;
use App\Modulos\Documentos\Infraestructura\DocumentoAdjunto;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use App\Modulos\Viajes\Infraestructura\Modelos\AsignacionDeViaje;
use App\Modulos\Viajes\Infraestructura\Modelos\SolicitudDeFlete;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CasoConBase;
use Tests\ConEmpresas;

/** Solicitudes de flete y órdenes de viaje (docs 05 y 07). */
class ViajesTest extends CasoConBase
{
    use ConEmpresas;

    protected function setUpTraits(): array
    {
        $this->travelTo(now()->parse('2027-03-10 12:00:00', 'America/Lima'));

        return parent::setUpTraits();
    }

    private function en(?string $tenant, callable $hacer): mixed
    {
        return $this->contexto()->durante($tenant ?? $this->tenant, $hacer);
    }

    private function ruta(?string $tenant = null, string $nombre = 'Lima a Arequipa'): string
    {
        return $this->en($tenant, fn () => Ruta::firstOrCreate(['nombre' => $nombre], ['origen_ubigeo' => '150103', 'destino_ubigeo' => '040103', 'km_reales' => 1000])->id);
    }

    private function cliente(?string $tenant = null, string $nombre = 'Minera Sur SAC'): string
    {
        return $this->en($tenant, fn () => Cliente::firstOrCreate(['razon_social' => $nombre], ['tipo_documento' => 'DNI', 'numero_documento' => (string) random_int(10000000, 99999999), 'condicion_pago_dias' => 30])->id);
    }

    private function tracto(?string $tenant = null, string $placa = 'V2J841'): string
    {
        return $this->en($tenant, fn () => Vehiculo::firstOrCreate(['placa' => $placa], ['tipo' => 'TRACTO', 'configuracion' => 'T3', 'propio' => true])->id);
    }

    private function camion(int $carga = 8000, string $configuracion = 'C2', string $placa = 'C3A111'): string
    {
        return $this->en(null, fn () => Vehiculo::firstOrCreate(['placa' => $placa], ['tipo' => 'CAMION', 'configuracion' => $configuracion, 'propio' => true, 'carga_util_kg' => $carga])->id);
    }

    private function carreta(?string $tenant = null, string $placa = 'R1T882', int $carga = 32000): string
    {
        return $this->en($tenant, fn () => Remolque::firstOrCreate(['placa' => $placa], ['tipo' => 'CARRETA', 'configuracion' => 'S3', 'carroceria' => 'PLATAFORMA', 'carga_util_kg' => $carga])->id);
    }

    private function conductor(?string $tenant = null, string $nombres = 'Luis', ?string $licencia = '2028-01-01', ?string $sctr = '2028-01-01', string $categoria = 'A-IIIb'): string
    {
        return $this->en($tenant, function () use ($nombres, $licencia, $sctr, $categoria): string {
            if ($ya = Conductor::firstWhere('nombres', $nombres)) {
                return $ya->id;
            }
            $id = Conductor::create(['nombres' => $nombres, 'apellidos' => 'Paredes', 'tipo_documento' => 'DNI', 'numero_documento' => (string) random_int(10000000, 99999999)])->id;
            foreach (array_filter(['LICENCIA' => $licencia, 'SCTR' => $sctr]) as $tipo => $vence) {
                $this->documento('conductor', $id, $tipo, $vence, $tipo === 'LICENCIA' ? $categoria : null);
            }

            return $id;
        });
    }

    private function documento(string $entidad, string $id, string $tipo, string $vence, ?string $categoria = null): void
    {
        DocumentoAdjunto::create(['entidad' => $entidad, 'entidad_id' => $id, 'tipo' => $tipo, 'numero' => '1', 'categoria' => $categoria, 'fecha_vencimiento' => $vence,
            'nombre_archivo' => 'x.pdf', 'ruta_s3' => uniqid('x', true), 'tipo_mime' => 'application/pdf', 'tamano_bytes' => 1, 'huella_sha256' => str_repeat('a', 64), 'subido_por' => DB::table('usuario')->value('id')]);
    }

    /** Tarifa S/ 4,800 por viaje y peligrosa 15 %. */
    private function precios(): static
    {
        $this->como($this->admin);
        $desde = ['vigencia_desde' => '2027-03-10'];
        $this->pedir('POST', '/tarifas', $desde + ['ruta_id' => $this->ruta(), 'unidad' => 'T3S3', 'modelo' => 'VIAJE', 'precio_centimos' => 480000])->assertCreated();
        $this->pedir('POST', '/recargos', $desde + ['tipo' => 'PELIGROSA', 'forma' => 'PORCENTAJE', 'porcentaje_centesimos' => 1500])->assertCreated();

        return $this;
    }

    private function carga(array $cambios = []): array
    {
        return $cambios + [
            'cliente_id' => $this->cliente(), 'ruta_id' => $this->ruta(), 'origen_ubigeo' => '150103', 'origen_direccion' => 'Av. Argentina 1200', 'destino_ubigeo' => '040103', 'destino_direccion' => 'Km 5 Variante',
            'tipo_carga' => 'GENERAL', 'descripcion_carga' => 'Cemento', 'cantidad_declarada' => 28, 'unidad_medida' => 'TM',
        ];
    }

    private function datos(array $cambios = []): array
    {
        return $cambios + $this->carga() + [
            'salida' => '2027-03-11T05:00', 'fin' => '2027-03-13T18:00', 'vehiculo_id' => $this->tracto(), 'remolque_id' => $this->carreta(), 'conductor_id' => $this->conductor(),
            'programar' => true, 'subtotal_centimos' => 480000,
        ];
    }

    private function programar(array $cambios = []): TestResponse
    {
        return $this->pedir('POST', '/viajes', $this->datos($cambios));
    }

    private function solicitar(array $cambios = []): TestResponse
    {
        return $this->pedir('POST', '/solicitudes-flete', $this->carga($cambios) + ['fecha_requerida' => '2027-03-12']);
    }

    /** Otra unidad completa, para no chocar con la primera. */
    private function otra(): array
    {
        return ['vehiculo_id' => $this->tracto(null, 'V9Z999'), 'remolque_id' => $this->carreta(null, 'R9Z999'), 'conductor_id' => $this->conductor(null, 'Pedro')];
    }

    #[Test]
    public function solo_programa_quien_tiene_permiso_y_contabilidad_solo_mira(): void
    {
        $id = $this->precios()->programar()->assertCreated()->assertJsonPath('data.numero', 1)->json('data.id');
        $s = $this->solicitar()->assertCreated()->assertJsonPath('data.numero', 'SF-0001')->json('data.id');
        $mirar = [['GET', '/viajes'], ['GET', '/viajes/resumen'], ['GET', '/viajes/exportacion'], ['GET', "/viajes/{$id}"], ['GET', '/solicitudes-flete'], ['GET', '/solicitudes-flete/resumen'], ['GET', '/solicitudes-flete/exportacion'], ['GET', "/solicitudes-flete/{$s}"]];
        $cambiar = [['GET', '/viajes/opciones'], ['POST', '/viajes'], ['POST', '/viajes/revision'], ['PUT', "/viajes/{$id}"], ['DELETE', "/viajes/{$id}"],
            ['POST', '/solicitudes-flete'], ['POST', '/solicitudes-flete/desde-cotizacion'], ['PUT', "/solicitudes-flete/{$s}"], ['POST', "/solicitudes-flete/{$s}/anulacion"]];
        foreach (['TALLER' => 403, 'CONTABILIDAD' => 200] as $rol => $alMirar) {
            $this->como($this->persona($rol, $rol));
            foreach ($mirar as [$metodo, $ruta]) {
                $this->assertSame($alMirar, $this->pedir($metodo, $ruta)->getStatusCode(), "{$rol} {$metodo} {$ruta}");
            }
            foreach ($cambiar as [$metodo, $ruta]) {
                $this->assertSame(403, $this->pedir($metodo, $ruta)->getStatusCode(), "{$rol} {$metodo} {$ruta}");
            }
        }
        $this->como($this->persona('OPERACIONES', 'Olga'));
        $this->programar($this->otra())->assertCreated()->assertJsonPath('data.numero', 2);
    }

    #[Test]
    public function lo_de_otra_empresa_no_existe(): void
    {
        $mia = $this->precios()->programar()->json('data.id');
        $solicitud = $this->solicitar()->json('data.id');
        [$otra, $otro] = $this->empresa();
        $this->como($otro);
        $suyo = ['cliente_id' => $this->cliente($otra), 'ruta_id' => $this->ruta($otra), 'vehiculo_id' => $this->tracto($otra), 'remolque_id' => $this->carreta($otra), 'conductor_id' => $this->conductor($otra), 'precio_centimos' => 100000, 'subtotal_centimos' => 100000];

        $this->pedir('GET', "/viajes/{$mia}")->assertNotFound();
        $this->pedir('PUT', "/viajes/{$mia}", $this->datos($suyo))->assertNotFound();
        $this->pedir('DELETE', "/viajes/{$mia}")->assertNotFound();
        $this->pedir('GET', "/solicitudes-flete/{$solicitud}")->assertNotFound();
        $this->pedir('PUT', "/solicitudes-flete/{$solicitud}", $this->carga($suyo) + ['fecha_requerida' => '2027-03-12'])->assertNotFound();
        $this->pedir('POST', "/solicitudes-flete/{$solicitud}/anulacion", ['motivo' => 'x'])->assertNotFound();
        $this->pedir('POST', '/viajes/revision', $this->datos($suyo) + ['viaje_id' => $mia])->assertNotFound();
        $this->pedir('POST', '/viajes/revision', $this->datos($suyo) + ['solicitud_id' => $solicitud])->assertNotFound();
        $this->programar($suyo + ['solicitud_id' => $solicitud])->assertNotFound();
        foreach (['/viajes', '/solicitudes-flete'] as $lista) {
            $this->pedir('GET', $lista)->assertJsonPath('meta.total', 0);
            $this->pedir('GET', "{$lista}/resumen")->assertJsonPath('data.clientes', []);
        }
        $this->pedir('GET', '/viajes/opciones')->assertJsonCount(1, 'data.vehiculos')->assertJsonCount(1, 'data.remolques')->assertJsonCount(1, 'data.conductores')->assertJsonCount(1, 'data.clientes')->assertJsonCount(1, 'data.rutas');

        // Tampoco puede armar una orden con algo ajeno.
        foreach (['cliente_id' => $this->cliente(), 'ruta_id' => $this->ruta(), 'vehiculo_id' => $this->tracto(), 'remolque_id' => $this->carreta(), 'conductor_id' => $this->conductor(), 'sucursal_id' => $this->sucursal('Lima')] as $campo => $ajeno) {
            $this->programar([$campo => $ajeno] + $suyo)->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        }
        // Un borrador tampoco guarda nada ajeno: la llave de la base incluye la empresa.
        $this->assertSame(0, $this->en($otra, fn () => Viaje::count()));
        $this->programar($suyo + ['tenant_id' => $this->tenant])->assertCreated()->assertJsonPath('data.numero', 1);
        $this->assertSame(1, $this->en($otra, fn () => Viaje::count()));
        $this->assertSame(1, $this->en(null, fn () => Viaje::count()));
    }

    #[Test]
    public function un_borrador_con_una_unidad_ajena_no_se_guarda(): void
    {
        $this->precios();
        [$otra] = $this->empresa();
        foreach (['vehiculo_id' => $this->tracto($otra), 'remolque_id' => $this->carreta($otra), 'conductor_id' => $this->conductor($otra)] as $campo => $ajeno) {
            $this->programar([$campo => $ajeno, 'programar' => false])->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        }
        $this->assertSame(0, $this->en(null, fn () => Viaje::count()));
    }

    #[Test]
    public function cada_persona_ve_las_de_sus_sucursales_y_no_el_detalle_de_las_otras(): void
    {
        $this->precios();
        [$lima, $puno] = [$this->sucursal('Lima'), $this->sucursal('Puno')];
        $dePuno = $this->programar(['sucursal_id' => $puno])->assertCreated()->json('data.id');
        $solicitudDePuno = $this->solicitar(['sucursal_id' => $puno])->json('data.id');

        $this->como($this->persona('OPERACIONES', 'Olga', [$lima]));
        $this->pedir('GET', '/viajes')->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/solicitudes-flete')->assertJsonPath('meta.total', 0);
        $this->pedir('GET', "/viajes/{$dePuno}")->assertNotFound();
        $this->pedir('DELETE', "/viajes/{$dePuno}")->assertNotFound();
        $this->pedir('PUT', "/viajes/{$dePuno}", $this->datos())->assertNotFound();
        $this->pedir('POST', "/solicitudes-flete/{$solicitudDePuno}/anulacion", ['motivo' => 'x'])->assertNotFound();
        $this->programar(['solicitud_id' => $solicitudDePuno])->assertNotFound();
        $this->programar(['sucursal_id' => $puno])->assertUnprocessable()->assertJsonPath('error.campo', 'sucursal_id');

        // La unidad ocupada se avisa sin decir en qué orden.
        $mensaje = $this->programar()->assertUnprocessable()->assertJsonPath('error.campo', 'vehiculo_id')->json('error.mensaje');
        $this->assertStringContainsString('en otra sucursal', $mensaje);
        $this->assertStringNotContainsString('orden 1', $mensaje);

        $suya = $this->programar($this->otra())->assertCreated()->json('data.id');
        $this->pedir('GET', "/viajes/{$suya}")->assertJsonPath('data.sucursal', 'Lima');

        // Con la misma sucursal sí se nombra.
        $this->como($this->persona('OPERACIONES', 'Raúl', [$puno]));
        $this->assertStringContainsString('en la orden 1', $this->programar()->json('error.mensaje'));
    }

    #[Test]
    public function el_flete_sale_del_tarifario_y_un_precio_que_cambio_no_se_programa(): void
    {
        $this->precios();
        $peligrosa = ['tipo_carga' => 'PELIGROSA', 'recargos' => [['tipo' => 'PELIGROSA']]];
        $this->pedir('POST', '/viajes/revision', $this->datos($peligrosa))->assertOk()->assertJsonPath('data.precio.origen', 'TARIFA')->assertJsonPath('data.precio.subtotal', 552000)
            ->assertJsonPath('data.configuracion', 'T3S3')->assertJsonPath('data.carga_util_kg', 32000)->assertJsonPath('data.impedimentos', []);
        $this->programar($peligrosa)->assertStatus(409)->assertJsonPath('error.codigo', 'PRECIO_CAMBIO');
        $this->programar(['subtotal_centimos' => null] + $peligrosa)->assertStatus(409);
        $id = $this->programar(['subtotal_centimos' => 552000] + $peligrosa)->assertCreated()->json('data.id');
        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.subtotal', 552000)->assertJsonPath('data.solo_flete', 480000)->assertJsonPath('data.origen_precio', 'TARIFA')->assertJsonPath('data.fuera_de_tarifario', false)
            ->assertJsonPath('data.peso_kg', 28000)->assertJsonPath('data.declarado', '28 toneladas')->assertJsonPath('data.unidad', 'V2J-841')->assertJsonPath('data.carreta', 'R1T-882')->assertJsonPath('data.estado', 'PROGRAMADO')
            ->assertJsonPath('data.salida', '2027-03-11T10:00:00+00:00');

        // Sin tarifa se escribe el precio.
        $sinTarifa = ['ruta_id' => $this->ruta(null, 'Lima a Cusco')] + $this->otra();
        $this->programar($sinTarifa)->assertUnprocessable()->assertJsonPath('error.campo', 'precio_centimos');
        $manual = $this->programar($sinTarifa + ['precio_centimos' => 700000, 'subtotal_centimos' => 700000]);
        $manual->assertCreated();
        $this->pedir('GET', '/viajes/'.$manual->json('data.id'))->assertJsonPath('data.precio_manual', 700000)->assertJsonPath('data.fuera_de_tarifario', true);
    }

    #[Test]
    #[TestWith([['peso_canonico_kg' => null, 'cantidad_declarada' => 20, 'unidad_medida' => 'PALLET'], 'peso_canonico_kg'])]
    #[TestWith([['origen_direccion' => ' '], 'origen_direccion'])]
    #[TestWith([['destino_direccion' => null], 'destino_direccion'])]
    #[TestWith([['salida' => null], 'fecha_programada'])]
    #[TestWith([['fin' => null], 'fecha_fin_estimada'])]
    #[TestWith([['vehiculo_id' => null], 'vehiculo_id'])]
    #[TestWith([['conductor_id' => null], 'conductor_id'])]
    #[TestWith([['salida' => '2027-03-09T05:00'], 'fecha_programada'])]
    #[TestWith([['fin' => '2027-03-11T05:00'], 'fecha_fin_estimada'])]
    #[TestWith([['remolque_id' => null], 'remolque_id'])]
    #[TestWith([['cantidad_declarada' => 32.001], 'peso_canonico_kg'])]
    #[TestWith([['cantidad_declarada' => 2.5, 'unidad_medida' => 'PALLET'], 'cantidad_declarada'])]
    #[TestWith([['unidad_medida' => 'CAJAS'], 'unidad_medida'])]
    #[TestWith([['tipo_carga' => 'OTRA'], 'tipo_carga'])]
    #[TestWith([['origen_ubigeo' => '999999'], 'origen_ubigeo'])]
    public function lo_que_impide_programar_dice_que_campo_corregir(array $malo, string $campo): void
    {
        $this->precios()->programar($malo)->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        $this->assertSame(0, $this->en(null, fn () => Viaje::count()));
    }

    #[Test]
    public function el_exceso_bloquea_con_la_carga_de_la_unidad_y_avisa_con_la_de_la_norma(): void
    {
        $this->precios();
        $norma = $this->pedir('POST', '/viajes/revision', $this->datos())->json('data.carga_util_norma_kg');
        $this->assertIsInt($norma);
        $grande = $this->carreta(null, 'R7G777', $norma + 5000);
        $r = $this->pedir('POST', '/viajes/revision', $this->datos(['remolque_id' => $grande, 'cantidad_declarada' => ($norma + 1000) / 1000]))->assertJsonPath('data.impedimentos', []);
        $this->assertStringContainsString('riesgo de multa', implode(' ', $r->json('data.avisos')));
        $this->programar(['remolque_id' => $grande, 'cantidad_declarada' => ($norma + 1000) / 1000])->assertCreated();
    }

    #[Test]
    public function licencia_y_sctr_bloquean_y_los_demas_documentos_solo_avisan(): void
    {
        $this->precios();
        foreach ([['Ana', '2027-03-12', '2028-01-01', 'A-IIIb', 'antes de que termine'], ['Beto', '2028-01-01', '2027-03-09', 'A-IIIb', 'SCTR venció'], ['Caro', null, '2028-01-01', 'A-IIIb', 'no tiene licencia'], ['Dani', '2028-01-01', '2028-01-01', 'A-IIb', 'no alcanza']] as [$nombre, $licencia, $sctr, $categoria, $dice]) {
            $r = $this->programar(['conductor_id' => $this->conductor(null, $nombre, $licencia, $sctr, $categoria)])->assertUnprocessable()->assertJsonPath('error.campo', 'conductor_id');
            $this->assertStringContainsString($dice, $r->json('error.mensaje'));
        }
        // El último día todavía vale.
        $justa = $this->conductor(null, 'Eva', '2027-03-13', '2027-03-13');
        $this->en(null, fn () => $this->documento('vehiculo', $this->tracto(), 'SOAT', '2027-03-01'));
        $r = $this->pedir('POST', '/viajes/revision', $this->datos(['conductor_id' => $justa]))->assertJsonPath('data.impedimentos', []);
        $this->assertContains('SOAT de V2J-841 venció el 01/03/2027.', $r->json('data.avisos'));
        $this->assertContains('R1T-882 no tiene registrado: Revisión técnica (CITV).', $r->json('data.avisos'));
        $this->programar(['conductor_id' => $justa])->assertCreated();

        // Con un camión de dos ejes la licencia A-IIb solo se avisa.
        $r = $this->pedir('POST', '/viajes/revision', $this->datos(['vehiculo_id' => $this->camion(), 'remolque_id' => null, 'cantidad_declarada' => 5, 'conductor_id' => $this->conductor(null, 'Dani'), 'precio_centimos' => 1000]));
        $r->assertJsonPath('data.impedimentos', []);
        $this->assertStringContainsString('12 toneladas', implode(' ', $r->json('data.avisos')));
    }

    #[Test]
    public function nadie_va_en_dos_viajes_a_la_vez(): void
    {
        $this->precios();
        $id = $this->programar()->json('data.id');
        $otra = $this->otra();
        foreach (['vehiculo_id' => $this->tracto(), 'remolque_id' => $this->carreta(), 'conductor_id' => $this->conductor()] as $campo => $repetido) {
            $this->programar([$campo => $repetido, 'salida' => '2027-03-13T17:59', 'fin' => '2027-03-15T10:00'] + $otra)->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        }
        // Cuando termina uno puede empezar el otro.
        $this->programar(['salida' => '2027-03-13T18:00', 'fin' => '2027-03-15T10:00'])->assertCreated();
        // Corregir el mismo viaje no choca consigo mismo, pero sí con el siguiente.
        $this->pedir('PUT', "/viajes/{$id}", $this->datos(['fin' => '2027-03-13T12:00']))->assertOk();
        $this->pedir('PUT', "/viajes/{$id}", $this->datos(['fin' => '2027-03-14T12:00']))->assertUnprocessable()->assertJsonPath('error.campo', 'vehiculo_id');
        $r = $this->pedir('POST', '/viajes/revision', $this->datos());
        $this->assertStringContainsString('en la orden 1', $r->json("data.no_disponibles.vehiculo_id.{$this->tracto()}"));

        // La base lo impide aunque dos personas guarden en el mismo instante.
        $this->expectException(QueryException::class);
        $this->en(null, fn () => AsignacionDeViaje::create(['viaje_id' => $id, 'conductor_id' => $this->conductor(), 'desde' => '2027-03-12 00:00:00+00', 'hasta' => '2027-03-12 01:00:00+00'] + $otra));
    }

    #[Test]
    public function un_borrador_se_guarda_a_medias_no_ocupa_a_nadie_y_no_gasta_numero(): void
    {
        $this->precios();
        $minimo = $this->carga(['cantidad_declarada' => null, 'unidad_medida' => null, 'origen_direccion' => null]) + ['programar' => false];
        $id = $this->pedir('POST', '/viajes', $minimo)->assertCreated()->assertJsonPath('data.numero', null)->json('data.id');
        $completo = $this->programar(['programar' => false])->assertCreated()->json('data.id');
        $this->assertSame(0, $this->en(null, fn () => AsignacionDeViaje::count()));
        $this->programar()->assertCreated()->assertJsonPath('data.numero', 1);
        // El borrador completo ya no puede programarse con esa unidad.
        $this->pedir('PUT', "/viajes/{$completo}", $this->datos())->assertUnprocessable()->assertJsonPath('error.campo', 'vehiculo_id');
        $this->pedir('PUT', "/viajes/{$completo}", $this->datos($this->otra()))->assertOk()->assertJsonPath('data.numero', 2);
        $this->pedir('DELETE', "/viajes/{$completo}")->assertStatus(409);
        $this->pedir('DELETE', "/viajes/{$id}")->assertOk();
        $this->pedir('GET', "/viajes/{$id}")->assertNotFound();
        $this->pedir('GET', '/viajes?buscar=v2j-841')->assertJsonPath('meta.total', 1);
        // Uno programado no vuelve a quedar incompleto.
        $this->pedir('PUT', "/viajes/{$completo}", $this->datos(['conductor_id' => null, 'programar' => false]))->assertUnprocessable()->assertJsonPath('error.campo', 'conductor_id');
        $this->en(null, fn () => Viaje::whereKey($completo)->update(['estado' => 'EN_RUTA']));
        $this->pedir('PUT', "/viajes/{$completo}", $this->datos($this->otra()))->assertStatus(409);
    }

    #[Test]
    public function la_cotizacion_aceptada_se_vuelve_solicitud_y_su_precio_se_respeta(): void
    {
        $this->precios();
        $c = $this->pedir('POST', '/cotizaciones', ['cliente_id' => $this->cliente(), 'ruta_id' => $this->ruta(), 'unidad' => 'T3S3', 'tipo_carga' => 'GENERAL', 'peso_kg' => 20000, 'precio_centimos' => 450000, 'recargos' => [], 'detalle_carga' => 'Cemento', 'condiciones' => 'Pago a 30 días.', 'valida_hasta' => '2027-04-09', 'emitir' => true, 'total_centimos' => 531000])->assertCreated()->json('data.id');
        $pedir = fn () => $this->pedir('POST', '/solicitudes-flete/desde-cotizacion', ['cotizacion_id' => $c, 'fecha_requerida' => '2027-03-20']);
        $pedir()->assertStatus(409);
        $this->pedir('POST', "/cotizaciones/{$c}/aceptacion")->assertOk();
        $s = $pedir()->assertCreated()->json('data.id');
        $pedir()->assertStatus(409)->assertJsonPath('error.codigo', 'YA_TIENE_SOLICITUD');
        $this->pedir('GET', "/cotizaciones/{$c}")->assertJsonPath('data.solicitud.numero', 'SF-0001')->assertJsonPath('data.solicitud.id', $s);
        $this->pedir('GET', "/solicitudes-flete/{$s}")->assertJsonPath('data.cotizacion', 'COT-0001')->assertJsonPath('data.cotizacion_subtotal', 450000)->assertJsonPath('data.declarado', '20 toneladas')->assertJsonPath('data.origen_ubigeo', '150103');

        // El cliente, la ruta y la carga acordados no se cambian; el resto sí.
        $otroCliente = $this->cliente(null, 'Otro SAC');
        $this->pedir('PUT', "/solicitudes-flete/{$s}", $this->carga(['cliente_id' => $otroCliente]) + ['fecha_requerida' => '2027-03-21'])->assertOk();
        $this->pedir('GET', "/solicitudes-flete/{$s}")->assertJsonPath('data.cliente_id', $this->cliente())->assertJsonPath('data.fecha_requerida', '2027-03-21');

        $r = $this->pedir('POST', '/viajes/revision', $this->datos(['solicitud_id' => $s, 'precio_centimos' => 1]))->assertJsonPath('data.precio.subtotal', 450000)->assertJsonPath('data.precio.origen', 'COTIZACION');
        $this->assertStringContainsString('se hizo para 20,000 kg y ahora son 28,000 kg', implode(' ', $r->json('data.avisos')));
        $v = $this->programar(['solicitud_id' => $s, 'cliente_id' => $otroCliente, 'subtotal_centimos' => 450000])->assertCreated()->json('data.id');
        $this->pedir('GET', "/viajes/{$v}")->assertJsonPath('data.cliente', 'Minera Sur SAC')->assertJsonPath('data.solicitud', 'SF-0001')->assertJsonPath('data.cotizacion', 'COT-0001')->assertJsonPath('data.subtotal', 450000);
        $this->pedir('GET', "/solicitudes-flete/{$s}")->assertJsonPath('data.estado', 'ATENDIDA')->assertJsonPath('data.orden.numero', 1);
        $this->programar(['solicitud_id' => $s] + $this->otra())->assertStatus(409);
        $this->pedir('POST', "/solicitudes-flete/{$s}/anulacion", ['motivo' => 'x'])->assertStatus(409);
    }

    #[Test]
    public function al_descartar_el_borrador_la_solicitud_vuelve_a_estar_pendiente(): void
    {
        $this->precios();
        $s = $this->solicitar()->json('data.id');
        $v = $this->programar(['solicitud_id' => $s, 'programar' => false])->assertCreated()->json('data.id');
        $this->pedir('GET', "/solicitudes-flete/{$s}")->assertJsonPath('data.estado', 'ATENDIDA')->assertJsonPath('data.orden.numero', null);
        $this->pedir('DELETE', "/viajes/{$v}")->assertOk();
        $this->pedir('GET', "/solicitudes-flete/{$s}")->assertJsonPath('data.estado', 'PENDIENTE')->assertJsonPath('data.orden', null);
        $this->pedir('POST', "/solicitudes-flete/{$s}/anulacion")->assertUnprocessable()->assertJsonPath('error.campo', 'motivo');
        $this->pedir('POST', "/solicitudes-flete/{$s}/anulacion", ['motivo' => 'El cliente desistió'])->assertOk();
        $this->pedir('GET', "/solicitudes-flete/{$s}")->assertJsonPath('data.motivo_anulacion', 'El cliente desistió');
        $this->solicitar()->assertJsonPath('data.numero', 'SF-0002');
        $this->solicitar(['cliente_id' => $this->ruta()])->assertUnprocessable()->assertJsonPath('error.campo', 'cliente_id');
        $this->pedir('POST', '/solicitudes-flete', $this->carga() + ['fecha_requerida' => '2027-03-09'])->assertUnprocessable()->assertJsonPath('error.campo', 'fecha_requerida');
        $this->assertSame([2, 1], $this->en(null, fn () => [SolicitudDeFlete::count(), SolicitudDeFlete::where('estado', 'PENDIENTE')->count()]));
    }

    #[Test]
    public function la_lista_busca_filtra_ordena_y_se_exporta(): void
    {
        $this->precios();
        $this->programar()->assertCreated();
        $this->programar(['cliente_id' => $this->cliente(null, 'Agro Norte'), 'salida' => '2027-03-20T23:30', 'fin' => '2027-03-22T10:00', 'cantidad_declarada' => 10] + $this->otra())->assertCreated();
        $this->programar(['programar' => false, 'salida' => null, 'fin' => null])->assertCreated();
        $numeros = fn (string $filtro) => $this->pedir('GET', "/viajes?{$filtro}")->assertOk()->collect('data')->pluck('numero')->all();
        foreach (['buscar=agro' => [2], 'buscar=V2J841' => [null, 1], 'buscar=r9z-999' => [2], 'buscar=pedro' => [2], 'estado=BORRADOR' => [null], 'cliente='.$this->cliente(null, 'Agro Norte') => [2], 'unidad='.$this->tracto() => [null, 1],
            'desde=2027-03-20&hasta=2027-03-20' => [2], 'hasta=2027-03-19' => [1], 'orden=carga&direccion=asc&estado=PROGRAMADO' => [2, 1], 'orden=numero&direccion=desc&estado=PROGRAMADO' => [2, 1]] as $filtro => $espera) {
            $this->assertEqualsCanonicalizing($espera, $numeros($filtro), $filtro);
        }
        $this->assertSame([2, 1], $numeros('orden=numero&direccion=desc&estado=PROGRAMADO'));
        $this->pedir('GET', '/viajes?orden=tenant_id')->assertUnprocessable();
        $this->pedir('GET', '/viajes/resumen')->assertJsonCount(2, 'data.clientes')->assertJsonCount(2, 'data.unidades');
        $this->pedir('GET', '/viajes/exportacion')->assertOk()->assertDownload('ordenes-de-viaje-2027-03-10.xlsx');
        $this->solicitar();
        $this->pedir('GET', '/solicitudes-flete?buscar=SF-0001')->assertJsonPath('meta.total', 1);
        $this->pedir('GET', '/solicitudes-flete/exportacion')->assertOk()->assertDownload('solicitudes-2027-03-10.xlsx');
    }

    #[Test]
    public function todo_queda_en_la_auditoria_con_palabras_claras(): void
    {
        $id = $this->precios()->programar()->json('data.id');
        $this->pedir('PUT', "/viajes/{$id}", $this->datos())->assertOk(); // sin cambios no se anota
        $this->pedir('PUT', "/viajes/{$id}", $this->datos(['fin' => '2027-03-14T18:00']))->assertOk();
        $borrador = $this->programar(['programar' => false])->json('data.id');
        $this->pedir('DELETE', "/viajes/{$borrador}")->assertOk();
        $s = $this->solicitar()->json('data.id');
        $this->pedir('POST', "/solicitudes-flete/{$s}/anulacion", ['motivo' => 'Desistió'])->assertOk();
        $anotado = $this->auditoria();
        foreach (['PROGRAMO_VIAJE' => 1, 'MODIFICO' => 1, 'DESCARTO_VIAJE' => 1, 'CREO_SOLICITUD' => 1, 'ANULO_SOLICITUD' => 1] as $accion => $veces) {
            $this->assertSame($veces, count(array_keys($anotado, $accion, true)), $accion);
            $this->assertTrue(Accion::conocida($accion), $accion);
        }
        $this->pedir('GET', '/auditoria?grupo=VIAJES')->assertOk()->assertJsonPath('meta.total', 5);
    }
}
