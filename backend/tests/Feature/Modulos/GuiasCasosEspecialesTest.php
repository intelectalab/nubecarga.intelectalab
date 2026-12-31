<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Acceso\Dominio\Ruc;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\CasoConBase;
use Tests\ConEmpresas;
use Tests\ConViajes;

/** Documentos de la carga, guías por evento y bajas (tanda 3). */
final class GuiasCasosEspecialesTest extends CasoConBase
{
    use ConEmpresas, ConViajes {
        ConEmpresas::setUp as private prepararEmpresa;
    }

    protected function setUp(): void
    {
        $this->prepararEmpresa();
        Storage::fake();
    }

    private function orden(array $cambios = []): string
    {
        return $this->programar($cambios + ['destinatario' => 'CLIENTE', 'bultos' => 560])->assertCreated()->json('data.id');
    }

    private function sustentar(string $id, array $documentos = [['tipo' => '09', 'numero' => 'T001-77']], bool $sinGuia = false): TestResponse
    {
        return $this->pedir('PUT', "/viajes/{$id}/documentos-relacionados", ['documentos' => $documentos, 'remitente_sin_guia' => $sinGuia]);
    }

    private function emitir(string $id): TestResponse
    {
        $huella = $this->pedir('GET', "/viajes/{$id}/guia")->json('data.huella') ?? str_repeat('0', 64);
        $this->app['auth']->forgetGuards();

        return $this->json('POST', "/api/v1/viajes/{$id}/guia", ['huella' => $huella], ['Idempotency-Key' => (string) Str::uuid()]);
    }

    /** Un viaje en camino con su guía aceptada; son las 12:00 del día de la salida. */
    private function enCamino(): array
    {
        $this->precios();
        $id = $this->orden();
        $this->sustentar($id)->assertOk();
        $guia = $this->emitir($id)->assertCreated()->assertJsonPath('data.estado', 'ACEPTADA')->json('data');
        $this->travelTo(now()->parse('2027-03-11 12:00:00', 'America/Lima'));
        $this->como($this->admin);
        $this->pedir('PUT', "/viajes/{$id}/pasos/SALIDA", ['fecha' => '2027-03-11T05:00'])->assertOk();

        return [$id, $guia];
    }

    private function cambiarConductor(string $id, string $hora = '09:00'): TestResponse
    {
        return $this->pedir('POST', "/viajes/{$id}/cambio-de-conductor", ['conductor_id' => $this->conductor(null, 'Pedro'), 'fecha' => "2027-03-11T{$hora}", 'ubicacion' => 'Grifo km 230, Ica', 'motivo' => 'Se enfermó', 'responsable' => 'FUERZA_MAYOR']);
    }

    private function evento(string $id): array
    {
        return $this->pedir('GET', "/viajes/{$id}/guia")->assertOk()->json('data.eventos.0');
    }

    #[Test]
    public function sin_la_guia_del_remitente_no_se_emite_y_lo_anotado_queda_en_la_guia(): void
    {
        $this->precios();
        $id = $this->orden();
        $this->assertStringContainsString('guía del remitente', $this->pedir('GET', "/viajes/{$id}/guia")->json('data.faltan.0'));
        $this->emitir($id)->assertUnprocessable()->assertJsonPath('error.codigo', 'FALTAN_DATOS');

        $this->sustentar($id, [['tipo' => '09', 'numero' => 'T1-7']])->assertUnprocessable()->assertJsonPath('error.campo', 'documentos.0.numero');
        $this->sustentar($id, [['tipo' => '09', 'numero' => 'T001-7'], ['tipo' => '09', 'numero' => 't001-7']])->assertUnprocessable()->assertJsonPath('error.campo', 'documentos.1.numero');
        $this->sustentar($id, [['tipo' => '99', 'numero' => 'T001-7']])->assertUnprocessable();
        $this->sustentar($id, [['tipo' => '92', 'numero' => 'CITA-55']], true)->assertOk();
        $this->assertStringContainsString('comprobante', $this->pedir('GET', "/viajes/{$id}/guia")->json('data.faltan.0'));
        $this->sustentar($id, [['tipo' => '01', 'numero' => 'f001-88'], ['tipo' => '92', 'numero' => 'CITA-55']], true)->assertOk();
        $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertJsonPath('data.sustento.documentos.0', ['tipo' => '01', 'numero' => 'F001-88', 'nombre' => 'Factura'])->assertJsonPath('data.sustento.remitente_sin_guia', true);
        $this->emitir($id)->assertCreated();
        $this->pedir('GET', "/viajes/{$id}/guia")->assertJsonPath('data.contenido.documentos.0.numero', 'F001-88')->assertJsonPath('data.contenido.pagador', null);
        $this->sustentar($id)->assertConflict()->assertJsonPath('error.codigo', 'TIENE_GUIA');
    }

