<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Acceso\Infraestructura\Modelos\UsuarioPermiso;
use App\Modulos\Auditoria\Dominio\Accion;
use App\Modulos\Viajes\Infraestructura\Modelos\AsignacionDeViaje;
use App\Modulos\Viajes\Infraestructura\Modelos\Incidencia;
use App\Modulos\Viajes\Infraestructura\Modelos\Tramo;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CasoConBase;
use Tests\ConEmpresas;
use Tests\ConViajes;

/** Desde que la unidad sale: pasos, incidencias, cambio de conductor y anulación (docs 05, 07, 12, 31 y 49). */
class SeguimientoDeViajeTest extends CasoConBase
{
    use ConEmpresas, ConViajes;

    /** Del 11/03 05:00 al 13/03 18:00. */
    private function programado(array $cambios = []): string
    {
        return $this->programar($cambios)->assertCreated()->json('data.id');
    }

    private function el(string $momento): static
    {
        $this->travelTo(now()->parse($momento, 'America/Lima'));

        return $this;
    }

    private function paso(string $id, string $tipo, string $fecha, array $mas = []): TestResponse
    {
        return $this->pedir('PUT', "/viajes/{$id}/pasos/{$tipo}", $mas + ['fecha' => $fecha] + ($tipo === 'SALIDA' ? ['guia_numero' => 'V001-123'] : []));
    }

    /** Una orden que salió el 11/03 a las 05:00. Queda a las 09:00 del 11/03. */
    private function enRuta(array $cambios = [], array $salida = []): string
    {
        $id = $this->precios()->programado($cambios);
        $this->el('2027-03-11 09:00')->como($this->admin);
        $this->paso($id, 'SALIDA', '2027-03-11T05:00', $salida)->assertOk();

        return $id;
    }

    private function incidencia(string $viaje, array $cambios = []): TestResponse
    {
        return $this->pedir('POST', "/viajes/{$viaje}/incidencias", $cambios + ['tipo' => 'AVERIA', 'fecha' => '2027-03-11T07:00', 'ubicacion' => 'Km 145', 'descripcion' => 'Falla de alternador', 'detuvo' => true]);
    }

    private function estado(string $id): string
    {
        return $this->pedir('GET', "/viajes/{$id}")->json('data.estado');
    }

    private function relevo(array $cambios = []): array
    {
        return $cambios + ['conductor_id' => $this->conductor(null, 'Pedro'), 'fecha' => '2027-03-11T08:00', 'ubicacion' => 'Nazca', 'motivo' => 'Se enfermó', 'responsable' => 'FUERZA_MAYOR'];
    }

    #[Test]
    public function una_orden_recorre_todos_sus_pasos_hasta_descargar(): void
    {
        $id = $this->precios()->programado();
        $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertOk()->assertJsonCount(5, 'data.pasos')->assertJsonPath('data.pasos.0.hecho', null)->assertJsonPath('data.puede.salir', true)->assertJsonPath('data.puede.registrar_pasos', false);
        $this->el('2027-03-12 20:00')->como($this->admin);

        $this->paso($id, 'CARGADO', '2027-03-11T09:00')->assertStatus(409);
        $this->paso($id, 'SALIDA', '2027-03-11T05:10', ['guia_numero' => 'v001-123', 'odometro' => 412350, 'ubicacion' => 'Base Ate'])->assertOk();
        $this->assertSame('EN_RUTA', $this->estado($id));
        // «Llegada a la carga» se puede completar después.
        $this->paso($id, 'CARGADO', '2027-03-11T09:00')->assertOk();
        $this->paso($id, 'LLEGADA_CARGA', '2027-03-11T09:30')->assertUnprocessable()->assertJsonPath('error.campo', 'fecha');
        $this->paso($id, 'LLEGADA_CARGA', '2027-03-11T07:00')->assertOk();
        $this->paso($id, 'DESCARGADO', '2027-03-11T08:00', ['odometro' => 413350])->assertUnprocessable()->assertJsonPath('error.campo', 'fecha');
        $this->paso($id, 'DESCARGADO', '2027-03-12T21:00', ['odometro' => 413350])->assertUnprocessable()->assertJsonPath('error.campo', 'fecha'); // Todavía no llega.
        $this->paso($id, 'DESCARGADO', '2027-03-12T19:00', ['odometro' => 413350])->assertOk();

        $this->assertSame('DESCARGADO', $this->estado($id));
        $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertJsonPath('data.guia.numero', 'V001-123')->assertJsonPath('data.pasos.0.hecho.odometro', 412350)->assertJsonPath('data.pasos.4.hecho.odometro', 413350)
            ->assertJsonPath('data.kilometros', [['vacio' => false, 'km' => 1000, 'confiable' => true]])->assertJsonPath('data.avisos', [])->assertJsonPath('data.puede.cambiar_termino', false)->assertJsonPath('data.puede.anular', false);
        $this->pedir('GET', '/viajes')->assertJsonPath('data.0.guia', 'V001-123');
        $this->pedir('PUT', "/viajes/{$id}", $this->datos())->assertStatus(409);
        $this->paso($id, 'REGRESO', '2027-03-12T19:30')->assertStatus(409); // No incluye el regreso.
        $this->pedir('PUT', "/viajes/{$id}/pasos/OTRO", ['fecha' => '2027-03-12T19:30'])->assertNotFound();
    }

