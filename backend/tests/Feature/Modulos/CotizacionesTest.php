<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Auditoria\Dominio\Accion;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Tarifario\Aplicacion\ArmadoDeCotizacion;
use App\Modulos\Tarifario\Infraestructura\Correos\CotizacionParaCliente;
use App\Modulos\Tarifario\Infraestructura\EnviarCotizacion;
use App\Modulos\Tarifario\Infraestructura\Modelos\Cotizacion;
use App\Modulos\Tarifario\Infraestructura\Modelos\EnvioDeCotizacion;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\CasoConBase;
use Tests\ConEmpresas;

/** Cotizaciones con PDF y correo (doc 11). */
class CotizacionesTest extends CasoConBase
{
    use ConEmpresas;

    protected function setUpTraits(): array
    {
        $this->travelTo(now()->parse('2027-03-10 12:00:00', 'America/Lima'));

        return parent::setUpTraits();
    }

    private function ruta(?string $tenant = null, string $nombre = 'Lima a Arequipa'): string
    {
        return $this->contexto()->durante($tenant ?? $this->tenant, fn () => Ruta::firstOrCreate(['nombre' => $nombre], ['origen_ubigeo' => '150103', 'destino_ubigeo' => '040103', 'km_reales' => 1000])->id);
    }

    private function cliente(?string $tenant = null, string $nombre = 'Minera Sur SAC'): string
    {
        return $this->contexto()->durante($tenant ?? $this->tenant, fn () => Cliente::firstOrCreate(['razon_social' => $nombre], ['tipo_documento' => 'DNI', 'numero_documento' => (string) random_int(10000000, 99999999), 'condicion_pago_dias' => 30, 'contacto_nombre' => 'Rosa Díaz', 'contacto_email' => 'compras@minera.test'])->id);
    }

    /** Tarifa S/ 4,800, peligrosa 15 % y costo S/ 4.38 por km: 1000 km cuestan S/ 4,380. */
    private function precios(): static
    {
        $this->como($this->admin);
        $desde = ['vigencia_desde' => '2027-03-10'];
        $this->pedir('POST', '/tarifas', $desde + ['ruta_id' => $this->ruta(), 'unidad' => 'T3S3', 'modelo' => 'VIAJE', 'precio_centimos' => 480000])->assertCreated();
        $this->pedir('POST', '/recargos', $desde + ['tipo' => 'PELIGROSA', 'forma' => 'PORCENTAJE', 'porcentaje_centesimos' => 1500])->assertCreated();
        $this->pedir('POST', '/costos-km', $desde + ['unidad' => 'T3S3', 'precio_centimos' => 438])->assertCreated();

        return $this;
    }

    private function datos(array $cambios = []): array
    {
        return $cambios + [
            'cliente_id' => $this->cliente(), 'ruta_id' => $this->ruta(), 'unidad' => 'T3S3', 'tipo_carga' => 'PELIGROSA', 'peso_kg' => 28000, 'recargos' => [['tipo' => 'PELIGROSA']],
            'detalle_carga' => 'Reactivos en cilindros', 'condiciones' => "Pago a 30 días.\nIncluye 4 horas de espera.", 'valida_hasta' => '2027-04-09', 'emitir' => true, 'total_centimos' => 651360,
        ];
    }

    private function cotizar(array $cambios = []): TestResponse
    {
        return $this->pedir('POST', '/cotizaciones', $this->datos($cambios));
    }

    private function correo(string $id, array $cambios = []): TestResponse
    {
        return $this->pedir('POST', "/cotizaciones/{$id}/envios", $cambios + ['para' => 'compras@minera.test', 'mensaje' => 'Buenas tardes.']);
    }

