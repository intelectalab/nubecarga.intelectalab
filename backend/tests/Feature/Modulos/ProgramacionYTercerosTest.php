<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Acceso\Infraestructura\Modelos\UsuarioPermiso;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use App\Modulos\Viajes\Infraestructura\Modelos\AsignacionDeViaje;
use App\Modulos\Viajes\Infraestructura\Modelos\Incidencia;
use App\Modulos\Viajes\Infraestructura\Modelos\TerceroTransportista;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\CasoConBase;
use Tests\ConEmpresas;
use Tests\ConViajes;

/** La semana de la flota y los viajes que hace otro transportista (docs 05, 07, 21 y 43). Hoy es miércoles 10/03/2027, al mediodía. */
class ProgramacionYTercerosTest extends CasoConBase
{
    use ConEmpresas, ConViajes;

    private const RUC = '20100070970';

    private function el(string $momento): static
    {
        $this->travelTo(now()->parse($momento, 'America/Lima'));

        return $this;
    }

    private function tercero(?string $tenant = null, string $ruc = self::RUC, string $nombre = 'Cargo Andino SAC'): string
    {
        return $this->en($tenant, fn () => TerceroTransportista::firstOrCreate(['ruc' => $ruc], ['razon_social' => $nombre])->id);
    }

    /** Flete 4,800 y se le pagan 4,100. */
    private function encargo(array $cambios = []): array
    {
        return $cambios + $this->datos(['modalidad_servicio' => 'TERCERIZADO', 'tercero_id' => $this->tercero(), 'unidad_tercero' => 'T3S3', 'costo_tercero_centimos' => 410000]);
    }

    private function encargar(array $cambios = []): TestResponse
    {
        return $this->pedir('POST', '/viajes', $this->encargo($cambios));
    }

    private function semana(string $dia = '2027-03-10'): TestResponse
    {
        return $this->pedir('GET', "/programacion?semana={$dia}")->assertOk();
    }

    private function fila(TestResponse $semana, string $placa): array
    {
        return $semana->collect('data.unidades')->firstWhere('placa', $placa);
    }

    private function movida(array $cambios = []): array
    {
        return $cambios + ['salida' => '2027-03-12T05:00', 'vehiculo_id' => $this->tracto(), 'remolque_id' => $this->carreta(), 'conductor_id' => $this->conductor(), 'subtotal_centimos' => 480000];
    }

    #[Test]
    public function la_semana_muestra_cada_viaje_en_sus_dias(): void
    {
        $this->precios();
        $id = $this->programar()->assertCreated()->json('data.id'); // jueves 11 a sábado 13
        $this->otra();
        $r = $this->semana('2027-03-14')->assertJsonPath('data.semana', '2027-03-08')->assertJsonPath('data.hoy', '2027-03-10')->assertJsonPath('data.ahora.unidades', 2)->assertJsonPath('data.ahora.libres', 2)->assertJsonPath('data.ahora.salen', 0);
        $barra = $this->fila($r, 'V2J-841')['viajes'];
        $this->assertCount(1, $barra);
        $this->assertSame([3, 3, $id, true], [$barra[0]['dia'], $barra[0]['dias'], $barra[0]['viaje']['id'], $barra[0]['viaje']['se_mueve']]);
        $this->assertSame([], $this->fila($r, 'V9Z-999')['viajes']);
        $this->assertSame([], $this->fila($this->semana('2027-03-15'), 'V2J-841')['viajes']);

        // De domingo a martes: cada semana muestra su parte.
        $this->programar(['salida' => '2027-03-21T20:00', 'fin' => '2027-03-23T10:00'])->assertCreated();
        $parte = fn (string $dia) => array_map(fn (array $b) => [$b['dia'], $b['dias']], $this->fila($this->semana($dia), 'V2J-841')['viajes']);
        $this->assertSame([[6, 1]], $parte('2027-03-15'));
        $this->assertSame([[0, 2]], $parte('2027-03-22'));
        // Termina a medianoche: el día siguiente está libre.
        $this->programar(['salida' => '2027-03-30T08:00', 'fin' => '2027-03-31T00:00'])->assertCreated();
        $this->assertSame([[1, 1]], $parte('2027-03-29'));

        foreach (['semana=ayer', 'semana=1990-01-01', 'semana=2040-01-01'] as $mala) {
            $this->pedir('GET', "/programacion?{$mala}")->assertUnprocessable();
        }
    }