    #[Test]
    public function no_sale_sin_guia_ni_motivo_y_la_excepcion_necesita_permiso(): void
    {
        $id = $this->precios()->programado();
        $this->el('2027-03-11 09:00')->como($this->admin);
        $f = '2027-03-11T05:00';
        $this->paso($id, 'SALIDA', $f, ['guia_numero' => null])->assertUnprocessable()->assertJsonPath('error.campo', 'guia_numero');
        $this->paso($id, 'SALIDA', $f, ['guia_excepcion' => 'x'])->assertUnprocessable(); // Las dos a la vez.
        foreach (['123', 'V001', 'V001-123456789', 'V01-1', '<b>-1'] as $mala) {
            $this->paso($id, 'SALIDA', $f, ['guia_numero' => $mala])->assertUnprocessable()->assertJsonPath('error.campo', 'guia_numero');
        }

        $olga = $this->persona('OPERACIONES', 'Olga');
        $this->en(null, fn () => UsuarioPermiso::create(['usuario_id' => $olga->id, 'permiso' => 'EMITIR_GRE', 'permitido' => false]));
        $this->como($olga);
        $sinGuia = ['guia_numero' => null, 'guia_excepcion' => 'Traslado entre locales propios'];
        $this->paso($id, 'SALIDA', $f, $sinGuia)->assertForbidden();
        $this->como($this->admin);
        $this->paso($id, 'SALIDA', $f, $sinGuia)->assertOk();
        $this->assertStringContainsString('Traslado entre locales propios', $this->pedir('GET', "/viajes/{$id}/seguimiento")->json('data.avisos.0'));
        $this->pedir('GET', '/viajes')->assertJsonPath('data.0.guia', 'Sin guía');

        // Corregir la hora conserva el motivo sin pedir ese permiso; cambiarlo sí.
        $this->como($olga);
        $this->paso($id, 'SALIDA', '2027-03-11T05:30', $sinGuia)->assertOk();
        $this->paso($id, 'SALIDA', '2027-03-11T05:30', ['guia_excepcion' => 'Otro'] + $sinGuia)->assertForbidden();
        $this->paso($id, 'SALIDA', '2027-03-11T05:30')->assertOk(); // Ya llegó la guía.
        $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertJsonPath('data.guia', ['numero' => 'V001-123', 'excepcion' => null, 'emitida' => null]);
    }