    #[Test]
    public function solo_cotiza_quien_tiene_permiso_y_solo_el_administrador_cambia_los_datos_del_documento(): void
    {
        $id = $this->precios()->cotizar()->assertCreated()->assertJsonPath('data.numero', 'COT-0001')->json('data.id');
        $rutas = [['GET', '/cotizaciones'], ['GET', '/cotizaciones/resumen'], ['GET', '/cotizaciones/opciones'], ['GET', '/cotizaciones/exportacion'], ['GET', "/cotizaciones/{$id}"], ['GET', "/cotizaciones/{$id}/pdf"],
            ['POST', '/cotizaciones/revision'], ['POST', '/cotizaciones/vista-previa'], ['POST', '/cotizaciones'], ['PUT', "/cotizaciones/{$id}"], ['DELETE', "/cotizaciones/{$id}"], ['POST', "/cotizaciones/{$id}/envios"], ['POST', "/cotizaciones/{$id}/aceptacion"], ['POST', "/cotizaciones/{$id}/rechazo"]];
        foreach (['TALLER', 'CONTABILIDAD'] as $rol) {
            $this->como($this->persona($rol, $rol));
            foreach ($rutas as [$metodo, $ruta]) {
                $this->assertSame(403, $this->pedir($metodo, $ruta)->getStatusCode(), "{$rol} {$metodo} {$ruta}");
            }
        }
        $this->como($this->persona('OPERACIONES', 'Olga'));
        $this->pedir('GET', '/cotizaciones')->assertOk()->assertJsonPath('meta.total', 1);
        $this->cotizar()->assertCreated()->assertJsonPath('data.numero', 'COT-0002');
        $this->pedir('GET', '/datos-documento')->assertForbidden();
        $this->pedir('POST', '/datos-documento', ['telefono' => '1'])->assertForbidden();
    }

    #[Test]
    public function lo_de_otra_empresa_no_existe(): void
    {
        $this->precios();
        $mia = $this->cotizar()->json('data.id');
        [$otra, $otro] = $this->empresa();
        $this->como($otro);
        foreach ([['GET', ''], ['GET', '/pdf'], ['POST', '/aceptacion']] as [$metodo, $fin]) {
            $this->pedir($metodo, "/cotizaciones/{$mia}{$fin}")->assertNotFound();
        }
        $this->pedir('PUT', "/cotizaciones/{$mia}", $this->datos())->assertNotFound();
        $this->correo($mia)->assertNotFound();
        $this->pedir('POST', "/cotizaciones/{$mia}/rechazo", ['motivo' => 'PRECIO'])->assertNotFound();
        $this->pedir('GET', '/cotizaciones')->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/cotizaciones/resumen')->assertJsonPath('data.esperan.cuantas', 0)->assertJsonPath('data.clientes', []);
        $this->pedir('GET', '/cotizaciones/opciones')->assertJsonPath('data.clientes', [])->assertJsonPath('data.rutas', []);

        // Tampoco puede cotizar con el cliente, la ruta o la sucursal de otra empresa.
        $suyo = ['cliente_id' => $this->cliente($otra), 'ruta_id' => $this->ruta($otra), 'precio_centimos' => 100000, 'recargos' => [], 'total_centimos' => 118000];
        $this->cotizar(['cliente_id' => $this->cliente()] + $suyo)->assertUnprocessable()->assertJsonPath('error.campo', 'cliente_id');
        $this->cotizar(['ruta_id' => $this->ruta()] + $suyo)->assertUnprocessable()->assertJsonPath('error.campo', 'ruta_id');
        $this->cotizar(['sucursal_id' => $this->sucursal('Lima')] + $suyo)->assertUnprocessable()->assertJsonPath('error.campo', 'sucursal_id');
        // Cada empresa lleva su propia numeración.
        $this->cotizar(['tenant_id' => $this->tenant] + $suyo)->assertCreated()->assertJsonPath('data.numero', 'COT-0001');
    }

    #[Test]
    public function cada_persona_ve_las_de_sus_sucursales_y_las_suyas(): void
    {
        $this->precios();
        [$lima, $puno] = [$this->sucursal('Lima'), $this->sucursal('Puno')];
        $general = $this->cotizar()->json('data.id');
        $dePuno = $this->cotizar(['sucursal_id' => $puno])->json('data.id');
        $deLima = $this->cotizar(['sucursal_id' => $lima])->json('data.id');

        $this->como($this->persona('OPERACIONES', 'Olga', [$lima]));
        $suya = $this->cotizar()->assertCreated()->json('data.id'); // con una sola sucursal no hace falta elegir
        $this->assertEqualsCanonicalizing([$deLima, $suya], $this->pedir('GET', '/cotizaciones')->collect('data')->pluck('id')->all());
        $this->pedir('GET', "/cotizaciones/{$suya}")->assertJsonPath('data.sucursal', 'Lima');
        $this->pedir('GET', '/cotizaciones/resumen')->assertJsonPath('data.esperan.cuantas', 2);
        foreach ([$general, $dePuno] as $ajena) {
            $this->pedir('GET', "/cotizaciones/{$ajena}")->assertNotFound();
            $this->pedir('GET', "/cotizaciones/{$ajena}/pdf")->assertNotFound();
            $this->correo($ajena)->assertNotFound();
            $this->pedir('POST', "/cotizaciones/{$ajena}/aceptacion")->assertNotFound();
        }
        $this->cotizar(['sucursal_id' => $puno])->assertUnprocessable()->assertJsonPath('error.campo', 'sucursal_id');
        $this->pedir('GET', '/cotizaciones/opciones')->assertJsonPath('data.sucursal_obligatoria', true)->assertJsonCount(1, 'data.sucursales');

        $this->como($this->persona('OPERACIONES', 'Raúl', [$lima, $puno]));
        $this->cotizar()->assertUnprocessable()->assertJsonPath('error.codigo', 'FALTA_LA_SUCURSAL');
    }

