<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Acceso\Dominio\Ruc;
use App\Modulos\Guias\Aplicacion\EmisionDeGuias;
use App\Modulos\Guias\Aplicacion\EmisorDeGuias;
use App\Modulos\Guias\Aplicacion\Respuesta;
use App\Modulos\Guias\Dominio\EstadoDeGuia;
use App\Modulos\Guias\Infraestructura\EmisorSimulado;
use App\Modulos\Guias\Infraestructura\EnviarGuia;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;
use App\Modulos\Guias\Infraestructura\SinEmisor;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\CasoConBase;
use Tests\ConEmpresas;
use Tests\ConViajes;

/** Emitir la guía desde la orden, con el emisor simulado, y qué cambia para la salida (doc 12). */
final class GuiasTest extends CasoConBase
{
    use ConEmpresas, ConViajes;

    private function orden(array $cambios = []): string
    {
        return $this->programar($cambios + ['destinatario' => 'CLIENTE', 'bultos' => 560])->assertCreated()->json('data.id');
    }

    private function emitir(string $id, array $datos = [], ?string $clave = null): TestResponse
    {
        $datos += ['huella' => $this->pedir('GET', "/viajes/{$id}/guia")->json('data.huella') ?? str_repeat('0', 64)];
        $this->app['auth']->forgetGuards();

        return $this->json('POST', "/api/v1/viajes/{$id}/guia", $datos, ['Idempotency-Key' => $clave ?? (string) Str::uuid()]);
    }

    private function salir(string $id, array $datos = []): TestResponse
    {
        // Al cambiar de día la sesión ya venció: vuelve a entrar.
        if (now('America/Lima')->toDateString() < '2027-03-11') {
            $this->travelTo(now()->parse('2027-03-11 06:00:00', 'America/Lima'));
            $this->como($this->admin);
        }

        return $this->pedir('PUT', "/viajes/{$id}/pasos/SALIDA", $datos + ['fecha' => '2027-03-11T05:00']);
    }

    private function ruc(string $base = '2049876543'): string
    {
        return $base.Ruc::digito($base);
    }

    #[Test]
    public function se_emite_sin_volver_a_escribir_nada_y_con_ella_sale(): void
    {
        $this->precios();
        $id = $this->orden(['remitente' => 'OTRO', 'remitente_tipo_documento' => 'RUC', 'remitente_numero_documento' => $this->ruc(), 'remitente_nombre' => '  Agro   Pisco SAC ']);
        $r = $this->pedir('GET', "/viajes/{$id}/guia")->assertOk()->assertJsonPath('data.impedimento', null)->assertJsonPath('data.faltan', [])->assertJsonPath('data.avisos', [])->assertJsonPath('data.de_prueba', true);
        $r->assertJsonPath('data.contenido.remitente', ['tipo_documento' => 'RUC', 'numero_documento' => $this->ruc(), 'nombre' => 'Agro Pisco SAC'])
            ->assertJsonPath('data.contenido.destinatario.nombre', 'Minera Sur SAC')->assertJsonPath('data.contenido.partida.direccion', 'Av. Argentina 1200')->assertJsonPath('data.contenido.partida.ubigeo', '150103')
            ->assertJsonPath('data.contenido.vehiculo', ['placa' => 'V2J-841', 'carreta' => 'R1T-882', 'configuracion' => 'T3S3'])->assertJsonPath('data.contenido.conductor.licencia', '1')
            ->assertJsonPath('data.contenido.carga', ['descripcion' => 'Cemento', 'peso_kg' => 28000, 'bultos' => 560]);

        $this->emitir($id)->assertCreated()->assertJsonPath('data.estado', 'ACEPTADA')->assertJsonPath('data.numero', 'PRUE-1')->assertJsonPath('data.prueba', true);
        $this->pedir('GET', '/viajes')->assertJsonPath('data.0.guia', 'PRUE-1');
        $this->pedir('GET', "/viajes/{$id}/guia")->assertJsonPath('data.se_anula', true)->assertJsonPath('data.contenido.orden', 1);
        // Aunque alguien mande otro número, vale el de la guía emitida.
        $this->salir($id, ['guia_numero' => 'V001-999'])->assertOk();
        $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertJsonPath('data.guia.numero', 'PRUE-1')->assertJsonPath('data.guia.emitida.estado', 'ACEPTADA');
        $this->assertEqualsCanonicalizing(['EMITIO_GUIA', 'GUIA_ACEPTADA'], array_values(array_filter($this->auditoria(), fn ($a) => str_contains($a, 'GUIA'))));
        // Corregir la hora de salida no le cambia la guía.
        $this->salir($id, ['fecha' => '2027-03-11T05:10', 'guia_numero' => 'V001-999'])->assertOk();
        $this->assertSame('PRUE-1', $this->en(null, fn () => Viaje::find($id)->guia_numero));
    }