    #[Test]
    public function al_salir_se_vuelve_a_revisar_licencia_y_si_la_unidad_volvio(): void
    {
        $id = $this->precios()->programado();
        $segundo = $this->programado(['salida' => '2027-03-14T05:00', 'fin' => '2027-03-16T18:00']);
        $this->en(null, fn () => DB::table('documento_adjunto')->where('tipo', 'LICENCIA')->update(['fecha_vencimiento' => '2027-03-12']));
        $this->el('2027-03-11 09:00')->como($this->admin);
        $this->assertStringContainsString('licencia vence el 12/03/2027', $this->paso($id, 'SALIDA', '2027-03-11T05:00')->assertUnprocessable()->assertJsonPath('error.campo', 'conductor_id')->json('error.mensaje'));
        $this->assertSame('PROGRAMADO', $this->estado($id));
        $this->en(null, fn () => DB::table('documento_adjunto')->where('tipo', 'LICENCIA')->update(['fecha_vencimiento' => '2028-01-01']));
        $this->paso($id, 'SALIDA', '2027-03-11T05:00')->assertOk();

        // El primero se demoró y no ha descargado: el segundo no puede salir con la misma unidad.
        $this->el('2027-03-14 06:00')->como($this->admin);
        $this->assertStringContainsString('en la orden 1', $this->paso($segundo, 'SALIDA', '2027-03-14T05:00')->assertUnprocessable()->json('error.mensaje'));
        $this->assertStringContainsString('sigue sin terminar', $this->pedir('GET', "/viajes/{$id}/seguimiento")->json('data.avisos.0'));
        $this->paso($id, 'DESCARGADO', '2027-03-14T04:00')->assertOk();
        $this->paso($segundo, 'SALIDA', '2027-03-14T05:00')->assertOk();
    }

    #[Test]
    public function la_unidad_se_ocupa_y_se_libera_con_las_horas_reales(): void
    {
        $id = $this->enRuta();
        $a = fn () => $this->en(null, fn () => AsignacionDeViaje::where('viaje_id', $id)->get()->map(fn ($a) => [$a->desde->setTimezone('America/Lima')->format('d H:i'), $a->hasta->setTimezone('America/Lima')->format('d H:i')])->all());
        $this->paso($id, 'SALIDA', '2027-03-11T04:00')->assertOk();
        $this->assertSame([['11 04:00', '13 18:00']], $a());
        $this->el('2027-03-12 20:00')->como($this->admin);
        $this->paso($id, 'DESCARGADO', '2027-03-12T10:00')->assertOk();
        $this->assertSame([['11 04:00', '12 10:00']], $a());
        // Ya se puede programar otra para el mismo día.
        $this->programado(['salida' => '2027-03-13T05:00', 'fin' => '2027-03-14T18:00']);
        // Corregir la descarga chocaría con esa otra solo si la pisa.
        $this->paso($id, 'DESCARGADO', '2027-03-12T19:00')->assertOk();
        $this->assertSame('12 19:00', $a()[0][1]);
    }

    #[Test]
    public function salir_antes_de_lo_previsto_no_pisa_otro_viaje(): void
    {
        $this->precios()->programado(['salida' => '2027-03-10T13:00', 'fin' => '2027-03-11T04:00']);
        $id = $this->programado();
        $this->el('2027-03-11 09:00')->como($this->admin);
        $this->assertStringContainsString('en la orden 1', $this->paso($id, 'SALIDA', '2027-03-11T03:00')->assertUnprocessable()->json('error.mensaje'));
        $this->paso($id, 'SALIDA', '2027-03-11T04:00')->assertOk();
        // Corregida hacia atrás tampoco: lo impide la base.
        $this->paso($id, 'SALIDA', '2027-03-11T03:00')->assertStatus(409)->assertJsonPath('error.codigo', 'YA_OCUPADO');
        $this->assertStringContainsString('T09:00', $this->pedir('GET', "/viajes/{$id}/seguimiento")->json('data.pasos.0.hecho.fecha'));
    }