    #[Test]
    public function avisa_lo_que_hay_que_atender(): void
    {
        $id = $this->precios()->programar()->json('data.id');
        $avisos = fn () => $this->fila($this->semana(), 'V2J-841')['viajes'][0]['viaje']['avisos'];
        $this->assertSame([], $avisos());
        $this->en(null, function (): void {
            $this->documento('vehiculo', $this->tracto(), 'SOAT', '2027-03-20');
            $this->documento('vehiculo', $this->tracto(), 'CITV', '2027-03-01');
            $this->documento('vehiculo', $this->tracto(), 'HABILITACION', '2029-01-01');
        });
        $this->assertSame([['texto' => 'SOAT vence 20/03/2027', 'vencido' => false], ['texto' => 'Revisión técnica venció 01/03/2027', 'vencido' => true]], $this->fila($this->semana(), 'V2J-841')['avisos']);

        $this->el('2027-03-11 04:00')->como($this->admin);
        $this->assertSame(['Sale hoy, sin guía'], $avisos());
        $this->semana()->assertJsonPath('data.ahora.salen', 1)->assertJsonPath('data.ahora.salen_sin_guia', 1)->assertJsonPath('data.ahora.libres', 0);
        $this->el('2027-03-11 09:00')->como($this->admin);
        $this->assertSame(['Debía salir y no tiene guía'], $avisos());

        // En ruta y demorado: sigue ocupando la unidad hasta hoy.
        $this->pedir('PUT', "/viajes/{$id}/pasos/SALIDA", ['fecha' => '2027-03-11T05:00', 'guia_numero' => 'V001-1'])->assertOk();
        $this->el('2027-03-16 09:00')->como($this->admin);
        $barra = $this->fila($this->semana('2027-03-16'), 'V2J-841')['viajes'][0];
        $this->assertSame([0, 2, ['Ya debía terminar'], false], [$barra['dia'], $barra['dias'], $barra['viaje']['avisos'], $barra['viaje']['se_mueve']]);
        $this->semana()->assertJsonPath('data.ahora.libres', 0);
    }

    #[Test]
    public function lo_pendiente_de_programar_sale_por_urgencia(): void
    {
        $this->precios();
        $this->solicitar()->assertCreated(); // para el 12
        $this->programar(['programar' => false])->assertCreated(); // sale el 11
        $this->programar(['programar' => false, 'salida' => null, 'fin' => null])->assertCreated();
        $r = $this->semana()->assertJsonPath('data.por_programar.total', 3);
        $this->assertSame([['BORRADOR', '2027-03-11'], ['SOLICITUD', '2027-03-12'], ['BORRADOR', null]], $r->collect('data.por_programar.lista')->map(fn (array $x) => [$x['tipo'], $x['fecha']])->all());
    }

