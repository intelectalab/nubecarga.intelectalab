<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Acceso\Dominio\Ruc;
use App\Modulos\Acceso\Infraestructura\Modelos\Tenant;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\CasoConBase;
use Tests\ConEmpresas;
use Tests\ConViajes;

/** Órdenes con carga de la propia empresa y su guía del remitente (tanda 4). */
final class CargaPropiaTest extends CasoConBase
{
    use ConEmpresas, ConViajes {
        ConEmpresas::setUp as private prepararEmpresa;
    }

    private const COMPRADOR = ['destinatario' => 'OTRO', 'destinatario_tipo_documento' => 'DNI', 'destinatario_numero_documento' => '45678912', 'destinatario_nombre' => 'Rosa Quispe'];

    protected function setUp(): void
    {
        $this->prepararEmpresa();
        Storage::fake();
        $this->como($this->admin);
    }

    /** Una venta de la empresa, sin tarifas registradas: no hace falta precio. */
    private function propia(array $cambios = []): array
    {
        return $cambios + ['carga_propia' => true, 'cliente_id' => null, 'motivo_traslado' => '01', 'subtotal_centimos' => null] + self::COMPRADOR;
    }

    private function orden(array $cambios = []): string
    {
        return $this->programar($this->propia($cambios))->assertCreated()->json('data.id');
    }

    /** @return array{string, string} los dos locales, con su código de SUNAT */
    private function locales(?string $origen = '0000', ?string $destino = '0002'): array
    {
        return array_map(fn (array $x) => $this->pedir('POST', '/sucursales', ['nombre' => $x[0], 'direccion' => 'Av. Uno 1', 'codigo_sunat' => $x[1]])->assertCreated()->json('data.id'), [['Lima', $origen], ['Arequipa', $destino]]);
    }

    private function guia(string $id): TestResponse
    {
        return $this->pedir('GET', "/viajes/{$id}/guia")->assertOk();
    }

    private function emitir(string $id, ?string $respuesta = null): TestResponse
    {
        $huella = $this->guia($id)->json('data.huella') ?? str_repeat('0', 64);
        $this->app['auth']->forgetGuards();

        return $this->json('POST', "/api/v1/viajes/{$id}/guia", ['huella' => $huella, 'respuesta_de_prueba' => $respuesta], ['Idempotency-Key' => (string) Str::uuid()]);
    }

    private function ruc(): string
    {
        return $this->en(null, fn () => Tenant::findOrFail($this->tenant)->ruc);
    }

    private function salir(string $id): void
    {
        $this->travelTo(now()->parse('2027-03-11 12:00:00', 'America/Lima'));
        $this->como($this->admin);
        $this->pedir('PUT', "/viajes/{$id}/pasos/SALIDA", ['fecha' => '2027-03-11T05:00'])->assertOk();
    }

    #[Test]
    public function se_programa_sin_cliente_ni_flete_y_ocupa_a_la_unidad(): void
    {
        // Aunque la pantalla mande cliente, precio, recargos o un transportista, no se guardan.
        $id = $this->orden(['cliente_id' => $this->cliente(), 'precio_centimos' => 5000, 'recargos' => [['tipo' => 'PELIGROSA']], 'modalidad_servicio' => 'TERCERIZADO', 'remitente' => 'CLIENTE']);
        $this->pedir('GET', "/viajes/{$id}")->assertOk()->assertJsonPath('data.cliente', 'Carga propia')->assertJsonPath('data.cliente_id', null)->assertJsonPath('data.subtotal', null)->assertJsonPath('data.recargos', [])
            ->assertJsonPath('data.modalidad_servicio', 'PROPIO')->assertJsonPath('data.remitente', 'EMPRESA')->assertJsonPath('data.motivo', 'Venta')->assertJsonPath('data.destinatario_nombre', 'Rosa Quispe');
        $this->programar($this->propia())->assertUnprocessable()->assertJsonPath('error.codigo', 'NO_SE_PUEDE_PROGRAMAR');

        $this->pedir('GET', '/viajes?cliente=CARGA_PROPIA')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
        $this->pedir('GET', '/viajes?buscar=carga propia&orden=cliente')->assertJsonPath('meta.total', 1);
        $this->pedir('GET', '/viajes?cliente='.$this->cliente())->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/viajes?cliente=OTRA_COSA')->assertUnprocessable();
        $this->pedir('GET', '/viajes/resumen')->assertJsonPath('data.hay_carga_propia', true)->assertJsonPath('data.clientes', []);
        $this->pedir('GET', '/viajes/exportacion')->assertOk();
        $this->pedir('GET', '/programacion?semana=2027-03-11')->assertOk()->assertSee('Carga propia');

        $mover = ['salida' => '2027-03-12T05:00', 'vehiculo_id' => $this->tracto(), 'remolque_id' => $this->carreta(), 'conductor_id' => $this->conductor()];
        $this->pedir('POST', "/viajes/{$id}/programacion/revision", $mover)->assertOk()->assertJsonPath('data.falta', null)->assertJsonPath('data.subtotal', null);
        $this->pedir('PUT', "/viajes/{$id}/programacion", $mover + ['subtotal_centimos' => null])->assertOk();
        $this->assertStringContainsString('Carga propia', $this->pedir('GET', '/auditoria')->assertOk()->getContent());
    }