    #[Test]
    public function la_cuenta_la_hace_el_servidor_y_un_precio_que_cambio_no_se_emite(): void
    {
        $this->precios();
        $this->pedir('POST', '/cotizaciones/revision', $this->datos(['cliente_id' => null]))->assertOk()->assertJsonPath('data.cuenta.total', 651360)->assertJsonPath('data.costo.monto', 438000);
        $this->cotizar(['total_centimos' => 100])->assertStatus(409)->assertJsonPath('error.codigo', 'PRECIO_CAMBIO');
        $this->cotizar(['total_centimos' => null])->assertStatus(409);
        $this->assertSame(0, $this->contexto()->durante($this->tenant, fn () => Cotizacion::count()));

        $id = $this->cotizar()->json('data.id');
        $this->pedir('GET', "/cotizaciones/{$id}")->assertJsonPath('data.subtotal', 552000)->assertJsonPath('data.igv', 99360)->assertJsonPath('data.total', 651360)
            ->assertJsonPath('data.lineas.0', ['monto' => 480000, 'detalle' => null, 'concepto' => 'Flete por viaje completo'])
            ->assertJsonPath('data.lineas.1', ['monto' => 72000, 'detalle' => '15 % del flete', 'concepto' => 'Recargo: Carga peligrosa'])
            ->assertJsonPath('data.costo', ['monto' => 438000, 'margen' => 114000, 'porcentaje' => 20.7])->assertJsonPath('data.fuera_de_tarifario', false);
    }

    #[Test]
    public function por_tonelada_o_por_bulto_se_pide_lo_que_falta(): void
    {
        $this->como($this->admin);
        $tarifa = ['ruta_id' => $this->ruta(), 'vigencia_desde' => '2027-03-10'];
        $this->pedir('POST', '/tarifas', $tarifa + ['unidad' => 'T3S3', 'modelo' => 'TONELADA', 'precio_centimos' => 18500])->assertCreated();
        $this->pedir('POST', '/tarifas', $tarifa + ['unidad' => 'C2', 'modelo' => 'BULTO', 'precio_centimos' => 300])->assertCreated();
        $sin = ['recargos' => [], 'emitir' => false];
        // Los bultos no se toman como kilos ni al revés.
        $this->cotizar(['peso_kg' => null, 'cantidad' => 300] + $sin)->assertUnprocessable()->assertJsonPath('error.campo', 'peso_kg');
        $this->cotizar(['unidad' => 'C2'] + $sin)->assertUnprocessable()->assertJsonPath('error.campo', 'cantidad');
        $id = $this->cotizar(['peso_kg' => 28500] + $sin)->assertCreated()->json('data.id');
        $this->pedir('GET', "/cotizaciones/{$id}")->assertJsonPath('data.subtotal', 527250)->assertJsonPath('data.lineas.0.detalle', 'S/ 185.00 × 28.5 toneladas');
        $id = $this->cotizar(['unidad' => 'C2', 'cantidad' => 300] + $sin)->json('data.id');
        $this->pedir('GET', "/cotizaciones/{$id}")->assertJsonPath('data.subtotal', 90000)->assertJsonPath('data.cantidad', 300);
        $this->cotizar(['unidad' => 'C3'] + $sin)->assertUnprocessable()->assertJsonPath('error.campo', 'precio_centimos');
    }