    #[Test]
    public function el_registro_del_mtc_las_habilitaciones_y_quien_paga_salen_en_la_guia(): void
    {
        $this->precios();
        $id = $this->orden(['remitente' => 'OTRO', 'remitente_tipo_documento' => 'RUC', 'remitente_numero_documento' => '2049876543'.Ruc::digito('2049876543'), 'remitente_nombre' => 'Agro Pisco SAC']);
        $this->sustentar($id)->assertOk();
        $this->pedir('GET', "/viajes/{$id}/guia")->assertJsonCount(2, 'data.avisos');
        $this->pedir('PUT', '/guias/registro-mtc', ['registro_mtc' => 'x y'])->assertUnprocessable();
        $this->pedir('PUT', '/guias/registro-mtc', ['registro_mtc' => ' 15m 12345cnG '])->assertOk();
        $this->en(null, fn () => $this->documento('vehiculo', $this->tracto(), 'HABILITACION', '2028-01-01'));
        $this->en(null, fn () => $this->documento('remolque', $this->carreta(), 'HABILITACION', '2028-01-01'));
        $this->pedir('GET', "/viajes/{$id}/guia")->assertJsonPath('data.avisos', [])->assertJsonPath('data.contenido.transportista.registro_mtc', '15M12345CNG')
            ->assertJsonPath('data.contenido.vehiculo.habilitacion', '1')->assertJsonPath('data.contenido.vehiculo.habilitacion_carreta', '1')->assertJsonPath('data.contenido.pagador.nombre', 'Minera Sur SAC');
        $guia = $this->emitir($id)->assertCreated()->json('data.id');
        $this->pedir('GET', "/guias/{$guia}/archivos/pdf")->assertOk();
    }