    #[Test]
    public function mover_cambia_dia_y_unidad_y_conserva_la_duracion(): void
    {
        $id = $this->precios()->programar()->json('data.id');
        $nueva = $this->movida($this->otra());
        $this->pedir('POST', "/viajes/{$id}/programacion/revision", $nueva)->assertOk()->assertJsonPath('data.impedimentos', [])->assertJsonPath('data.subtotal', 480000)->assertJsonPath('data.subtotal_actual', 480000);
        $this->assertSame('2027-03-11', $this->en(null, fn () => Viaje::find($id)->fecha_programada->setTimezone('America/Lima')->toDateString())); // Revisar no guarda.

        $this->pedir('PUT', "/viajes/{$id}/programacion", $nueva)->assertOk();
        [$v, $a] = $this->en(null, fn () => [Viaje::find($id), AsignacionDeViaje::where('viaje_id', $id)->get()]);
        $this->assertSame(['2027-03-12 05:00', '2027-03-14 18:00'], [$v->fecha_programada->setTimezone('America/Lima')->format('Y-m-d H:i'), $v->fecha_fin_estimada->setTimezone('America/Lima')->format('Y-m-d H:i')]);
        $this->assertSame([1, $nueva['vehiculo_id'], $nueva['conductor_id']], [$a->count(), $a[0]->vehiculo_id, $a[0]->conductor_id]);
        $this->assertSame(['Cemento', 480000, 1], [$v->descripcion_carga, $v->subtotal_centimos, $v->numero]);
        $this->programar()->assertCreated(); // La unidad anterior quedó libre.
        $this->assertContains('MODIFICO', $this->auditoria());
    }

    #[Test]
    public function mover_respeta_las_mismas_reglas_que_programar(): void
    {
        $id = $this->precios()->programar()->json('data.id');
        $this->programar($this->otra())->assertCreated();
        $mover = fn (array $c, ?string $cual = null) => $this->pedir('PUT', '/viajes/'.($cual ?? $id).'/programacion', $this->movida($c));

        $mover(['vehiculo_id' => $this->tracto(null, 'V9Z999')])->assertUnprocessable()->assertJsonPath('error.campo', 'vehiculo_id');
        $mover(['salida' => '2027-03-09T05:00'])->assertUnprocessable()->assertJsonPath('error.campo', 'fecha_programada');
        $mover(['conductor_id' => $this->conductor(null, 'Vencido', '2027-03-11')])->assertUnprocessable()->assertJsonPath('error.campo', 'conductor_id');
        $mover(['remolque_id' => $this->carreta(null, 'R5C555', 20000)])->assertUnprocessable(); // Lleva 28 toneladas.
        $mover(['remolque_id' => null])->assertUnprocessable();
        $mover(['subtotal_centimos' => 1])->assertStatus(409)->assertJsonPath('error.codigo', 'PRECIO_CAMBIO');
        $mover(['vehiculo_id' => 'x'])->assertUnprocessable();
        $this->pedir('POST', "/viajes/{$id}/programacion/revision", $this->movida(['vehiculo_id' => $this->tracto(null, 'V9Z999')]))->assertOk()->assertJsonPath('data.impedimentos.0.campo', 'vehiculo_id');

        $borrador = $this->programar(['programar' => false])->json('data.id');
        $mover([], $borrador)->assertStatus(409);
        $this->el('2027-03-11 09:00')->como($this->admin);
        $this->pedir('PUT', "/viajes/{$id}/pasos/SALIDA", ['fecha' => '2027-03-11T05:00', 'guia_numero' => 'V001-1'])->assertOk();
        $mover([])->assertStatus(409)->assertJsonPath('error.codigo', 'ESTADO_NO_PERMITE');
    }