    #[Test]
    public function un_borrador_se_corrige_y_una_emitida_ya_no(): void
    {
        $this->precios();
        $id = $this->cotizar(['emitir' => false])->assertCreated()->assertJsonPath('data.numero', null)->json('data.id');
        $this->pedir('GET', "/cotizaciones/{$id}")->assertJsonPath('data.estado', 'BORRADOR')->assertJsonPath('data.emitida_el', null);
        $this->correo($id)->assertStatus(409);
        $this->pedir('POST', "/cotizaciones/{$id}/aceptacion")->assertStatus(409);
        $this->pedir('PUT', "/cotizaciones/{$id}", $this->datos(['recargos' => [], 'emitir' => false]))->assertOk();
        $this->pedir('GET', "/cotizaciones/{$id}")->assertJsonPath('data.subtotal', 480000);
        $this->assertNotContains('EMITIO_COTIZACION', $this->auditoria());
        $this->pedir('PUT', "/cotizaciones/{$id}", $this->datos())->assertOk()->assertJsonPath('data.numero', 'COT-0001');
        $this->pedir('PUT', "/cotizaciones/{$id}", $this->datos(['emitir' => false]))->assertStatus(409)->assertJsonPath('error.codigo', 'YA_EMITIDA');
        $this->assertContains('EMITIO_COTIZACION', $this->auditoria());

        // La base tampoco lo permite, aunque la aplicación se equivoque.
        $this->contexto()->durante($this->tenant, function () use ($id): void {
            foreach ([['total_centimos' => 1, 'igv_centimos' => 1, 'subtotal_centimos' => 0], ['numero' => 9], ['condiciones' => 'otras'], ['estado' => 'BORRADOR', 'numero' => null], ['deleted_at' => now()], ['documento' => '{}']] as $cambio) {
                try {
                    DB::transaction(fn () => DB::table('cotizacion')->where('id', $id)->update($cambio));
                    $this->fail('No debió pasar: '.json_encode($cambio));
                } catch (QueryException $e) {
                    $this->assertSame('23514', $e->getCode());
                }
            }
        });
    }