    #[Test]
    public function cada_dato_se_valida_y_un_borrador_se_guarda_a_medias(): void
    {
        $mal = fn (array $cambios, string $campo) => $this->programar($this->propia($cambios))->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        $mal(['motivo_traslado' => null], 'motivo_traslado');
        $mal(['motivo_traslado' => '08'], 'motivo_traslado');
        $mal(['destinatario' => 'CLIENTE'], 'destinatario');
        $mal(['destinatario_numero_documento' => '123'], 'destinatario_numero_documento');
        $mal(['motivo_traslado' => '02', 'proveedor_tipo_documento' => 'RUC', 'proveedor_numero_documento' => '20100', 'proveedor_nombre' => 'X'], 'proveedor_numero_documento');
        $mal(['motivo_traslado' => '02', 'proveedor_tipo_documento' => 'RUC', 'proveedor_nombre' => 'X'], 'proveedor_numero_documento');
        $local = $this->sucursal('Norte');
        $mal(['motivo_traslado' => '04', 'origen_sucursal_id' => $local, 'destino_sucursal_id' => $local], 'destino_sucursal_id');
        // Una orden de un cliente sigue pidiendo cliente, y la empresa no puede ser parte de ella.
        $this->programar(['cliente_id' => null])->assertUnprocessable()->assertJsonPath('error.campo', 'cliente_id');
        $this->programar(['destinatario' => 'EMPRESA'])->assertUnprocessable()->assertJsonPath('error.campo', 'destinatario');

        $id = $this->orden(['programar' => false, 'motivo_traslado' => null, 'destinatario' => null]);
        // De una compra a una venta: quien recibe deja de ser la empresa y se vuelve a preguntar.
        $this->pedir('PUT', "/viajes/{$id}", $this->datos($this->propia(['programar' => false, 'motivo_traslado' => '01', 'destinatario' => 'EMPRESA'])))->assertOk();
        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.destinatario', null);
        // El mismo borrador puede pasar a ser de un cliente.
        $this->pedir('PUT', "/viajes/{$id}", $this->datos(['programar' => false]))->assertOk();
        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.carga_propia', false)->assertJsonPath('data.motivo_traslado', null)->assertJsonPath('data.remitente', 'CLIENTE')->assertJsonPath('data.cliente', 'Minera Sur SAC');
    }

    #[Test]
    public function la_de_una_solicitud_no_puede_ser_carga_propia(): void
    {
        $s = $this->solicitar()->assertCreated()->json('data.id');
        $this->programar($this->propia(['solicitud_id' => $s]))->assertUnprocessable()->assertJsonPath('error.codigo', 'TIENE_SOLICITUD');
        $this->pedir('GET', "/solicitudes-flete/{$s}")->assertJsonPath('data.estado', 'PENDIENTE');
    }