    #[Test]
    public function la_misma_clave_no_emite_dos_veces_y_otra_clave_tampoco(): void
    {
        $this->precios();
        $id = $this->orden();
        $clave = (string) Str::uuid();
        $huella = $this->pedir('GET', "/viajes/{$id}/guia")->json('data.huella');
        $una = $this->emitir($id, ['huella' => $huella], $clave)->assertCreated()->json('data.id');
        $this->assertSame($una, $this->emitir($id, ['huella' => $huella], $clave)->assertCreated()->json('data.id'));
        $this->emitir($id, ['huella' => $huella])->assertConflict()->assertJsonPath('error.codigo', 'NO_SE_PUEDE_EMITIR');
        $this->assertSame(1, $this->en(null, fn () => Guia::count()));

        $otra = $this->orden(['salida' => '2027-03-20T05:00', 'fin' => '2027-03-22T05:00']);
        $this->emitir($otra, [], $clave)->assertConflict()->assertJsonPath('error.codigo', 'CLAVE_REPETIDA');
        $this->pedir('POST', "/viajes/{$otra}/guia", ['huella' => $huella])->assertUnprocessable()->assertJsonPath('error.codigo', 'FALTA_LA_CLAVE');
        // La base tampoco deja dos vigentes para el mismo viaje.
        $this->expectException(QueryException::class);
        $this->en(null, fn () => DB::statement('INSERT INTO guia_remision (id, tenant_id, viaje_id, tipo, prueba, clave, contenido, fecha_inicio_traslado, fecha_emision, emitida_por)
            SELECT gen_random_uuid(), tenant_id, viaje_id, tipo, prueba, gen_random_uuid(), contenido, fecha_inicio_traslado, fecha_emision, emitida_por FROM guia_remision'));
    }

    #[Test]
    public function dice_lo_que_falta_y_no_emite_lo_que_no_se_reviso(): void
    {
        $this->precios();
        $id = $this->programar(['descripcion_carga' => null])->assertCreated()->json('data.id');
        $r = $this->pedir('GET', "/viajes/{$id}/guia")->assertOk();
        $this->assertCount(2, $r->json('data.faltan'));
        $this->assertCount(1, $r->json('data.avisos'));
        $this->emitir($id)->assertUnprocessable()->assertJsonPath('error.codigo', 'FALTAN_DATOS');

        $completa = $this->datos(['destinatario' => 'CLIENTE']);
        $this->pedir('PUT', "/viajes/{$id}", $completa)->assertOk();
        $vista = $this->pedir('GET', "/viajes/{$id}/guia")->json('data.huella');
        $this->pedir('PUT', "/viajes/{$id}", ['destino_direccion' => 'Otra puerta'] + $completa)->assertOk();
        $this->emitir($id, ['huella' => $vista])->assertConflict()->assertJsonPath('error.codigo', 'LA_ORDEN_CAMBIO');
        $this->emitir($id)->assertCreated();

        // Pasó el día y nadie salió: la fecha de la guía ya no serviría.
        $vieja = $this->orden(['salida' => '2027-03-20T05:00', 'fin' => '2027-03-22T05:00']);
        $this->travelTo(now()->parse('2027-03-21 08:00:00', 'America/Lima'));
        $this->como($this->admin);
        $this->assertStringContainsString('20/03/2027', $this->pedir('GET', "/viajes/{$vieja}/guia")->json('data.faltan.0'));
    }

    #[Test]
    public function en_espera_no_sale_salvo_con_motivo_y_permiso(): void
    {
        Queue::fake();
        $this->precios();
        $id = $this->orden();
        $this->emitir($id, ['respuesta_de_prueba' => 'NO_RESPONDE'])->assertCreated()->assertJsonPath('data.estado', 'PENDIENTE_ENVIO')->assertJsonPath('data.numero', null)->assertJsonPath('data.intentos', 1);
        Queue::assertPushed(EnviarGuia::class, 1);
        $this->pedir('GET', '/viajes')->assertJsonPath('data.0.guia', 'En espera');
        $this->salir($id)->assertConflict()->assertJsonPath('error.codigo', 'GUIA_EN_ESPERA');
        $this->salir($id, ['guia_numero' => 'V001-5'])->assertConflict();

        $sinPermiso = $this->persona('OPERACIONES', 'Rosa Quispe');
        $this->en(null, fn () => DB::table('usuario_permiso')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenant, 'usuario_id' => $sinPermiso->id, 'permiso' => 'EMITIR_GRE', 'permitido' => false]));
        $this->como($sinPermiso)->salir($id, ['guia_excepcion' => 'Urgente'])->assertForbidden();
        $this->como($this->admin)->salir($id, ['guia_excepcion' => 'Carga perecible, el servicio no responde'])->assertOk();
        $this->assertStringContainsString('en espera', $this->pedir('GET', "/viajes/{$id}/seguimiento")->json('data.avisos.0'));
        $this->pedir('GET', '/viajes')->assertJsonPath('data.0.guia', 'Sin guía');

        // El servicio vuelve cuando la unidad ya está en ruta.
        $this->app->bind(EmisorDeGuias::class, fn () => $this->queContesta(new Respuesta(EstadoDeGuia::Aceptada, 'x1', 'T001', 7)));
        $guia = $this->en(null, fn () => Guia::first());
        (new EnviarGuia($this->tenant, $guia->id))->handle($this->contexto(), $this->app->make(EmisionDeGuias::class));
        $this->pedir('GET', '/viajes')->assertJsonPath('data.0.guia', 'T001-7');
        $s = $this->pedir('GET', "/viajes/{$id}/seguimiento");
        $this->assertStringContainsString('ya está aceptada', $s->json('data.avisos.0'));
        // Lo que se anotó al salir se conserva.
        $this->salir($id, ['fecha' => '2027-03-11T05:20', 'guia_numero' => 'V001-5', 'guia_excepcion' => null])->assertOk();
        $this->assertNull($this->en(null, fn () => Viaje::find($id)->guia_numero));
    }