    #[Test]
    public function solo_programa_quien_puede_y_cada_empresa_ve_lo_suyo(): void
    {
        $id = $this->precios()->programar()->json('data.id');
        $encargo = $this->encargar()->assertCreated()->json('data.id');
        $t = $this->tercero();
        $rutas = [['GET', '/programacion'], ['POST', "/viajes/{$id}/programacion/revision"], ['PUT', "/viajes/{$id}/programacion"], ['POST', '/terceros'], ['PUT', "/terceros/{$t}"], ['POST', "/terceros/{$t}/desactivacion"], ['DELETE', "/terceros/{$t}/desactivacion"], ['PUT', "/viajes/{$encargo}/tercero"]];
        $this->como($this->persona('CONTABILIDAD', 'Rosa'));
        foreach ($rutas as [$metodo, $ruta]) {
            $this->pedir($metodo, $ruta)->assertForbidden();
        }
        $this->pedir('GET', '/terceros')->assertOk()->assertJsonPath('meta.total', 1);

        [$otra, $jefa] = $this->empresa();
        $this->como($jefa);
        $this->pedir('GET', '/terceros')->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/programacion')->assertOk()->assertJsonPath('data.unidades', [])->assertJsonPath('data.terceros', [])->assertJsonPath('data.conductores', [])->assertJsonPath('data.remolques', [])->assertJsonPath('data.por_programar.total', 0)->assertJsonPath('data.ahora.unidades', 0);
        $this->pedir('PUT', "/viajes/{$id}/programacion", $this->movida())->assertNotFound();
        $this->pedir('POST', "/viajes/{$id}/programacion/revision", $this->movida())->assertNotFound();
        $this->pedir('PUT', "/viajes/{$encargo}/tercero", ['costo_tercero_centimos' => 1])->assertNotFound();
        $this->pedir('PUT', "/terceros/{$t}", ['ruc' => self::RUC, 'razon_social' => 'x'])->assertNotFound();
        $this->pedir('POST', "/terceros/{$t}/desactivacion")->assertNotFound();
        // El mismo RUC puede trabajar para las dos.
        $this->pedir('POST', '/terceros', ['ruc' => self::RUC, 'razon_social' => 'Cargo Andino SAC'])->assertCreated();

        // Ni con el identificador de otra empresa se le encarga un viaje.
        $ajeno = $this->tercero($otra);
        $this->como($this->admin);
        $this->encargar(['tercero_id' => $ajeno] + $this->otra())->assertUnprocessable()->assertJsonPath('error.campo', 'tercero_id');
        $this->encargar(['tercero_id' => $ajeno, 'programar' => false])->assertUnprocessable()->assertJsonPath('error.campo', 'tercero_id');
        $this->pedir('PUT', "/viajes/{$id}/programacion", $this->movida(['vehiculo_id' => $this->tracto($otra, 'X1X111')]))->assertUnprocessable()->assertJsonPath('error.campo', 'vehiculo_id');
        $this->assertSame(0, $this->contexto()->durante($otra, fn () => DB::table('tercero_transportista')->where('id', $t)->count())); // La base también lo separa.
    }

    #[Test]
    public function lo_de_otra_sucursal_ocupa_pero_no_se_cuenta(): void
    {
        $this->precios();
        [$lima, $puno] = [$this->sucursal('Lima'), $this->sucursal('Puno')];
        $id = $this->programar(['sucursal_id' => $puno])->assertCreated()->json('data.id');
        $this->encargar(['sucursal_id' => $puno])->assertCreated();
        $this->solicitar(['sucursal_id' => $puno])->assertCreated();

        $this->como($this->persona('OPERACIONES', 'Olga', [$lima]));
        $r = $this->semana()->assertJsonPath('data.terceros', [])->assertJsonPath('data.por_programar.total', 0);
        $this->assertSame([['dia' => 3, 'dias' => 3, 'viaje' => null]], $this->fila($r, 'V2J-841')['viajes']);
        $this->assertStringNotContainsString($id, $r->getContent());
        $this->pedir('PUT', "/viajes/{$id}/programacion", $this->movida())->assertNotFound();
        $this->pedir('GET', '/terceros')->assertJsonPath('data.0.viajes', 0);
        $this->como($this->admin)->pedir('GET', '/terceros')->assertJsonPath('data.0.viajes', 1);
    }

