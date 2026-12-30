<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Sitio\Dominio\HojaDeReclamacion;
use App\Modulos\Sitio\Infraestructura\Correos\CorreoDeReclamacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CasoConBase;

class ReclamacionesTest extends CasoConBase
{
    use ConSuperadmin;

    private const HOJA = [
        'tipo' => 'RECLAMO', 'nombre' => 'Rosa Quispe', 'documento_tipo' => 'DNI', 'documento_numero' => '45871236', 'domicilio' => 'Jr. Uno 123, Lima',
        'telefono' => '987 654 321', 'email' => 'rosa@ejemplo.test', 'menor' => false, 'bien' => 'SERVICIO', 'descripcion' => 'Plan Operación',
        'monto_centimos' => 123450, 'detalle' => 'No pude ingresar tres días.', 'pedido' => 'Devolución', 'acepta' => true,
    ];

    private function reclamar(array $cambios = []): TestResponse
    {
        return $this->pedir('POST', '/reclamaciones', $cambios + self::HOJA);
    }

    private function id(): string
    {
        return $this->plataforma()->table('reclamacion')->orderByDesc('correlativo')->value('id');
    }

    #[Test]
    #[TestWith(['GET', '/superadmin/reclamaciones'])]
    #[TestWith(['GET', '/superadmin/reclamaciones/resumen'])]
    #[TestWith(['GET', '/superadmin/reclamaciones/exportacion'])]
    #[TestWith(['GET', '/superadmin/reclamaciones/0198c0de-0000-7000-8000-000000000001'])]
    #[TestWith(['POST', '/superadmin/reclamaciones/0198c0de-0000-7000-8000-000000000001/respuesta'])]
    public function sin_ingresar_no_se_ve_el_libro(string $metodo, string $ruta): void
    {
        $this->pedir($metodo, $ruta, [])->assertUnauthorized();
    }

    #[Test]
    public function cada_hoja_lleva_su_numero_y_la_persona_recibe_su_copia(): void
    {
        Mail::fake();
        DB::connection('pgsql_dueno')->table('dato_negocio')->update(['correo_avisos' => 'equipo@nubecarga.test']);
        $anio = now('America/Lima')->format('Y');
        $this->reclamar()->assertCreated()->assertJsonPath('data.numero', "000000001-{$anio}")->assertJsonPath('data.codigo', 'NC-WEB-01');
        // Una hoja rechazada no gasta número.
        $this->reclamar(['detalle' => ''])->assertUnprocessable();
        $this->reclamar(['tipo' => 'QUEJA'])->assertCreated()->assertJsonPath('data.numero', "000000002-{$anio}");

        Mail::assertSent(CorreoDeReclamacion::class, 4);
        Mail::assertSent(CorreoDeReclamacion::class, function (CorreoDeReclamacion $c) use ($anio): bool {
            $html = $c->hasTo('rosa@ejemplo.test') && $c->encabezado === 'Registramos su reclamo' ? $c->render() : '';

            return str_contains($html, "000000001-{$anio}") && str_contains($html, 'S/ 1,234.50') && str_contains($html, 'RUC 20607431117') && str_contains($html, 'Indecopi') && ! str_contains($html, 'superadmin');
        });
        Mail::assertSent(CorreoDeReclamacion::class, fn (CorreoDeReclamacion $c) => $c->hasTo('equipo@nubecarga.test') && $c->encabezado === 'Llegó una queja');
    }

    #[Test]
    #[TestWith([['documento_numero' => '123'], 'documento_numero'])]
    #[TestWith([['documento_tipo' => 'RUC', 'documento_numero' => '20607431118'], 'documento_numero'])]
    #[TestWith([['email' => 'no-es-correo'], 'email'])]
    #[TestWith([['menor' => true], 'apoderado_nombre'])]
    #[TestWith([['monto_centimos' => 12.5], 'monto_centimos'])]
    #[TestWith([['acepta' => false], 'acepta'])]
    #[TestWith([['tipo' => 'OTRO'], 'tipo'])]
    public function rechaza_una_hoja_incompleta_y_dice_que_falta(array $cambio, string $campo): void
    {
        $this->reclamar($cambio)->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        $this->assertSame(0, $this->plataforma()->table('reclamacion')->count());
    }

    #[Test]
    public function un_robot_no_deja_hojas(): void
    {
        $this->reclamar(['sitio_web' => 'http://spam.test'])->assertCreated()->assertJsonMissingPath('data.numero');
        $this->assertSame(0, $this->plataforma()->table('reclamacion')->count());
    }