    #[Test]
    public function sunat_puede_tardar_y_se_consulta_sin_emitir_otra_vez(): void
    {
        Queue::fake();
        $this->precios();
        $id = $this->orden();
        $emisor = $this->queContesta(new Respuesta(EstadoDeGuia::Pendiente, 'ticket-9', 'T001', 8), new Respuesta(EstadoDeGuia::Aceptada, 'ticket-9', 'T001', 8, '0', 'OK'));
        $this->app->bind(EmisorDeGuias::class, fn () => $emisor);
        $this->emitir($id)->assertCreated()->assertJsonPath('data.estado', 'PENDIENTE_ENVIO')->assertJsonPath('data.numero', 'T001-8');
        $guia = $this->en(null, fn () => Guia::first()->id);
        $this->assertFalse($this->en(null, fn () => $this->app->make(EmisionDeGuias::class)->intentar($guia)));
        $this->assertFalse($this->en(null, fn () => $this->app->make(EmisionDeGuias::class)->intentar($guia)));
        $this->assertSame(['emitir', 'consultar'], $emisor->llamadas);
    }

    #[Test]
    public function un_rechazo_muestra_el_motivo_y_se_emite_otra(): void
    {
        $this->precios();
        $id = $this->orden();
        $this->emitir($id, ['respuesta_de_prueba' => 'RECHAZA'])->assertCreated()->assertJsonPath('data.estado', 'RECHAZADA')->assertJsonPath('data.rechazo.codigo', 'PRUEBA');
        $this->pedir('GET', '/viajes')->assertJsonPath('data.0.guia', 'Rechazada');
        $this->assertStringContainsString('fue rechazada', $this->pedir('GET', "/viajes/{$id}/seguimiento")->json('data.avisos.0'));
        $this->salir($id)->assertUnprocessable();
        $this->travelTo(now()->parse('2027-03-10 12:00:00', 'America/Lima'));
        $this->como($this->admin);
        // La orden se corrige y se vuelve a emitir; el número rechazado se pierde.
        $this->pedir('PUT', "/viajes/{$id}", $this->datos(['destinatario' => 'CLIENTE', 'bultos' => 10]))->assertOk();
        $this->emitir($id)->assertCreated()->assertJsonPath('data.numero', 'PRUE-2');
        $this->pedir('GET', "/viajes/{$id}/guia")->assertJsonCount(2, 'data.guias');
    }