    #[Test]
    public function cambiar_de_conductor_pide_la_guia_por_evento_hasta_anotar_su_numero(): void
    {
        [$id, $guia] = $this->enCamino();
        $this->cambiarConductor($id)->assertOk();
        $e = $this->evento($id);
        $this->assertSame(['CAMBIO_CONDUCTOR', 'BORRADOR', $guia['numero'], 'Grifo km 230, Ica', 'Pedro Paredes'], [$e['evento'], $e['estado'], $e['contenido']['guia'], $e['contenido']['reinicio'], $e['contenido']['conductor']['nombre']]);
        // La guía que ampara el viaje sigue siendo la misma.
        $this->pedir('GET', "/viajes/{$id}/guia")->assertJsonCount(1, 'data.guias')->assertJsonPath('data.contenido.conductor.nombre', 'Luis Paredes');
        $this->assertStringContainsString('por evento', $this->pedir('GET', "/viajes/{$id}/seguimiento")->json('data.avisos.0'));
        $this->pedir('GET', '/guias/resumen')->assertJsonPath('data.por_atender.total', 1)->assertJsonPath('data.por_atender.lista.0.motivo', 'Falta la guía por evento: cambio de conductor')->assertJsonPath('data.cifras.aceptadas', 1);
        $this->pedir('GET', '/guias?estado=BORRADOR')->assertJsonCount(1, 'data')->assertJsonPath('data.0.tipo', 'Por evento, cambio de conductor')->assertJsonPath('data.0.numero', null)->assertJsonPath('data.0.emitida', null);

        $anotar = fn (string $numero, string $fecha = '2027-03-11T09:30') => $this->pedir('PUT', "/guias/{$e['id']}/numero", ['numero' => $numero, 'fecha' => $fecha]);
        $anotar('133')->assertUnprocessable()->assertJsonPath('error.campo', 'numero');
        $anotar('EV01-0')->assertUnprocessable();
        $anotar('EV01-133', '2027-03-11T08:59')->assertUnprocessable()->assertJsonPath('error.campo', 'fecha');
        $anotar('EV01-133', '2027-03-11T13:00')->assertUnprocessable()->assertJsonPath('error.campo', 'fecha');
        $anotar('ev01-133')->assertOk();
        $this->pedir('GET', '/guias/resumen')->assertJsonPath('data.por_atender.total', 0)->assertJsonPath('data.cifras.aceptadas', 1);
        $this->assertSame([], array_filter($this->pedir('GET', "/viajes/{$id}/seguimiento")->json('data.avisos'), fn ($a) => str_contains($a, 'evento')));
        // Se corrige un número mal escrito, pero ya no se puede decir que no correspondía ni dar de baja la guía.
        $anotar('EV01-134')->assertOk();
        $this->pedir('POST', "/guias/{$e['id']}/no-corresponde", ['motivo' => 'x'])->assertConflict();
        $this->pedir('GET', "/viajes/{$id}/guia")->assertJsonPath('data.baja.causa', null);
        $this->pedir('POST', "/guias/{$guia['id']}/anulacion", ['motivo' => 'x', 'destinatario' => 'CLIENTE', 'destino_ubigeo' => '040103', 'destino_direccion' => 'A'])->assertConflict()->assertJsonPath('error.codigo', 'NO_SE_DA_DE_BAJA');
        // No tiene archivos: están en SUNAT.
        $this->pedir('GET', "/guias/{$e['id']}/archivos/pdf")->assertNotFound();
        $this->pedir('POST', "/guias/{$e['id']}/anulacion", ['motivo' => 'x'])->assertNotFound();
        $this->pedir('GET', '/guias/archivos')->assertOk();
        $this->pedir('GET', '/guias/exportacion')->assertOk();
        // El número que puso SUNAT no altera la cuenta de las guías del transportista.
        $otra = $this->orden(['conductor_id' => $this->conductor(null, 'Ana'), 'salida' => '2027-03-12T05:00', 'fin' => '2027-03-13T05:00'] + $this->otra());
        $this->sustentar($otra)->assertOk();
        $this->emitir($otra)->assertCreated()->assertJsonPath('data.numero', 'PRUE-2');
    }

    #[Test]
    public function otra_unidad_u_otra_llegada_se_registran_sin_cambiar_la_orden_y_pueden_no_corresponder(): void
    {
        [$id] = $this->enCamino();
        $registrar = fn (array $c) => $this->pedir('POST', "/viajes/{$id}/guias-por-evento", $c + ['fecha' => '2027-03-11T10:00', 'lugar' => 'Peaje de Nazca']);
        $registrar(['evento' => 'CAMBIO_CONDUCTOR'])->assertUnprocessable();
        $registrar(['evento' => 'CAMBIO_UNIDAD'])->assertUnprocessable()->assertJsonPath('error.campo', 'vehiculo_id');
        $registrar(['evento' => 'CAMBIO_UNIDAD', 'vehiculo_id' => $this->tracto(), 'remolque_id' => $this->carreta()])->assertUnprocessable()->assertJsonPath('error.codigo', 'MISMA_UNIDAD');
        $unidad = ['evento' => 'CAMBIO_UNIDAD', 'vehiculo_id' => $this->tracto(null, 'V9Z999'), 'remolque_id' => $this->carreta()];
        $registrar($unidad + ['fecha' => '2027-03-11T04:00'])->assertUnprocessable()->assertJsonPath('error.campo', 'fecha');
        $registrar($unidad)->assertCreated();
        $registrar($unidad)->assertConflict()->assertJsonPath('error.codigo', 'YA_REGISTRADO');
        $e = $this->evento($id);
        $this->assertSame('V9Z-999', $e['contenido']['vehiculo']['placa']);
        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.unidad', 'V2J-841');

        $registrar(['evento' => 'CAMBIO_LLEGADA', 'ubigeo' => '040101', 'direccion' => 'Almacén 2'])->assertCreated();
        $this->pedir('GET', '/guias/resumen')->assertJsonPath('data.por_atender.total', 2);
        $this->pedir('POST', "/guias/{$e['id']}/no-corresponde", [])->assertUnprocessable();
        $this->pedir('POST', "/guias/{$e['id']}/no-corresponde", ['motivo' => 'Fue por causa nuestra'])->assertOk();
        $this->pedir('PUT', "/guias/{$e['id']}/numero", ['numero' => 'EV01-1', 'fecha' => '2027-03-11T10:30'])->assertConflict();
        $this->pedir('GET', '/guias/resumen')->assertJsonPath('data.por_atender.total', 1);
    }