    #[Test]
    public function la_guia_de_una_venta_sale_como_remitente_y_no_pide_la_del_transportista(): void
    {
        $id = $this->orden();
        $r = $this->guia($id)->assertJsonPath('data.tipo', 'REMITENTE')->assertJsonPath('data.faltan', [])->assertJsonPath('data.contenido.transportista', null)->assertJsonPath('data.contenido.motivo.codigo', '01')
            ->assertJsonPath('data.contenido.destinatario.nombre', 'Rosa Quispe')->assertJsonPath('data.contenido.remitente.numero_documento', $this->ruc());
        // Ni registro ni habilitación del MTC: solo los bultos y el comprobante.
        $this->assertCount(2, $r->json('data.avisos'));
        $this->assertStringNotContainsString('MTC', implode(' ', $r->json('data.avisos')));
        $this->assertArrayNotHasKey('habilitacion', $r->json('data.contenido.vehiculo'));

        $documentos = fn (array $d, bool $sin = false) => $this->pedir('PUT', "/viajes/{$id}/documentos-relacionados", ['documentos' => $d, 'remitente_sin_guia' => $sin]);
        $documentos([['tipo' => '09', 'numero' => 'T001-7']])->assertUnprocessable()->assertJsonPath('error.codigo', 'ES_CARGA_PROPIA');
        $documentos([['tipo' => '01', 'numero' => 'F001-7']], true)->assertUnprocessable();
        $documentos([['tipo' => '01', 'numero' => 'F001-7']])->assertOk();
        $this->guia($id)->assertJsonCount(1, 'data.avisos');

        $guia = $this->emitir($id)->assertCreated()->assertJsonPath('data.estado', 'ACEPTADA')->json('data');
        $this->assertSame('REMITENTE', $this->en(null, fn () => DB::table('guia_remision')->where('id', $guia['id'])->value('tipo')));
        $this->emitir($id)->assertConflict();
        $this->pedir('GET', '/guias?tipo=REMITENTE&cliente=CARGA_PROPIA')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.tipo', 'Remitente')->assertJsonPath('data.0.cliente', 'Carga propia');
        $this->pedir('GET', '/guias?tipo=TRANSPORTISTA')->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/guias?tipo=X')->assertUnprocessable();
        $this->pedir('GET', '/guias/resumen')->assertJsonPath('data.hay_carga_propia', true)->assertJsonPath('data.cifras.aceptadas', 1);
        $this->pedir('GET', '/guias/exportacion')->assertOk();
        foreach (['pdf', 'xml', 'cdr'] as $archivo) {
            $this->pedir('GET', "/guias/{$guia['id']}/archivos/{$archivo}")->assertOk();
        }
        $this->pedir('GET', '/viajes')->assertJsonPath('data.0.guia', $guia['numero']);
        $this->pedir('PUT', "/viajes/{$id}", $this->datos($this->propia()))->assertConflict()->assertJsonPath('error.codigo', 'TIENE_GUIA');
        $this->salir($id);
        $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertJsonPath('data.guia.numero', $guia['numero']);
    }

    #[Test]
    public function entre_locales_pide_el_codigo_de_cada_uno_y_recibe_la_misma_empresa(): void
    {
        [$lima, $arequipa] = $this->locales('0000', null);
        $id = $this->orden(['motivo_traslado' => '04', 'origen_sucursal_id' => $lima, 'destino_sucursal_id' => $arequipa]);
        $this->assertSame(['Falta el código de SUNAT del local Arequipa. Se registra en «Sucursales».'], $this->guia($id)->json('data.faltan'));
        $this->emitir($id)->assertUnprocessable()->assertJsonPath('error.codigo', 'FALTAN_DATOS');
        $codigo = fn (string $c) => $this->pedir('PUT', "/sucursales/{$arequipa}", ['nombre' => 'Arequipa', 'direccion' => null, 'codigo_sunat' => $c]);
        $codigo('12')->assertUnprocessable()->assertJsonPath('error.campo', 'codigo_sunat');
        $codigo('0000')->assertOk();
        $this->assertStringContainsString('mismo código', $this->guia($id)->json('data.faltan.0'));
        $codigo('0002')->assertOk();
        $this->guia($id)->assertJsonPath('data.faltan', [])->assertJsonPath('data.contenido.partida.codigo', '0000')->assertJsonPath('data.contenido.llegada.codigo', '0002')
            ->assertJsonPath('data.contenido.destinatario.numero_documento', $this->ruc());
        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.origen_local', 'Lima')->assertJsonPath('data.destino_local', 'Arequipa');
        $guia = $this->emitir($id)->assertCreated()->json('data.id');
        $this->pedir('GET', "/guias/{$guia}/archivos/pdf")->assertOk();
    }