    #[Test]
    public function el_regreso_vacio_es_otro_tramo_y_recien_ahi_queda_libre(): void
    {
        $id = $this->enRuta(['vuelve_vacio' => true], ['odometro' => 1000]);
        $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertJsonCount(6, 'data.pasos');
        $this->el('2027-03-13 12:00')->como($this->admin);
        $this->paso($id, 'REGRESO', '2027-03-13T11:00')->assertStatus(409);
        $this->paso($id, 'DESCARGADO', '2027-03-12T10:00', ['odometro' => 2010])->assertOk();
        $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertJsonPath('data.puede.cambiar_termino', true);
        $this->paso($id, 'REGRESO', '2027-03-13T11:00', ['odometro' => 2010])->assertUnprocessable()->assertJsonPath('error.codigo', 'ODOMETRO_IMPOSIBLE');
        $this->paso($id, 'REGRESO', '2027-03-13T11:00', ['odometro' => 3050])->assertOk();
        $this->en(null, function (): void {
            $this->assertSame([['CARGADO', 1000, 2010, 'VALIDADO_ODOMETRO'], ['VACIO', 2010, 3050, 'VALIDADO_ODOMETRO']], Tramo::orderBy('orden')->get()->map(fn (Tramo $t) => [$t->estado_carga, $t->odometro_inicial, $t->odometro_final, $t->nivel_confianza])->all());
            $this->assertSame('13 11:00', AsignacionDeViaje::first()->hasta->setTimezone('America/Lima')->format('d H:i'));
        });
        $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertJsonPath('data.puede.cambiar_termino', false)->assertJsonPath('data.kilometros.1', ['vacio' => true, 'km' => 1040, 'confiable' => true]);
    }

    #[Test]
    public function el_odometro_imposible_se_rechaza_y_el_dudoso_solo_avisa(): void
    {
        $id = $this->enRuta([], ['odometro' => 412350]);
        $this->el('2027-03-12 20:00')->como($this->admin);
        $this->assertStringContainsString('412,350', $this->paso($id, 'DESCARGADO', '2027-03-12T10:00', ['odometro' => 41335])->assertUnprocessable()->assertJsonPath('error.campo', 'odometro')->json('error.mensaje'));
        $this->assertSame('EN_RUTA', $this->estado($id));
        $this->paso($id, 'DESCARGADO', '2027-03-12T10:00', ['odometro' => 415000])->assertOk();
        $this->assertStringContainsString('2,650 km', $this->pedir('GET', "/viajes/{$id}/seguimiento")->json('data.avisos.0'));
        // Corregido, vuelve a contar.
        $this->paso($id, 'DESCARGADO', '2027-03-12T10:00', ['odometro' => 413350])->assertOk();
        $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertJsonPath('data.avisos', [])->assertJsonPath('data.kilometros.0.confiable', true);

        // El siguiente empieza con otra lectura: se avisa.
        $otro = $this->programado(['salida' => '2027-03-13T05:00', 'fin' => '2027-03-15T18:00']);
        $this->el('2027-03-13 06:00')->como($this->admin);
        $this->paso($otro, 'SALIDA', '2027-03-13T05:00', ['odometro' => 413500])->assertOk();
        $this->assertStringContainsString('413,350', $this->pedir('GET', "/viajes/{$otro}/seguimiento")->json('data.avisos.0'));
    }