    #[Test]
    public function sin_guia_no_hay_nada_que_complementar(): void
    {
        $this->precios();
        $id = $this->orden();
        $evento = ['evento' => 'CAMBIO_LLEGADA', 'fecha' => '2027-03-10T10:00', 'lugar' => 'X', 'ubigeo' => '040101', 'direccion' => 'A'];
        $this->pedir('POST', "/viajes/{$id}/guias-por-evento", $evento)->assertConflict()->assertJsonPath('error.codigo', 'ESTADO_NO_PERMITE');
        $this->travelTo(now()->parse('2027-03-11 12:00:00', 'America/Lima'));
        $this->como($this->admin);
        $this->pedir('PUT', "/viajes/{$id}/pasos/SALIDA", ['fecha' => '2027-03-11T05:00', 'guia_excepcion' => 'Emergencia'])->assertOk();
        $this->pedir('POST', "/viajes/{$id}/guias-por-evento", $evento)->assertConflict()->assertJsonPath('error.codigo', 'SIN_GUIA');
        $this->cambiarConductor($id)->assertOk();
        $this->assertSame(0, $this->en(null, fn () => Guia::count()));
    }

    #[Test]
    public function la_baja_en_camino_cambia_quien_recibe_y_pide_otra_guia(): void
    {
        [$id, $guia] = $this->enCamino();
        $this->pedir('GET', "/viajes/{$id}/guia")->assertJsonPath('data.baja', ['causa' => 'CAMBIO_DESTINATARIO', 'impide' => null]);
        $baja = fn (array $c) => $this->pedir('POST', "/guias/{$guia['id']}/anulacion", $c + ['motivo' => 'El cliente vendió la carga', 'fecha' => '2027-03-11T11:00']);
        $baja([])->assertUnprocessable()->assertJsonPath('error.campo', 'destinatario');
        $donde = ['destino_ubigeo' => '040101', 'destino_direccion' => 'Almacén 2'];
        $baja(['destinatario' => 'CLIENTE'])->assertUnprocessable()->assertJsonPath('error.campo', 'destino_ubigeo');
        $baja(['destinatario' => 'CLIENTE'] + $donde)->assertUnprocessable()->assertJsonPath('error.codigo', 'MISMO_DESTINATARIO');
        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.destino_direccion', 'Km 5 Variante');
        $otro = ['destinatario' => 'OTRO', 'destinatario_tipo_documento' => 'DNI', 'destinatario_numero_documento' => '40506070', 'destinatario_nombre' => 'Rosa Díaz'];
        $baja($otro + $donde)->assertOk();

        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.destinatario_nombre', 'Rosa Díaz')->assertJsonPath('data.destino_direccion', 'Almacén 2')->assertJsonPath('data.estado', 'EN_RUTA');
        $this->assertStringContainsString('Emita otra', $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertJsonPath('data.puede.anotar_documentos', true)->json('data.avisos.0'));
        $this->pedir('GET', '/guias/resumen')->assertJsonPath('data.por_atender.lista.0.motivo', 'Va en camino sin guía');
        $nueva = $this->emitir($id)->assertCreated()->assertJsonPath('data.estado', 'ACEPTADA')->json('data.numero');
        $this->assertNotSame($guia['numero'], $nueva);
        $this->pedir('GET', "/viajes/{$id}/guia")->assertJsonPath('data.contenido.destinatario.nombre', 'Rosa Díaz');
        $this->pedir('GET', '/viajes')->assertJsonPath('data.0.guia', $nueva);
        $this->pedir('GET', '/guias/resumen')->assertJsonPath('data.por_atender.total', 0);
        $this->assertSame([], $this->pedir('GET', "/viajes/{$id}/seguimiento")->json('data.avisos'));
        $this->emitir($id)->assertConflict();
        // Lo que pase después complementa la guía nueva.
        $this->cambiarConductor($id, '11:30')->assertOk();
        $this->assertSame($nueva, $this->evento($id)['contenido']['guia']);
    }