    #[Test]
    public function un_borrador_se_descarta_y_una_emitida_no(): void
    {
        $this->precios();
        [$lima, $puno] = [$this->sucursal('Lima'), $this->sucursal('Puno')];
        $emitida = $this->cotizar()->json('data.id');
        $id = $this->cotizar(['emitir' => false, 'sucursal_id' => $puno])->json('data.id');
        $this->pedir('DELETE', "/cotizaciones/{$emitida}")->assertStatus(409)->assertJsonPath('error.codigo', 'YA_EMITIDA');

        // Ni otra empresa ni quien no ve esa sucursal.
        $this->como($this->empresa()[1]);
        $this->pedir('DELETE', "/cotizaciones/{$id}")->assertNotFound();
        $this->como($this->persona('OPERACIONES', 'Olga', [$lima]));
        $this->pedir('DELETE', "/cotizaciones/{$id}")->assertNotFound();

        $this->como($this->admin);
        $this->pedir('GET', '/cotizaciones')->assertJsonPath('meta.total', 2);
        $this->pedir('DELETE', "/cotizaciones/{$id}")->assertOk();
        $this->pedir('GET', '/cotizaciones')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $emitida);
        $this->pedir('GET', "/cotizaciones/{$id}")->assertNotFound();
        $this->pedir('GET', "/cotizaciones/{$id}/pdf")->assertNotFound();
        $this->pedir('PUT', "/cotizaciones/{$id}", $this->datos())->assertNotFound();
        $this->pedir('DELETE', "/cotizaciones/{$id}")->assertNotFound();
        // No se borra de la base y no gasta número.
        $this->assertSame(1, $this->contexto()->durante($this->tenant, fn () => Cotizacion::onlyTrashed()->whereKey($id)->count()));
        $this->cotizar()->assertJsonPath('data.numero', 'COT-0002');
        $fila = $this->pedir('GET', '/auditoria?grupo=COTIZACIONES')->collect('data')->firstWhere('sobre', 'Borrador de cotización');
        $this->assertStringContainsString('Cliente: Minera Sur SAC', $fila['antes']);
    }

    #[Test]
    public function una_emitida_conserva_su_precio_y_sus_datos(): void
    {
        $this->precios();
        $id = $this->cotizar()->json('data.id');
        $antes = $this->pedir('GET', "/cotizaciones/{$id}")->json('data');
        $this->travelTo(now()->addDay());
        $this->como($this->admin);
        $this->pedir('POST', '/tarifas', ['ruta_id' => $this->ruta(), 'unidad' => 'T3S3', 'modelo' => 'VIAJE', 'precio_centimos' => 990000, 'vigencia_desde' => '2027-03-11'])->assertCreated();
        $this->contexto()->durante($this->tenant, function (): void {
            Cliente::whereKey($this->cliente())->update(['razon_social' => 'Otro nombre SAC']);
            Ruta::whereKey($this->ruta())->update(['nombre' => 'Otro camino']);
        });
        $this->pedir('POST', '/datos-documento', ['direccion' => 'Av. Nueva 1'])->assertOk();
        $despues = $this->pedir('GET', "/cotizaciones/{$id}")->json('data');
        $this->assertSame($antes, $despues);
        $this->contexto()->durante($this->tenant, fn () => $this->assertNull(Cotizacion::find($id)->documento['empresa']['direccion']));
    }

    #[Test]
    public function bajo_el_costo_avisa_y_pide_el_motivo_sin_bloquear(): void
    {
        $this->precios();
        $bajo = ['precio_centimos' => 300000, 'recargos' => [], 'total_centimos' => 354000];
        $this->cotizar($bajo)->assertUnprocessable()->assertJsonPath('error.campo', 'motivo_bajo_costo');
        $this->cotizar(['motivo_bajo_costo' => '   '] + $bajo)->assertUnprocessable();
        $this->cotizar(['emitir' => false] + $bajo)->assertCreated(); // como borrador todavía no hace falta
        $id = $this->cotizar(['motivo_bajo_costo' => 'Cliente nuevo'] + $bajo)->assertCreated()->json('data.id');
        $this->pedir('GET', "/cotizaciones/{$id}")->assertJsonPath('data.bajo_costo', true)->assertJsonPath('data.motivo_bajo_costo', 'Cliente nuevo')->assertJsonPath('data.fuera_de_tarifario', true)->assertJsonPath('data.costo.margen', -138000);
        // Si el precio alcanza, un motivo que quedó escrito no se guarda.
        $otra = $this->cotizar(['motivo_bajo_costo' => 'No aplica'])->json('data.id');
        $this->pedir('GET', "/cotizaciones/{$otra}")->assertJsonPath('data.motivo_bajo_costo', null);

        // Operaciones se entera de que no alcanza, pero no ve las cifras.
        $this->como($this->persona('OPERACIONES', 'Olga'));
        $this->pedir('GET', "/cotizaciones/{$id}")->assertJsonPath('data.bajo_costo', true)->assertJsonPath('data.costo', null)->assertDontSee('438000');
        $this->pedir('POST', '/cotizaciones/revision', $this->datos($bajo))->assertJsonPath('data.alcanza', false)->assertJsonPath('data.costo', null)->assertDontSee('438000');
    }

    #[Test]
    public function el_costo_y_el_motivo_no_salen_en_el_documento_ni_en_el_correo(): void
    {
        $this->precios();
        $id = $this->cotizar(['precio_centimos' => 300000, 'recargos' => [], 'total_centimos' => 354000, 'motivo_bajo_costo' => 'Secreto comercial'])->json('data.id');
        $this->contexto()->durante($this->tenant, function () use ($id): void {
            $c = Cotizacion::find($id);
            // Un dato nuevo en el documento obliga a revisar esta lista.
            $this->assertEqualsCanonicalizing(['empresa', 'cliente', 'ruta', 'unidad', 'carga', 'peso', 'detalle', 'lineas', 'subtotal', 'porcentaje_igv', 'igv', 'total', 'condiciones', 'preparada_por'], array_keys($c->documento));
            $escrito = json_encode($c->documento, JSON_UNESCAPED_UNICODE);
            foreach (['Secreto', '438000', 'costo', 'margen'] as $prohibido) {
                $this->assertStringNotContainsStringIgnoringCase($prohibido, $escrito);
            }
        });
    }

    #[Test]
    public function el_pdf_se_genera_y_no_ejecuta_lo_que_alguien_escribio(): void
    {
        $this->precios();
        $id = $this->cotizar(['detalle_carga' => '<script>alert(1)</script><img src="http://127.0.0.1:9/x">', 'condiciones' => '<b>Pago</b> & entrega'])->json('data.id');
        $r = $this->pedir('GET', "/cotizaciones/{$id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'attachment; filename="COT-0001.pdf"');
        $this->assertStringStartsWith('%PDF-', $r->getContent());
        $this->assertStringNotContainsString('/JavaScript', $r->getContent());
        $previa = $this->pedir('POST', '/cotizaciones/vista-previa', $this->datos())->assertOk();
        $this->assertStringStartsWith('%PDF-', $previa->getContent());
        $this->assertSame(1, $this->contexto()->durante($this->tenant, fn () => Cotizacion::count())); // la vista previa no guarda
        $contenido = $this->contexto()->durante($this->tenant, fn () => Cotizacion::find($id)->documento);
        $html = view('tarifario-pdf::cotizacion', $contenido + ['numero' => 'COT-0001', 'fecha' => '', 'valida' => '', 'logo' => null])->render();
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('&lt;b&gt;Pago&lt;/b&gt; &amp; entrega', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    #[Test]
    public function el_correo_lleva_el_pdf_y_la_respuesta_llega_a_quien_cotizo(): void
    {
        $this->precios();
        $olga = $this->persona('OPERACIONES', 'Olga Ruiz');
        $this->como($olga);
        $id = $this->cotizar()->json('data.id');
        $this->pedir('GET', "/cotizaciones/{$id}")->assertJsonPath('data.estado', 'EMITIDA')->assertJsonPath('data.cliente_correo', 'compras@minera.test');
        foreach (['', 'no es correo', "a@b.pe\r\nBcc: x@y.pe", 'a@b.pe, c@d.pe'] as $malo) {
            $this->correo($id, ['para' => $malo])->assertUnprocessable()->assertJsonPath('error.campo', 'para');
        }
        $this->como($this->admin);
        $this->correo($id, ['copia' => 'gerencia@minera.test', 'mensaje' => "Hola <b>Rosa</b>\nGracias"])->assertStatus(202);

        Mail::assertSent(CotizacionParaCliente::class, function (CotizacionParaCliente $c) use ($olga): bool {
            $html = $c->render();

            return $c->hasTo('compras@minera.test') && $c->hasCc('gerencia@minera.test') && $c->hasReplyTo($olga->email) && str_contains($c->envelope()->subject, 'Cotización COT-0001 de')
                && str_contains($html, "Hola &lt;b&gt;Rosa&lt;/b&gt;<br>\nGracias") && count($c->attachments()) === 1;
        });
        $this->pedir('GET', "/cotizaciones/{$id}")->assertJsonPath('data.estado', 'ENVIADA')->assertJsonPath('data.envios.0.estado', 'ENVIADO')->assertJsonPath('data.envios.0.autor', 'Mariela Rojas');
        $this->assertContains('ENVIO_COTIZACION', $this->auditoria());
    }

    #[Test]
    public function un_envio_no_sale_dos_veces_y_si_falla_se_dice(): void
    {
        $this->precios();
        $id = $this->cotizar()->json('data.id');
        Queue::fake();
        $this->correo($id)->assertStatus(202);
        $this->pedir('GET', "/cotizaciones/{$id}")->assertJsonPath('data.estado', 'EMITIDA')->assertJsonPath('data.envios.0.estado', 'EN_COLA');
        $envio = $this->contexto()->durante($this->tenant, fn () => EnvioDeCotizacion::value('id'));
        $tarea = new EnviarCotizacion($this->tenant, $envio);
        $tarea->handle($this->contexto(), app(ArmadoDeCotizacion::class));
        $tarea->handle($this->contexto(), app(ArmadoDeCotizacion::class));
        Mail::assertSentCount(1);
        $tarea->failed(null); // ya salió: no se marca como fallido
        $this->pedir('GET', "/cotizaciones/{$id}")->assertJsonPath('data.envios.0.estado', 'ENVIADO');

        $this->correo($id)->assertStatus(202);
        $segundo = $this->contexto()->durante($this->tenant, fn () => EnvioDeCotizacion::where('estado', 'EN_COLA')->value('id'));
        (new EnviarCotizacion($this->tenant, $segundo))->failed(null);
        $this->pedir('GET', "/cotizaciones/{$id}")->assertJsonPath('data.envios.1.estado', 'FALLIDO')->assertJsonPath('data.estado', 'ENVIADA');
    }

    #[Test]
    public function hay_un_tope_de_correos_por_hora(): void
    {
        $this->precios();
        $id = $this->cotizar()->json('data.id');
        for ($i = 0; $i < 30; $i++) {
            $this->correo($id, ['para' => 'malo']);
        }
        $this->correo($id)->assertStatus(429);
    }

    #[Test]
    public function se_marca_la_respuesta_una_sola_vez(): void
    {
        $this->precios();
        [$a, $b] = [$this->cotizar()->json('data.id'), $this->cotizar()->json('data.id')];
        $this->pedir('POST', "/cotizaciones/{$a}/aceptacion")->assertOk();
        $this->pedir('POST', "/cotizaciones/{$a}/rechazo", ['motivo' => 'PRECIO'])->assertStatus(409);
        $this->pedir('POST', "/cotizaciones/{$b}/rechazo", ['motivo' => 'PORQUE_SI'])->assertUnprocessable();
        $this->pedir('POST', "/cotizaciones/{$b}/rechazo", ['motivo' => 'PRECIO'])->assertOk();
        $this->pedir('POST', "/cotizaciones/{$b}/aceptacion")->assertStatus(409);
        $this->correo($b)->assertStatus(409);
        $this->pedir('GET', "/cotizaciones/{$b}")->assertJsonPath('data.estado', 'RECHAZADA')->assertJsonPath('data.motivo', 'Precio')->assertJsonPath('data.respondio', 'Mariela Rojas');
        $this->pedir('GET', '/cotizaciones/resumen')->assertJsonPath('data.aceptadas', ['cuantas' => 1, 'monto' => 552000])->assertJsonPath('data.respondidas', 2)->assertJsonPath('data.esperan.cuantas', 0);
        $this->contexto()->durante($this->tenant, function () use ($a): void {
            $this->expectException(QueryException::class);
            DB::transaction(fn () => DB::table('cotizacion')->where('id', $a)->update(['estado' => 'EMITIDA', 'respondida_por' => null, 'respondida_en' => null]));
        });
    }

    #[Test]
    public function la_vencida_no_se_acepta_ni_se_envia(): void
    {
        $this->precios();
        $id = $this->cotizar(['valida_hasta' => '2027-03-12'])->json('data.id');
        $this->pedir('GET', '/cotizaciones?estado=POR_VENCER')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.vence_en', 2);
        $this->travelTo(now()->parse('2027-03-12 23:59:00', 'America/Lima')); // todavía es su último día
        $this->como($this->admin);
        $this->pedir('GET', "/cotizaciones/{$id}")->assertJsonPath('data.estado', 'EMITIDA')->assertJsonPath('data.vence_en', 0);
        $this->travelTo(now()->parse('2027-03-13 00:01:00', 'America/Lima'));
        $this->pedir('GET', "/cotizaciones/{$id}")->assertJsonPath('data.estado', 'VENCIDA')->assertJsonPath('data.vence_en', null);
        $this->pedir('POST', "/cotizaciones/{$id}/aceptacion")->assertStatus(409);
        $this->correo($id)->assertStatus(409);
        $this->pedir('GET', '/cotizaciones?estado=VENCIDA')->assertJsonPath('meta.total', 1);
        $this->pedir('GET', '/cotizaciones/resumen')->assertJsonPath('data.esperan.cuantas', 0);
        $this->pedir('POST', "/cotizaciones/{$id}/rechazo", ['motivo' => 'PLAZO'])->assertOk();
        $this->cotizar(['valida_hasta' => '2027-03-12'])->assertUnprocessable()->assertJsonPath('error.campo', 'valida_hasta');
    }

    #[Test]
    public function la_lista_busca_filtra_ordena_y_exporta(): void
    {
        $this->precios();
        $textil = $this->cliente(null, 'Textil Lima SAC');
        $this->cotizar();
        $this->cotizar(['cliente_id' => $textil, 'recargos' => [], 'total_centimos' => 566400]);
        $this->cotizar(['cliente_id' => $textil, 'emitir' => false]);
        $total = fn (string $q) => $this->pedir('GET', "/cotizaciones?{$q}")->assertOk()->json('meta.total');
        $this->assertSame([3, 1, 2, 3, 1, 2, 2, 0, 1, 0, 3, 0], array_map($total, ['', 'buscar=cot-0002', 'buscar=textil', 'buscar=arequipa', 'estado=BORRADOR', 'estado=EMITIDA', "cliente={$textil}", 'desde=2027-03-11', 'buscar=borrador', 'estado=ACEPTADA', 'unidad=T3S3', 'unidad=C2']));
        $this->assertSame(2, $total('desde=2027-03-10&hasta=2027-03-10'));
        $this->assertSame([480000, 552000, 552000], $this->pedir('GET', '/cotizaciones?orden=monto&direccion=asc')->collect('data')->pluck('subtotal')->all());
        foreach (['numero', 'cliente', 'ruta', 'emitida', 'vence', 'estado', 'reciente'] as $orden) {
            $this->assertSame(3, $total("orden={$orden}"));
        }
        $this->pedir('GET', '/cotizaciones?orden=costo_centimos')->assertUnprocessable();
        $this->pedir('GET', '/cotizaciones/exportacion')->assertOk();
        $this->assertContains('EXPORTO', $this->auditoria());
    }

    #[Test]
    public function el_logo_se_revisa_y_se_guarda_una_copia_limpia(): void
    {
        Storage::fake();
        $this->precios();
        $subir = fn (array $datos) => $this->post('/api/v1/datos-documento', $datos, ['Accept' => 'application/json', 'X-NubeCarga' => 'archivo', 'Content-Type' => 'multipart/form-data']);
        foreach ([UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;'), UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"/>'), UploadedFile::fake()->image('g.png', 4100, 10), UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'), UploadedFile::fake()->image('p.png')->size(3000)] as $malo) {
            $this->app['auth']->forgetGuards();
            $subir(['logo' => $malo])->assertUnprocessable()->assertJsonPath('error.campo', 'logo');
        }
        Storage::assertDirectoryEmpty('');
        $this->app['auth']->forgetGuards();
        $subir(['logo' => UploadedFile::fake()->image('logo.jpg', 1200, 400), 'direccion' => 'Av. Argentina 123', 'telefono' => '01 555-1234', 'correo' => 'ventas@empresa.pe', 'condiciones' => 'Pago a 30 días.'])->assertOk();
        $archivos = Storage::allFiles();
        $this->assertCount(1, $archivos);
        $this->assertStringStartsWith("{$this->tenant}/logos/", $archivos[0]);
        $this->assertSame([600, 200, IMAGETYPE_PNG], array_slice((array) getimagesizefromstring(Storage::get($archivos[0])), 0, 3));
        $this->pedir('GET', '/datos-documento')->assertJsonPath('data.telefono', '01 555-1234')->assertJsonPath('data.logo', fn (string $l) => str_starts_with($l, 'data:image/png;base64,'));
        $this->pedir('GET', '/cotizaciones/opciones')->assertJsonPath('data.condiciones', 'Pago a 30 días.')->assertJsonPath('data.faltan_datos', false);

        // La emitida conserva su logo aunque después se quite.
        $id = $this->cotizar()->json('data.id');
        $con = strlen($this->pedir('GET', "/cotizaciones/{$id}/pdf")->getContent());
        $this->pedir('POST', '/datos-documento', ['quitar_logo' => true])->assertOk();
        $this->pedir('GET', '/datos-documento')->assertJsonPath('data.logo', null)->assertJsonPath('data.direccion', null);
        $this->assertEqualsWithDelta($con, strlen($this->pedir('GET', "/cotizaciones/{$id}/pdf")->getContent()), 50);
        $this->assertCount(1, Storage::allFiles());
    }

    #[Test]
    public function lo_registrado_se_entiende_en_auditoria(): void
    {
        $this->precios();
        $id = $this->cotizar(['precio_centimos' => 300000, 'recargos' => [], 'total_centimos' => 354000, 'motivo_bajo_costo' => 'Cliente nuevo'])->json('data.id');
        $this->correo($id);
        $this->pedir('POST', "/cotizaciones/{$id}/rechazo", ['motivo' => 'ELIGIO_A_OTRO'])->assertOk();
        $this->pedir('POST', '/datos-documento', ['telefono' => '999'])->assertOk();
        $filas = $this->pedir('GET', '/auditoria?grupo=COTIZACIONES')->assertOk()->assertJsonPath('meta.total', 4)->collect('data');
        $this->assertSame(['Cotización COT-0001', 'Datos del documento'], $filas->pluck('sobre')->unique()->sort()->values()->all());
        $escrito = $filas->pluck('despues')->implode(' | ');
        foreach (['Total con IGV: S/ 3,540.00', 'Cliente: Minera Sur SAC', 'Válida hasta: 09/04/2027', 'Menor al costo porque: Cliente nuevo', 'Para: compras@minera.test', 'Motivo: eligió a otro', 'Teléfono: 999'] as $dato) {
            $this->assertStringContainsString($dato, $escrito);
        }
        $this->assertStringNotContainsString('Otro dato', $escrito);
        $this->pedir('GET', '/auditoria?buscar=cot-0001')->assertJsonPath('meta.total', 3);
        $this->assertSame('Emitió una cotización', Accion::nombre('EMITIO_COTIZACION'));
    }

    #[Test]
    public function el_correo_responde_a_quien_lo_envio_si_quien_cotizo_ya_no_esta(): void
    {
        $this->precios();
        $olga = $this->persona('OPERACIONES', 'Olga');
        $this->como($olga);
        $id = $this->cotizar()->json('data.id');
        $this->contexto()->durante($this->tenant, fn () => Usuario::find($olga->id)->forceFill(['estado' => 'SUSPENDIDO'])->save());
        $this->como($this->admin);
        $this->correo($id)->assertStatus(202);
        Mail::assertSent(CotizacionParaCliente::class, fn (CotizacionParaCliente $c) => $c->hasReplyTo($this->admin->email) && ! $c->hasReplyTo($olga->email));
    }
}