    #[Test]
    public function un_viaje_de_tercero_no_ocupa_a_nadie_y_deja_su_margen(): void
    {
        $this->precios();
        $r = $this->pedir('POST', '/viajes/revision', $this->encargo())->assertOk()->assertJsonPath('data.impedimentos', [])->assertJsonPath('data.configuracion', 'T3S3')->assertJsonPath('data.precio.margen_tercero', ['monto' => 70000, 'porcentaje' => 14.58]);
        $this->assertNull($r->json('data.precio.simulacion'));

        // Lo propio que haya llegado de la pantalla se ignora.
        $id = $this->encargar(['vuelve_vacio' => true])->assertCreated()->json('data.id');
        $v = $this->en(null, fn () => Viaje::find($id));
        $this->assertSame([null, null, null, null, false, 'T3S3', 410000], [$v->vehiculo_id, $v->remolque_id, $v->conductor_id, $v->carga_util_kg, $v->vuelve_vacio, $v->configuracion, $v->costo_tercero_centimos]);
        $this->assertSame(0, $this->en(null, fn () => AsignacionDeViaje::where('viaje_id', $id)->count()));
        $this->programar()->assertCreated(); // La unidad y el conductor siguen libres.

        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.tercero', 'Cargo Andino SAC')->assertJsonPath('data.es_de_tercero', true)->assertJsonPath('data.costo_tercero', 410000)->assertJsonPath('data.margen_tercero.monto', 70000);
        $r = $this->semana()->assertJsonPath('data.terceros.0.nombre', 'Cargo Andino SAC')->assertJsonPath('data.terceros.0.viajes.0.viaje.se_mueve', false);
        $this->assertCount(1, $this->fila($r, 'V2J-841')['viajes']);
        $this->pedir('GET', '/viajes?modalidad=TERCERIZADO')->assertJsonPath('meta.total', 1);
        $this->pedir('GET', '/viajes?modalidad=PROPIO')->assertJsonPath('meta.total', 1);
        $this->pedir('GET', '/viajes?buscar=andino')->assertJsonPath('meta.total', 1);
        $this->pedir('GET', '/viajes/exportacion')->assertOk();
        $this->pedir('PUT', "/viajes/{$id}/programacion", $this->movida())->assertStatus(409);
    }

    #[Test]
    public function al_encargo_le_hacen_falta_sus_propios_datos(): void
    {
        $this->precios();
        foreach (['tercero_id', 'unidad_tercero', 'costo_tercero_centimos'] as $campo) {
            $this->encargar([$campo => null])->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        }
        $this->encargar(['costo_tercero_centimos' => 0])->assertUnprocessable();
        $this->encargar(['costo_tercero_centimos' => 10.5])->assertUnprocessable();
        $this->encargar(['unidad_tercero' => 'NAVE'])->assertUnprocessable();
        $this->encargar(['modalidad_servicio' => 'MIXTO'])->assertUnprocessable();
        $this->assertStringContainsString('no deja ganancia', implode(' ', $this->pedir('POST', '/viajes/revision', $this->encargo(['costo_tercero_centimos' => 480000]))->json('data.avisos')));

        $t = $this->tercero();
        $id = $this->encargar()->json('data.id');
        $this->pedir('POST', "/terceros/{$t}/desactivacion")->assertOk();
        $this->encargar()->assertUnprocessable()->assertJsonPath('error.campo', 'tercero_id');
        $this->pedir('GET', '/viajes/opciones')->assertJsonPath('data.terceros', []);
        $this->pedir('DELETE', "/terceros/{$t}/desactivacion")->assertOk();
        $this->pedir('GET', '/viajes/opciones')->assertJsonPath('data.terceros.0.id', $t);

        // De tercero a flota propia, y de vuelta.
        $this->pedir('PUT', "/viajes/{$id}", $this->datos())->assertOk();
        $this->assertSame([null, null, 'PROPIO'], $this->en(null, fn () => array_values(Viaje::find($id)->only(['tercero_id', 'costo_tercero_centimos', 'modalidad_servicio']))));
        $this->programar()->assertUnprocessable();
        $this->pedir('PUT', "/viajes/{$id}", $this->encargo())->assertOk();
        $this->programar()->assertCreated(); // Quedó libre otra vez.
    }