    #[Test]
    public function con_guia_la_orden_no_cambia_hasta_anularla(): void
    {
        $this->precios();
        $id = $this->orden();
        $guia = $this->emitir($id)->assertCreated()->json('data.id');
        $this->pedir('PUT', "/viajes/{$id}", $this->datos())->assertConflict()->assertJsonPath('error.codigo', 'TIENE_GUIA');
        $this->pedir('POST', "/viajes/{$id}/anulacion", ['motivo' => 'x'])->assertConflict()->assertJsonPath('error.codigo', 'TIENE_GUIA');
        $mover = ['salida' => '2027-03-12T05:00', 'vehiculo_id' => $this->tracto(), 'remolque_id' => $this->carreta(), 'conductor_id' => $this->conductor(), 'subtotal_centimos' => 480000];
        $this->pedir('PUT', "/viajes/{$id}/programacion", $mover)->assertConflict()->assertJsonPath('error.codigo', 'TIENE_GUIA');
        $barra = collect($this->pedir('GET', '/programacion?semana=2027-03-08')->assertOk()->json('data.unidades'))->pluck('viajes')->flatten(1)->first();
        $this->assertFalse($barra['viaje']['se_mueve']);

        $this->pedir('POST', "/guias/{$guia}/anulacion", [])->assertUnprocessable();
        $this->pedir('POST', "/guias/{$guia}/anulacion", ['motivo' => 'Cambia la unidad'])->assertOk();
        $this->pedir('POST', "/guias/{$guia}/anulacion", ['motivo' => 'Otra vez'])->assertConflict();
        $this->pedir('GET', '/viajes')->assertJsonPath('data.0.guia', 'Sin emitir');
        $this->pedir('PUT', "/viajes/{$id}/programacion", $mover)->assertOk();
        // Mover la orden conserva quién recibe.
        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.destinatario', 'CLIENTE')->assertJsonPath('data.bultos', 560);
    }

    #[Test]
    public function una_guia_de_verdad_no_se_anula_todavia_y_la_base_impide_cambiar_lo_emitido(): void
    {
        $this->precios();
        $id = $this->orden();
        $emisor = $this->queContesta(new Respuesta(EstadoDeGuia::Aceptada, 'x', 'T001', 1));
        $this->app->bind(EmisorDeGuias::class, fn () => $emisor);
        $guia = $this->emitir($id)->assertCreated()->assertJsonPath('data.prueba', false)->json('data.id');
        $this->pedir('POST', "/guias/{$guia}/anulacion", ['motivo' => 'x'])->assertConflict()->assertJsonPath('error.codigo', 'AUN_NO_SE_ANULA');
        foreach (["contenido = '{}'", 'numero = 5', "estado = 'PENDIENTE_ENVIO'", 'prueba = true', "mensaje_sunat = 'x'"] as $cambio) {
            try {
                $this->en(null, fn () => DB::transaction(fn () => DB::statement("UPDATE guia_remision SET {$cambio}")));
                $this->fail("La base dejó pasar: {$cambio}");
            } catch (QueryException $e) {
                $this->assertSame('23514', $e->getCode());
            }
        }
        $this->expectException(QueryException::class);
        $this->en(null, fn () => DB::statement('DELETE FROM guia_remision'));
    }

    #[Test]
    public function lo_de_un_tercero_un_borrador_o_un_viaje_en_ruta_no_se_emite(): void
    {
        $this->precios();
        $ruc = $this->ruc('2055566677');
        $tercero = $this->pedir('POST', '/terceros', ['ruc' => $ruc, 'razon_social' => 'Cargas Sur SAC'])->assertCreated()->json('data.id');
        $deTercero = $this->programar(['modalidad_servicio' => 'TERCERIZADO', 'tercero_id' => $tercero, 'unidad_tercero' => 'T3S3', 'costo_tercero_centimos' => 400000])->assertCreated()->json('data.id');
        $this->pedir('GET', "/viajes/{$deTercero}/guia")->assertOk()->assertJsonPath('data.contenido', null);
        $this->emitir($deTercero)->assertConflict();
        $borrador = $this->programar(['programar' => false])->assertCreated()->json('data.id');
        $this->emitir($borrador)->assertConflict();
        $this->salir($deTercero, ['guia_numero' => 'V001-1'])->assertOk();
        $enRuta = $this->pedir('POST', '/viajes', $this->datos(['salida' => '2027-03-11T05:30']))->assertCreated()->json('data.id');
        $this->salir($enRuta, ['fecha' => '2027-03-11T05:40', 'guia_numero' => 'V001-2'])->assertOk();
        $this->emitir($enRuta)->assertConflict();
        $this->assertSame(0, $this->en(null, fn () => Guia::count()));
    }