    #[Test]
    public function una_incidencia_detiene_el_viaje_hasta_que_retoma(): void
    {
        $id = $this->precios()->programado();
        $this->incidencia($id)->assertStatus(409);
        $this->el('2027-03-11 09:00')->como($this->admin);
        $this->paso($id, 'SALIDA', '2027-03-11T05:00')->assertOk();
        $this->incidencia($id, ['fecha' => '2027-03-11T04:00'])->assertUnprocessable()->assertJsonPath('error.campo', 'fecha');
        $this->incidencia($id, ['tipo' => 'CAMBIO_CONDUCTOR'])->assertUnprocessable()->assertJsonPath('error.campo', 'tipo');
        $this->incidencia($id, ['descripcion' => ''])->assertUnprocessable()->assertJsonPath('error.campo', 'descripcion');
        $i = $this->incidencia($id)->assertCreated()->assertJsonPath('data.numero', 'INC-0001')->json('data.id');
        $this->assertSame('INCIDENCIA', $this->estado($id));
        $this->paso($id, 'DESCARGADO', '2027-03-11T08:30')->assertStatus(409);
        $this->pedir('POST', "/incidencias/{$i}/cierre", ['responsable' => 'EMPRESA', 'costo_centimos' => 0])->assertStatus(409);

        // Con otra detenida a la vez, no basta con resolver una.
        $j = $this->incidencia($id, ['tipo' => 'BLOQUEO_VIA', 'fecha' => '2027-03-11T07:30'])->json('data.id');
        $this->pedir('POST', "/incidencias/{$i}/retorno", ['fecha' => '2027-03-11T06:00'])->assertUnprocessable()->assertJsonPath('error.campo', 'fecha');
        $this->pedir('POST', "/incidencias/{$i}/retorno", ['fecha' => '2027-03-11T08:30'])->assertOk();
        $this->pedir('POST', "/incidencias/{$i}/retorno", ['fecha' => '2027-03-11T08:40'])->assertStatus(409);
        $this->assertSame('INCIDENCIA', $this->estado($id));
        $this->pedir('POST', "/incidencias/{$j}/anulacion", ['motivo' => 'Se registró dos veces'])->assertOk();
        $this->assertSame('EN_RUTA', $this->estado($id));

        $this->pedir('POST', "/incidencias/{$i}/cierre", ['responsable' => 'EMPRESA', 'costo_centimos' => 184000])->assertOk();
        $this->pedir('POST', "/incidencias/{$i}/anulacion", ['motivo' => 'x'])->assertStatus(409);
        $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertJsonPath('data.incidencias.1.minutos_detenido', 90)->assertJsonPath('data.incidencias.1.costo', 184000)->assertJsonPath('data.incidencias.1.responsable', 'La empresa')->assertJsonPath('data.incidencias.0.estado', 'ANULADA');
        $this->paso($id, 'DESCARGADO', '2027-03-11T08:00')->assertUnprocessable()->assertJsonPath('error.campo', 'fecha'); // Antes de retomar.

        // Lo que no detuvo el viaje no cambia su estado, y el número sigue.
        $this->incidencia($id, ['detuvo' => false, 'retomo' => '2027-03-11T08:00'])->assertUnprocessable()->assertJsonPath('error.campo', 'retomo');
        $this->incidencia($id, ['tipo' => 'RECHAZO_CARGA', 'detuvo' => false])->assertCreated()->assertJsonPath('data.numero', 'INC-0003');
        $this->assertSame('EN_RUTA', $this->estado($id));
    }