    #[Test]
    public function una_compra_pide_al_proveedor_y_otros_pide_cual_es_el_motivo(): void
    {
        $id = $this->orden(['motivo_traslado' => '02']);
        $this->assertSame(['Falta indicar a quién se le compró.'], $this->guia($id)->json('data.faltan'));
        $ruc = '2049876543'.Ruc::digito('2049876543');
        $this->pedir('PUT', "/viajes/{$id}", $this->datos($this->propia(['motivo_traslado' => '02', 'proveedor_tipo_documento' => 'RUC', 'proveedor_numero_documento' => $ruc, 'proveedor_nombre' => '  Aceros   del Sur SAC '])))->assertOk();
        $this->guia($id)->assertJsonPath('data.faltan', [])->assertJsonPath('data.contenido.proveedor', ['tipo_documento' => 'RUC', 'numero_documento' => $ruc, 'nombre' => 'Aceros del Sur SAC'])->assertJsonPath('data.contenido.motivo.codigo', '02');

        $this->pedir('PUT', "/viajes/{$id}", $this->datos($this->propia(['motivo_traslado' => '13', 'destinatario' => 'EMPRESA'])))->assertOk();
        $this->guia($id)->assertJsonPath('data.faltan', ['Falta escribir cuál es el motivo del traslado.'])->assertJsonPath('data.contenido.proveedor', null);
        $this->pedir('PUT', "/viajes/{$id}", $this->datos($this->propia(['motivo_traslado' => '13', 'motivo_detalle' => 'Equipos para una feria', 'destinatario' => 'EMPRESA'])))->assertOk();
        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.motivo', 'Otros: Equipos para una feria');
        $this->emitir($id)->assertCreated();
    }

    #[Test]
    public function el_rechazo_el_reintento_y_la_baja_funcionan_igual(): void
    {
        $id = $this->orden();
        $this->emitir($id, 'RECHAZA')->assertCreated()->assertJsonPath('data.estado', 'RECHAZADA');
        $espera = $this->emitir($id, 'NO_RESPONDE')->assertCreated()->assertJsonPath('data.estado', 'PENDIENTE_ENVIO')->json('data.id');
        $this->pedir('GET', '/viajes?guia=PENDIENTE_ENVIO')->assertJsonPath('meta.total', 1);
        $this->pedir('POST', "/guias/{$espera}/reintento")->assertOk()->assertJsonPath('data.estado', 'ACEPTADA');
        $this->pedir('POST', "/guias/{$espera}/anulacion", ['motivo' => 'Se cambió la unidad'])->assertOk();
        $this->pedir('PUT', "/viajes/{$id}", $this->datos($this->propia(['bultos' => 4])))->assertOk();
        // La siguiente toma otro número.
        $this->emitir($id)->assertCreated()->assertJsonPath('data.numero', 'PRUE-3');
    }

    #[Test]
    public function en_camino_la_baja_pregunta_por_que_se_traslada_ahora_y_pide_otra_guia(): void
    {
        [$lima, $arequipa] = $this->locales();
        $id = $this->orden(['motivo_traslado' => '04', 'origen_sucursal_id' => $lima, 'destino_sucursal_id' => $arequipa]);
        $guia = $this->emitir($id)->assertCreated()->json('data.id');
        $this->salir($id);
        $destino = ['motivo' => 'Se vendió en camino', 'fecha' => '2027-03-11T11:00', 'destino_ubigeo' => '040103', 'destino_direccion' => 'Calle Dos 22'] + self::COMPRADOR;
        $baja = fn (array $d) => $this->pedir('POST', "/guias/{$guia}/anulacion", $d);
        $baja($destino)->assertUnprocessable()->assertJsonPath('error.campo', 'motivo_traslado');
        $baja($destino + ['motivo_traslado' => '04'])->assertUnprocessable()->assertJsonPath('error.campo', 'motivo_traslado');
        $baja($destino + ['motivo_traslado' => '13'])->assertUnprocessable()->assertJsonPath('error.campo', 'motivo_detalle');
        $baja(['destinatario' => 'EMPRESA', 'motivo_traslado' => '13', 'motivo_detalle' => 'Vuelve al almacén'] + $destino)->assertUnprocessable()->assertJsonPath('error.codigo', 'MISMO_DESTINATARIO');
        $this->travelTo(now()->parse('2027-03-11 12:00:00', 'America/Lima'));
        // La fecha de baja no puede ser antes de emitirla: se emitió ayer, así que sirve.
        $baja($destino + ['motivo_traslado' => '01'])->assertOk();
        $this->guia($id)->assertJsonPath('data.faltan', [])->assertJsonPath('data.contenido.motivo.codigo', '01')->assertJsonPath('data.contenido.destinatario.nombre', 'Rosa Quispe')->assertJsonPath('data.contenido.partida', fn (array $p) => ! isset($p['local']));
        $this->emitir($id)->assertCreated()->assertJsonPath('data.estado', 'ACEPTADA');
        $this->pedir('POST', "/viajes/{$id}/guias-por-evento", ['evento' => 'CAMBIO_LLEGADA', 'fecha' => '2027-03-11T11:30', 'lugar' => 'Ica', 'ubigeo' => '040101', 'direccion' => 'Calle Tres 3'])->assertCreated();
    }