    #[Test]
    public function de_un_menor_se_guardan_los_datos_de_su_apoderado_y_de_un_adulto_no(): void
    {
        Mail::fake();
        $this->reclamar(['apoderado_nombre' => 'Sobra'])->assertCreated();
        $this->assertNull($this->plataforma()->table('reclamacion')->value('apoderado_nombre'));
        $this->reclamar(['menor' => true, 'apoderado_nombre' => 'Ana Ríos'])->assertCreated();
        $this->entrar();
        $this->pedir('GET', '/superadmin/reclamaciones/'.$this->id())->assertJsonPath('data.apoderado.nombre', 'Ana Ríos');
    }

    #[Test]
    public function el_plazo_es_de_quince_dias_habiles(): void
    {
        // Lunes 4 de enero de 2027: quince días hábiles después es lunes 25.
        $this->assertSame('2027-01-25', HojaDeReclamacion::vence(CarbonImmutable::parse('2027-01-04 10:00', 'America/Lima'))->toDateString());
        // Sábado: empieza a contar el lunes.
        $this->assertSame('2027-01-29', HojaDeReclamacion::vence(CarbonImmutable::parse('2027-01-09 23:30', 'America/Lima'))->toDateString());
    }

    #[Test]
    public function se_responde_una_sola_vez_y_la_respuesta_llega_por_correo(): void
    {
        Mail::fake();
        $this->reclamar()->assertCreated();
        $this->entrar();
        $id = $this->id();
        $this->pedir('GET', '/superadmin/reclamaciones')->assertJsonPath('data.0.estado.codigo', 'PENDIENTE');
        $this->pedir('POST', "/superadmin/reclamaciones/{$id}/respuesta", ['respuesta' => 'ok'])->assertUnprocessable();
        $texto = 'Le devolvimos el monto completo a su tarjeta.';
        $this->pedir('POST', "/superadmin/reclamaciones/{$id}/respuesta", ['respuesta' => $texto])->assertOk();
        $this->pedir('POST', "/superadmin/reclamaciones/{$id}/respuesta", ['respuesta' => 'Otra respuesta distinta.'])->assertConflict()->assertJsonPath('error.codigo', 'YA_RESPONDIDA');
        Mail::assertSent(CorreoDeReclamacion::class, fn (CorreoDeReclamacion $c) => $c->hasTo('rosa@ejemplo.test') && $c->encabezado === 'Respondimos su reclamo' && str_contains($c->render(), $texto));

        $r = $this->pedir('GET', "/superadmin/reclamaciones/{$id}")->assertJsonPath('data.respuesta.texto', $texto)->assertJsonPath('data.estado.codigo', 'RESPONDIDA');
        $this->assertNotNull($r->json('data.respuesta.enviada'));
        $this->pedir('POST', "/superadmin/reclamaciones/{$id}/envio")->assertConflict();
        $evento = $this->plataforma()->table('superadmin_auditoria')->where('accion', 'RESPONDIO_RECLAMACION')->first();
        $this->assertStringStartsWith('Hoja N.° 000000001', $evento->sobre);
        $this->assertStringNotContainsString('Rosa', json_encode($evento));
    }

    #[Test]
    public function la_lista_separa_lo_vencido_y_se_exporta(): void
    {
        Mail::fake();
        $this->reclamar()->assertCreated();
        $this->reclamar(['tipo' => 'QUEJA', 'nombre' => 'Luis Peña'])->assertCreated();
        DB::connection('pgsql_dueno')->table('reclamacion')->where('correlativo', 1)->update(['vence' => now('America/Lima')->subDay()->format('Y-m-d')]);
        $this->entrar();
        $this->pedir('GET', '/superadmin/reclamaciones/resumen')->assertJsonPath('data', ['pendientes' => 1, 'vencidas' => 1, 'respondidas' => 0]);
        $this->pedir('GET', '/superadmin/reclamaciones?estado=VENCIDA')->assertJsonPath('data.0.nombre', 'Rosa Quispe')->assertJsonPath('data.0.dias', null);
        $this->pedir('GET', '/superadmin/reclamaciones?buscar=pena&tipo=QUEJA')->assertJsonPath('meta.total', 1);
        $this->pedir('GET', '/superadmin/reclamaciones/exportacion')->assertOk()->assertDownload();
    }

    #[Test]
    public function la_pagina_no_puede_leer_el_libro_y_nadie_puede_cambiar_una_hoja(): void
    {
        Mail::fake();
        $this->reclamar()->assertCreated();
        foreach ([
            fn () => DB::table('reclamacion')->count(),
            fn () => $this->plataforma()->table('reclamacion')->update(['detalle' => 'otro']),
            fn () => $this->plataforma()->table('reclamacion')->delete(),
        ] as $intento) {
            try {
                $intento();
                $this->fail('La base lo permitió.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('permission denied', $e->getMessage());
            }
        }
    }
}