    #[Test]
    #[TestWith(['ACCIDENTE'])]
    #[TestWith(['ROBO'])]
    public function un_accidente_o_robo_no_se_cierra_sin_foto(string $tipo): void
    {
        Storage::fake();
        $id = $this->enRuta();
        $i = $this->incidencia($id, ['tipo' => $tipo, 'detuvo' => false])->json('data.id');
        $cerrar = fn () => $this->pedir('POST', "/incidencias/{$i}/cierre", ['responsable' => 'TERCERO', 'costo_centimos' => 498000]);
        $subir = fn (string $que, UploadedFile $f) => $this->pedir('POST', "/incidencias/{$i}/evidencias", ['tipo' => $que, 'archivo' => $f]);
        $pdf = fn () => UploadedFile::fake()->createWithContent('denuncia.pdf', "%PDF-1.4\n%%EOF");
        $cerrar()->assertUnprocessable()->assertJsonPath('error.codigo', 'FALTA_EVIDENCIA');
        $subir('FOTO', $pdf())->assertUnprocessable()->assertJsonPath('error.campo', 'archivo');
        $subir('FOTO', UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo 1;'))->assertUnprocessable()->assertJsonPath('error.campo', 'archivo');
        $subir('OTRO', $pdf())->assertUnprocessable()->assertJsonPath('error.campo', 'tipo');
        $this->assertSame([], Storage::disk()->allFiles());
        $subir('DENUNCIA', $pdf())->assertCreated();
        $cerrar()->assertUnprocessable();
        $foto = $subir('FOTO', UploadedFile::fake()->image('choque.jpg', 800, 600))->assertCreated()->json('data.id');
        $cerrar()->assertOk();

        $this->assertStringContainsString("{$this->tenant}/", $this->en(null, fn () => DB::table('incidencia_evidencia')->where('id', $foto)->value('ruta_s3')));
        $this->pedir('GET', "/incidencias/{$i}/evidencias/{$foto}/enlace")->assertOk()->assertJsonStructure(['data' => ['url']]);
        $this->assertSame(1, $this->en(null, fn () => DB::table('log_auditoria')->where('accion', 'ABRIO_EVIDENCIA')->count()));
    }

    #[Test]
    public function el_cambio_de_conductor_deja_las_dos_asignaciones_y_avisa_de_la_guia(): void
    {
        $id = $this->enRuta();
        $cambiar = fn (array $c = []) => $this->pedir('POST', "/viajes/{$id}/cambio-de-conductor", $this->relevo($c));
        $cambiar(['conductor_id' => $this->conductor()])->assertUnprocessable()->assertJsonPath('error.campo', 'conductor_id');
        $cambiar(['conductor_id' => $this->conductor(null, 'Vencido', '2027-03-01')])->assertUnprocessable()->assertJsonPath('error.campo', 'conductor_id');
        $cambiar(['conductor_id' => $this->conductor(null, 'Liviano', '2028-01-01', '2028-01-01', 'A-IIb')])->assertUnprocessable()->assertJsonPath('error.campo', 'conductor_id');
        $cambiar(['fecha' => '2027-03-11T05:00'])->assertUnprocessable()->assertJsonPath('error.campo', 'fecha');
        $cambiar(['fecha' => '2027-03-11T10:00'])->assertUnprocessable()->assertJsonPath('error.campo', 'fecha');
        $cambiar(['motivo' => ''])->assertUnprocessable()->assertJsonPath('error.campo', 'motivo');

        $relevos = collect($this->pedir('GET', "/viajes/{$id}/relevos")->assertOk()->assertJsonCount(3, 'data')->json('data'))->pluck('motivo', 'nombre');
        $this->assertNull($relevos['Pedro Paredes']);
        $this->assertStringContainsString('venció', $relevos['Vencido Paredes']);
        $this->assertStringContainsString('no alcanza', $relevos['Liviano Paredes']);

        $cambiar()->assertOk();
        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.conductor', 'Pedro Paredes')->assertJsonPath('data.estado', 'EN_RUTA');
        $s = $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertJsonCount(2, 'data.conductores')->assertJsonPath('data.incidencias.0.nombre', 'Cambio de conductor')->assertJsonPath('data.incidencias.0.estado', 'CERRADA')->assertJsonPath('data.incidencias.0.conductor', 'Luis Paredes');
        $this->assertStringContainsString('guía de remisión por evento', $s->json('data.avisos.0'));

        // El primero queda libre desde el cambio y el segundo, ocupado.
        $otra = ['salida' => '2027-03-12T05:00', 'fin' => '2027-03-13T05:00'] + $this->otra();
        $this->programar(['conductor_id' => $this->conductor(null, 'Pedro')] + $otra)->assertUnprocessable()->assertJsonPath('error.campo', 'conductor_id');
        $this->programar(['conductor_id' => $this->conductor()] + $otra)->assertCreated();

        // La avería de antes del cambio fue con quien iba entonces.
        $this->incidencia($id, ['fecha' => '2027-03-11T06:00', 'detuvo' => false])->assertCreated();
        $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertJsonPath('data.incidencias.1.conductor', 'Luis Paredes');
        $this->paso($id, 'SALIDA', '2027-03-11T08:30')->assertUnprocessable();
        $this->paso($id, 'DESCARGADO', '2027-03-11T07:30')->assertUnprocessable();
    }

    #[Test]
    public function no_se_releva_con_quien_ya_tiene_viaje(): void
    {
        $id = $this->precios()->programado();
        $this->programado($this->otra());
        $this->el('2027-03-11 09:00')->como($this->admin);
        $this->pedir('POST', "/viajes/{$id}/cambio-de-conductor", $this->relevo())->assertStatus(409); // Todavía no sale.
        $this->paso($id, 'SALIDA', '2027-03-11T05:00')->assertOk();
        $this->assertStringContainsString('orden 2', $this->pedir('POST', "/viajes/{$id}/cambio-de-conductor", $this->relevo())->assertUnprocessable()->json('error.mensaje'));
    }

    #[Test]
    public function la_hora_de_termino_se_alarga_si_no_pisa_otra_orden(): void
    {
        $id = $this->precios()->programado();
        $termino = fn (string $fin) => $this->pedir('PUT', "/viajes/{$id}/termino", ['fin' => $fin]);
        $termino('2027-03-14T05:00')->assertStatus(409); // Antes de salir se usa «Editar».
        $this->programado(['salida' => '2027-03-15T05:00', 'fin' => '2027-03-16T05:00']);
        $this->el('2027-03-11 09:00')->como($this->admin);
        $this->paso($id, 'SALIDA', '2027-03-11T05:00')->assertOk();
        $termino('2027-03-11T08:00')->assertUnprocessable()->assertJsonPath('error.campo', 'fin');
        $this->assertStringContainsString('en la orden 2', $termino('2027-03-15T06:00')->assertStatus(409)->json('error.mensaje'));
        $termino('2027-03-14T20:00')->assertOk();
        $this->assertStringContainsString('2027-03-15T01:00', $this->pedir('GET', "/viajes/{$id}")->json('data.fin'));
        $this->programar(['salida' => '2027-03-14T19:00', 'fin' => '2027-03-15T04:00'])->assertUnprocessable()->assertJsonPath('error.campo', 'vehiculo_id');
    }

    #[Test]
    public function anular_libera_todo_y_conserva_el_numero(): void
    {
        $solicitud = $this->precios()->solicitar()->json('data.id');
        $id = $this->programado(['solicitud_id' => $solicitud]);
        $anular = fn (string $id, string $motivo = 'El cliente canceló') => $this->pedir('POST', "/viajes/{$id}/anulacion", ['motivo' => $motivo]);
        $anular($id, '')->assertUnprocessable()->assertJsonPath('error.campo', 'motivo');
        $anular($id)->assertOk();
        $anular($id)->assertStatus(409);
        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.estado', 'ANULADO')->assertJsonPath('data.numero', 1)->assertJsonPath('data.guia', null);
        $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertJsonPath('data.anulacion.motivo', 'El cliente canceló')->assertJsonPath('data.anulacion.autor', 'Mariela Rojas');
        $this->pedir('GET', "/solicitudes-flete/{$solicitud}")->assertJsonPath('data.estado', 'PENDIENTE');
        // Las mismas fechas, unidad y conductor vuelven a servir; el número no se repite.
        $nuevo = $this->programar(['solicitud_id' => $solicitud])->assertCreated()->assertJsonPath('data.numero', 2)->json('data.id');
        $this->el('2027-03-11 09:00')->como($this->admin);
        $this->paso($id, 'SALIDA', '2027-03-11T05:00')->assertStatus(409);
        $this->paso($nuevo, 'SALIDA', '2027-03-11T05:00')->assertOk();
        $anular($nuevo)->assertStatus(409);
        $this->assertSame(2, $this->en(null, fn () => Viaje::count()));
    }

    #[Test]
    public function solo_registra_quien_programa_y_cada_quien_en_lo_suyo(): void
    {
        Storage::fake();
        $id = $this->enRuta();
        $i = $this->incidencia($id)->json('data.id');
        $foto = $this->pedir('POST', "/incidencias/{$i}/evidencias", ['tipo' => 'FOTO', 'archivo' => UploadedFile::fake()->image('a.jpg', 50, 50)])->json('data.id');
        $mirar = [['GET', "/viajes/{$id}/seguimiento"], ['GET', "/incidencias/{$i}/evidencias/{$foto}/enlace"]];
        $cambiar = [['PUT', "/viajes/{$id}/pasos/CARGADO", ['fecha' => '2027-03-11T08:00']], ['GET', "/viajes/{$id}/relevos"], ['POST', "/viajes/{$id}/cambio-de-conductor", $this->relevo()], ['PUT', "/viajes/{$id}/termino", ['fin' => '2027-03-14T05:00']], ['POST', "/viajes/{$id}/anulacion", ['motivo' => 'x']],
            ['POST', "/viajes/{$id}/incidencias", ['tipo' => 'DEMORA', 'fecha' => '2027-03-11T07:00', 'descripcion' => 'x', 'detuvo' => false]], ['POST', "/incidencias/{$i}/retorno", ['fecha' => '2027-03-11T08:00']], ['POST', "/incidencias/{$i}/cierre", ['responsable' => 'EMPRESA', 'costo_centimos' => 0]], ['POST', "/incidencias/{$i}/anulacion", ['motivo' => 'x']],
            ['POST', "/incidencias/{$i}/evidencias", ['tipo' => 'ACTA', 'archivo' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF")]]];
        $espera = function (string $quien, int $alMirar, int $alCambiar) use ($mirar, $cambiar): void {
            foreach ([[$mirar, $alMirar], [$cambiar, $alCambiar]] as [$pedidos, $estado]) {
                foreach ($pedidos as $p) {
                    $this->assertSame($estado, $this->pedir(...$p)->getStatusCode(), "{$quien} {$p[0]} {$p[1]}");
                }
            }
        };
        $this->como($this->persona('TALLER', 'Tito'));
        $espera('Taller', 403, 403);
        $this->como($this->persona('CONTABILIDAD', 'Carla'));
        $espera('Contabilidad', 200, 403);
        $this->como($this->persona('OPERACIONES', 'Olga', [$this->sucursal('Puno')]));
        $espera('Otra sucursal', 404, 404);
        $this->como($this->empresa()[1]);
        $espera('Otra empresa', 404, 404);
        $this->assertCount(1, Storage::disk()->allFiles());
        $this->assertSame(1, $this->en(null, fn () => Incidencia::count()));
        $this->assertSame([], $this->en($this->empresa()[0], fn () => DB::table('incidencia')->get()->all()));
        foreach (['viaje_hito', 'viaje_tramo', 'incidencia_evidencia'] as $tabla) {
            $this->assertSame(0, $this->en($this->empresa()[0], fn () => DB::table($tabla)->count()), $tabla);
            $this->assertGreaterThan(0, $this->en(null, fn () => DB::table($tabla)->count()), $tabla);
        }

        // Ni eligiendo a un conductor de otra empresa.
        [$otra] = $this->empresa();
        $this->como($this->admin);
        $this->pedir('POST', "/viajes/{$id}/cambio-de-conductor", $this->relevo(['conductor_id' => $this->conductor($otra, 'Ajeno')]))->assertUnprocessable()->assertJsonPath('error.campo', 'conductor_id');
    }

    #[Test]
    public function el_historial_cuenta_todo_en_palabras(): void
    {
        $id = $this->enRuta();
        $this->paso($id, 'SALIDA', '2027-03-11T05:20', ['odometro' => 5000])->assertOk();
        $this->paso($id, 'SALIDA', '2027-03-11T05:20', ['odometro' => 5000])->assertOk(); // Sin cambios no se anota.
        $i = $this->incidencia($id)->json('data.id');
        $this->pedir('POST', "/incidencias/{$i}/retorno", ['fecha' => '2027-03-11T08:30'])->assertOk();
        $this->pedir('POST', "/incidencias/{$i}/cierre", ['responsable' => 'CLIENTE', 'costo_centimos' => 12050])->assertOk();
        $this->pedir('POST', "/viajes/{$id}/cambio-de-conductor", $this->relevo(['fecha' => '2027-03-11T08:45']))->assertOk();
        $h = collect($this->pedir('GET', "/viajes/{$id}/seguimiento")->json('data.historial'));
        $this->assertSame(['Falta una guía por evento', 'Cambió de conductor', 'Cerró una incidencia', 'Registró que retomó el viaje', 'Registró una incidencia', 'Modificó', 'Registró un paso del viaje', 'Programó una orden'], $h->pluck('accion')->all());
        $this->assertStringContainsString('Costo: S/ 120.50', $h[2]['despues']);
        $this->assertStringContainsString('Por causa de: El cliente', $h[2]['despues']);
        $this->assertStringContainsString('Odómetro: 5,000 km', $h[5]['despues']);
        $this->assertStringNotContainsString('Otro dato', $h->pluck('despues')->join(' ').$h->pluck('antes')->join(' '));
        $this->assertStringNotContainsString('Nombre:', $h->pluck('despues')->join(' '));
        foreach ($this->en(null, fn () => DB::table('log_auditoria')->pluck('accion')->unique()) as $accion) {
            $this->assertTrue(Accion::conocida($accion), $accion);
        }
    }
}