    #[Test]
    public function quien_envia_y_quien_recibe_se_comprueban(): void
    {
        $this->precios();
        $otro = fn (array $x) => $this->programar(['destinatario' => 'OTRO', 'destinatario_tipo_documento' => 'RUC', 'destinatario_nombre' => 'Planta Sur', 'destinatario_numero_documento' => $this->ruc()] + $x);
        foreach ([['destinatario_numero_documento' => '20123456789', 'x' => 'destinatario_numero_documento'], ['destinatario_numero_documento' => null, 'x' => 'destinatario_numero_documento'], ['destinatario_nombre' => ' ', 'x' => 'destinatario_nombre'], ['destinatario_tipo_documento' => null, 'x' => 'destinatario_tipo_documento'], ['bultos' => 0, 'x' => 'bultos']] as $mal) {
            $this->programar($mal + ['destinatario' => 'OTRO', 'destinatario_tipo_documento' => 'RUC', 'destinatario_nombre' => 'Planta Sur', 'destinatario_numero_documento' => $this->ruc()])->assertUnprocessable()->assertJsonPath('error.campo', $mal['x']);
        }
        $id = $otro(['unidad_medida' => 'PALLET', 'cantidad_declarada' => 14, 'peso_canonico_kg' => 8400, 'bultos' => 99])->assertCreated()->json('data.id');
        // En paletas, los bultos son lo que ya se declaró.
        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.bultos', 14)->assertJsonPath('data.destinatario_nombre', 'Planta Sur')->assertJsonPath('data.remitente', 'CLIENTE');
        // Al volver a ser el cliente, no queda nada del otro.
        $this->pedir('PUT', "/viajes/{$id}", $this->datos(['destinatario' => 'CLIENTE', 'destinatario_nombre' => 'Planta Sur']))->assertOk();
        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.destinatario_nombre', null);
    }

    #[Test]
    public function cada_empresa_y_cada_sucursal_solo_ve_y_emite_lo_suyo(): void
    {
        $this->precios();
        [$lima, $cusco] = [$this->sucursal('Lima'), $this->sucursal('Cusco')];
        $id = $this->orden(['sucursal_id' => $lima]);
        $guia = $this->emitir($id)->assertCreated()->json('data.id');
        [$otroTenant, $otroAdmin] = $this->empresa();
        foreach ([$otroAdmin, $this->persona('OPERACIONES', 'De Cusco', [$cusco])] as $ajeno) {
            $this->como($ajeno);
            $this->pedir('GET', "/viajes/{$id}/guia")->assertNotFound();
            $this->emitir($id)->assertNotFound();
            $this->pedir('POST', "/guias/{$guia}/anulacion", ['motivo' => 'x'])->assertNotFound();
        }
        $this->assertSame(0, $this->en($otroTenant, fn () => DB::table('guia_remision')->count()));
        $this->como($this->persona('TALLER', 'Taller'));
        $this->pedir('GET', "/viajes/{$id}/guia")->assertForbidden();
        $this->emitir($id)->assertForbidden();
        $this->pedir('POST', "/guias/{$guia}/anulacion", ['motivo' => 'x'])->assertForbidden();
        // Contabilidad no programa, pero emite (doc 17).
        $this->como($this->persona('CONTABILIDAD', 'Contadora'))->pedir('GET', "/viajes/{$id}/guia")->assertOk();
    }

    #[Test]
    public function el_simulado_nunca_emite_en_produccion_y_sin_emisor_se_dice(): void
    {
        $this->assertInstanceOf(EmisorSimulado::class, $this->app->make(EmisorDeGuias::class));
        $this->app['env'] = 'production';
        $this->assertInstanceOf(SinEmisor::class, $this->app->make(EmisorDeGuias::class));
        $this->app['env'] = 'testing';
        $this->precios();
        $id = $this->orden();
        config(['guias.emisor' => 'ninguno']);
        $this->assertStringContainsString('todavía no está conectada', $this->pedir('GET', "/viajes/{$id}/guia")->assertOk()->json('data.impedimento'));
        $this->emitir($id)->assertConflict();
        $this->salir($id, ['guia_numero' => 'V001-5'])->assertOk();
    }

    /** Un emisor de verdad que contesta, en orden, lo que se le indica. */
    private function queContesta(Respuesta ...$respuestas): EmisorDeGuias
    {
        return new class($respuestas) implements EmisorDeGuias
        {
            /** @var list<string> */
            public array $llamadas = [];

            public function __construct(private array $respuestas) {}

            public function disponible(): bool
            {
                return true;
            }

            public function esDePrueba(): bool
            {
                return false;
            }

            public function emitir(Guia $guia): Respuesta
            {
                $this->llamadas[] = 'emitir';

                return array_shift($this->respuestas);
            }

            public function consultar(Guia $guia): Respuesta
            {
                $this->llamadas[] = 'consultar';

                return array_shift($this->respuestas);
            }
        };
    }
}