    #[Test]
    public function el_encargo_recorre_sus_pasos_y_al_final_se_anota_el_comprobante(): void
    {
        $id = $this->precios()->encargar()->json('data.id');
        $this->el('2027-03-11 09:00')->como($this->admin);
        $paso = fn (string $tipo, string $fecha, array $mas = []) => $this->pedir('PUT', "/viajes/{$id}/pasos/{$tipo}", $mas + ['fecha' => $fecha]);
        $paso('SALIDA', '2027-03-11T05:00')->assertUnprocessable()->assertJsonPath('error.campo', 'guia_numero');
        $paso('SALIDA', '2027-03-11T05:00', ['guia_numero' => 'V001-9', 'odometro' => 5000])->assertOk();
        $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertOk()->assertJsonPath('data.puede.cambiar_conductor', false)->assertJsonPath('data.puede.anotar_tercero', true)->assertJsonPath('data.pasos.0.hecho.odometro', null)->assertJsonPath('data.pasos.0.lleva_odometro', false);
        $this->pedir('GET', "/viajes/{$id}/relevos")->assertOk()->assertJsonPath('data', []);
        $this->pedir('POST', "/viajes/{$id}/cambio-de-conductor", ['conductor_id' => $this->conductor(), 'fecha' => '2027-03-11T08:00', 'ubicacion' => 'Nazca', 'motivo' => 'x', 'responsable' => 'FUERZA_MAYOR'])->assertStatus(409)->assertJsonPath('error.codigo', 'ES_DE_TERCERO');
        $this->pedir('PUT', "/viajes/{$id}/termino", ['fin' => '2027-03-14T18:00', 'motivo' => 'Demora en ruta'])->assertOk();
        $this->pedir('POST', "/viajes/{$id}/incidencias", ['tipo' => 'AVERIA', 'fecha' => '2027-03-11T07:00', 'ubicacion' => 'Km 145', 'descripcion' => 'Falla', 'detuvo' => false])->assertCreated();
        $this->assertNull($this->en(null, fn () => Incidencia::firstWhere('viaje_id', $id)->conductor_id));

        $this->el('2027-03-13 09:00')->como($this->admin);
        $paso('DESCARGADO', '2027-03-13T08:00')->assertOk();
        // Se estimó hasta el 14: en el tablero termina el 13, cuando descargó.
        $barra = $this->semana()->json('data.terceros.0.viajes.0');
        $this->assertSame([3, 3], [$barra['dia'], $barra['dias']]);
        $falta = 'El viaje ya descargó y falta anotar el comprobante del transportista.';
        $this->assertContains($falta, $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertJsonPath('data.incidencias.0.conductor', null)->json('data.avisos'));
        $this->pedir('GET', '/terceros')->assertJsonPath('data.0.viajes', 1)->assertJsonPath('data.0.sin_comprobante', 1);

        foreach (['F001', '<b>', 'F001-123456789'] as $malo) {
            $this->pedir('PUT', "/viajes/{$id}/tercero", ['costo_tercero_centimos' => 420000, 'comprobante' => $malo])->assertUnprocessable()->assertJsonPath('error.campo', 'comprobante');
        }
        $this->pedir('PUT', "/viajes/{$id}/tercero", ['comprobante' => 'F001-1'])->assertUnprocessable();
        $this->pedir('PUT', "/viajes/{$id}/tercero", ['costo_tercero_centimos' => 420000, 'comprobante' => 'f001-118'])->assertOk();
        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.comprobante_tercero', 'F001-118')->assertJsonPath('data.costo_tercero', 420000);
        $this->assertNotContains($falta, $this->pedir('GET', "/viajes/{$id}/seguimiento")->json('data.avisos'));
        $this->pedir('GET', '/terceros?orden=sin_comprobante&direccion=desc')->assertJsonPath('data.0.sin_comprobante', 0);

        $propio = $this->programar(['salida' => '2027-03-14T05:00', 'fin' => '2027-03-15T05:00'])->json('data.id');
        $this->pedir('PUT', "/viajes/{$propio}/tercero", ['costo_tercero_centimos' => 1])->assertStatus(409);
    }