    #[Test]
    public function otra_empresa_y_quien_no_emite_no_llegan_a_nada_de_esto(): void
    {
        [$id, $guia] = $this->enCamino();
        $this->cambiarConductor($id)->assertOk();
        $evento = $this->evento($id)['id'];
        $numero = ['numero' => 'EV01-1', 'fecha' => '2027-03-11T10:00'];
        $intentar = fn (int $codigo) => [
            $this->sustentar($id, [['tipo' => '09', 'numero' => 'T001-1']])->assertStatus($codigo),
            $this->pedir('POST', "/viajes/{$id}/guias-por-evento", ['evento' => 'CAMBIO_LLEGADA', 'fecha' => '2027-03-11T10:00', 'lugar' => 'X', 'ubigeo' => '040101', 'direccion' => 'A'])->assertStatus($codigo),
            $this->pedir('PUT', "/guias/{$evento}/numero", $numero)->assertStatus($codigo),
            $this->pedir('POST', "/guias/{$evento}/no-corresponde", ['motivo' => 'x'])->assertStatus($codigo),
        ];
        [$lima, $cusco] = [$this->sucursal('Lima'), $this->sucursal('Cusco')];
        $this->en(null, fn () => Viaje::whereKey($id)->update(['sucursal_id' => $lima]));
        [, $otroAdmin] = $this->empresa();
        foreach ([$otroAdmin, $this->persona('OPERACIONES', 'De Cusco', [$cusco])] as $ajeno) {
            $this->como($ajeno);
            $intentar(404);
            $this->pedir('GET', '/guias/resumen')->assertJsonPath('data.por_atender.total', 0);
        }
        // Las unidades de otra empresa no existen para esta.
        $this->como($otroAdmin);
        $this->pedir('GET', '/guias/unidades')->assertOk()->assertJsonPath('data.vehiculos', []);
        $this->como($this->persona('TALLER', 'Taller'));
        $intentar(403);
        $this->pedir('PUT', '/guias/registro-mtc', ['registro_mtc' => '15M12345'])->assertForbidden();
        $this->pedir('GET', '/guias/unidades')->assertForbidden();
        $this->assertSame('BORRADOR', $this->en(null, fn () => DB::table('guia_remision')->where('id', $evento)->value('estado')));
        $this->assertSame('ACEPTADA', $this->en(null, fn () => DB::table('guia_remision')->where('id', $guia['id'])->value('estado')));
        $this->assertSame('T001-77', $this->en(null, fn () => Viaje::find($id)->documentos_relacionados[0]['numero']));
    }

    #[Test]
    public function la_base_impide_reescribir_un_evento_o_un_borrador_que_no_lo_es(): void
    {
        [$id, $guia] = $this->enCamino();
        $this->cambiarConductor($id)->assertOk();
        $evento = $this->evento($id)['id'];
        foreach ([["contenido = '{}'", $evento], ['evento = NULL', $evento], ["evento = 'CAMBIO_UNIDAD'", $evento], ["serie = 'T009', numero = 9", $guia['id']], ["causa_anulacion = 'ANTES_DE_SALIR', estado = 'BORRADOR'", $guia['id']]] as [$cambio, $cual]) {
            try {
                $this->en(null, fn () => DB::transaction(fn () => DB::statement("UPDATE guia_remision SET {$cambio} WHERE id = ?", [$cual])));
                $this->fail("La base dejó pasar: {$cambio}");
            } catch (QueryException $e) {
                $this->assertSame('23514', $e->getCode());
            }
        }
    }
}