    #[Test]
    public function los_locales_de_otra_empresa_no_se_eligen_ni_se_ven(): void
    {
        [$otra] = $this->empresa();
        $ajeno = $this->sucursal('Local ajeno', $otra);
        $this->programar($this->propia(['motivo_traslado' => '04', 'origen_sucursal_id' => $ajeno]))->assertUnprocessable()->assertJsonPath('error.campo', 'origen_sucursal_id');
        $this->orden(['programar' => false, 'motivo_traslado' => '04', 'origen_sucursal_id' => null]);
        $this->pedir('GET', '/viajes/opciones')->assertOk()->assertDontSee('Local ajeno')->assertJsonPath('data.motivos.2.destinatario', 'EMPRESA');
        $this->en($otra, fn () => $this->assertSame(0, Viaje::count()));
    }

    #[Test]
    public function otra_empresa_otra_sucursal_y_quien_no_puede_emitir_quedan_fuera(): void
    {
        [$norte, $sur] = [$this->sucursal('Norte'), $this->sucursal('Sur')];
        $id = $this->orden(['sucursal_id' => $norte]);
        $guia = $this->emitir($id)->assertCreated()->json('data.id');
        [, $ajeno] = $this->empresa();

        foreach ([$ajeno, $this->persona('OPERACIONES', 'Del sur', [$sur])] as $fuera) {
            $this->como($fuera);
            $this->pedir('GET', "/viajes/{$id}")->assertNotFound();
            $this->pedir('GET', "/viajes/{$id}/guia")->assertNotFound();
            $this->pedir('GET', "/guias/{$guia}/archivos/pdf")->assertNotFound();
            $this->pedir('POST', "/guias/{$guia}/anulacion", ['motivo' => 'No debería poder'])->assertNotFound();
            $this->pedir('GET', '/viajes?cliente=CARGA_PROPIA')->assertJsonPath('meta.total', 0);
            $this->pedir('GET', '/viajes/resumen')->assertJsonPath('data.hay_carga_propia', false);
            $this->pedir('GET', '/guias?tipo=REMITENTE')->assertJsonPath('meta.total', 0);
            $this->pedir('GET', '/guias/resumen')->assertJsonPath('data.hay_carga_propia', false);
        }

        $this->como($this->persona('CONTABILIDAD', 'Contadora'));
        $this->pedir('GET', "/viajes/{$id}/guia")->assertOk();
        $this->programar($this->propia())->assertForbidden();
        $this->como($this->persona('TALLER', 'Sin acceso'));
        $this->pedir('GET', "/viajes/{$id}/guia")->assertForbidden();
        $this->pedir('POST', "/guias/{$guia}/anulacion", ['motivo' => 'No debería poder'])->assertForbidden();
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function incoherencias(): array
    {
        return [
            'con cliente' => [['cliente_id' => 'CLIENTE']], 'con flete' => [['origen_precio' => 'MANUAL', 'flete_centimos' => 100, 'subtotal_centimos' => 100]], 'remitente cliente' => [['remitente' => 'CLIENTE']],
            'sin motivo' => [['motivo_traslado' => null]], 'compra que recibe otro' => [['motivo_traslado' => '02']], 'motivo escrito en una venta' => [['motivo_detalle' => 'x']], 'proveedor en una venta' => [['proveedor_tipo_documento' => 'DNI', 'proveedor_numero_documento' => '45678912', 'proveedor_nombre' => 'X']],
            'orden de cliente sin cliente' => [['carga_propia' => false, 'remitente' => 'CLIENTE', 'motivo_traslado' => null]],
        ];
    }

    #[Test]
    #[DataProvider('incoherencias')]
    public function la_base_impide_una_orden_incoherente(array $cambio): void
    {
        $id = $this->orden();
        if (isset($cambio['cliente_id'])) {
            $cambio['cliente_id'] = $this->cliente();
        }
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('check constraint');
        $this->en(null, fn () => DB::table('viaje')->where('id', $id)->update($cambio));
    }
}