    #[Test]
    public function cuanto_se_le_paga_no_lo_ve_quien_solo_mira_viajes(): void
    {
        $id = $this->precios()->encargar()->json('data.id');
        $this->pedir('PUT', "/viajes/{$id}/tercero", ['costo_tercero_centimos' => 420000])->assertOk();
        $rosa = $this->persona('CONTABILIDAD', 'Rosa');
        $this->en(null, fn () => UsuarioPermiso::create(['usuario_id' => $rosa->id, 'permiso' => 'VER_MARGENES', 'permitido' => false]));
        $this->como($rosa);
        $this->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.costo_tercero', null)->assertJsonPath('data.margen_tercero', null)->assertJsonMissingPath('data.costo_tercero_centimos');
        $this->assertStringNotContainsString('4,200', $this->pedir('GET', "/viajes/{$id}/seguimiento")->assertOk()->getContent());

        // Quien programa sabe lo que pacta, pero el margen necesita su permiso.
        $olga = $this->persona('OPERACIONES', 'Olga');
        $this->en(null, fn () => UsuarioPermiso::create(['usuario_id' => $olga->id, 'permiso' => 'VER_MARGENES', 'permitido' => false]));
        $this->como($olga)->pedir('GET', "/viajes/{$id}")->assertJsonPath('data.costo_tercero', 420000)->assertJsonPath('data.margen_tercero', null);
        $this->pedir('POST', '/viajes/revision', $this->encargo())->assertOk()->assertJsonPath('data.precio.margen_tercero', null);
    }

    #[Test]
    public function el_transportista_se_registra_una_vez_se_corrige_y_se_exporta(): void
    {
        $this->como($this->admin);
        $datos = ['ruc' => self::RUC, 'razon_social' => '  Cargo   Andino SAC ', 'contacto_nombre' => 'Julia', 'contacto_telefono' => '987 654 321', 'contacto_email' => 'julia@ejemplo.pe'];
        $id = $this->pedir('POST', '/terceros', $datos)->assertCreated()->json('data.id');
        $this->pedir('POST', '/terceros', $datos)->assertUnprocessable()->assertJsonPath('error.campo', 'ruc');
        foreach ([['ruc' => '20100070971'], ['ruc' => '123'], ['razon_social' => ''], ['contacto_email' => 'x'], ['contacto_telefono' => 'abc']] as $malo) {
            $this->pedir('POST', '/terceros', $malo + $datos)->assertUnprocessable()->assertJsonPath('error.campo', array_key_first($malo));
        }
        $this->pedir('PUT', "/terceros/{$id}", ['contacto_nombre' => 'Marco'] + $datos)->assertOk();
        $this->pedir('PUT', "/terceros/{$id}", ['contacto_nombre' => 'Marco'] + $datos)->assertOk(); // Sin cambios no se anota.
        $this->pedir('POST', "/terceros/{$id}/desactivacion")->assertOk();
        $this->assertStringContainsString('inactivo', $this->pedir('POST', '/terceros', $datos)->json('error.mensaje'));
        $this->pedir('GET', '/terceros?buscar=marco')->assertJsonPath('data.0.razon_social', 'Cargo Andino SAC')->assertJsonPath('data.0.estado', 'INACTIVO');
        $this->pedir('GET', '/terceros?estado=ACTIVO')->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/terceros?orden=tenant_id')->assertUnprocessable();
        $this->pedir('GET', '/terceros/exportacion')->assertOk()->assertDownload('transportistas-2027-03-10.xlsx');
        $this->pedir('GET', '/auditoria?grupo=VIAJES')->assertOk()->assertJsonPath('meta.total', 3 + 1);
        $this->assertStringNotContainsString('tercero_transportista', $this->pedir('GET', '/auditoria?grupo=VIAJES')->collect('data')->pluck('detalle')->toJson());
    }

    #[Test]
    public function un_conductor_dado_de_baja_despues_se_avisa_en_el_tablero(): void
    {
        $this->precios()->programar()->assertCreated();
        $this->en(null, fn () => Conductor::find($this->conductor())->forceFill(['estado' => 'INACTIVO'])->save());
        $this->assertSame(['Conductor inactivo'], $this->fila($this->semana(), 'V2J-841')['viajes'][0]['viaje']['avisos']);
    }
}
