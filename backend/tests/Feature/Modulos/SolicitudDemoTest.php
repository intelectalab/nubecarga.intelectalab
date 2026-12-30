<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Sitio\Infraestructura\Correos\CorreoDeSolicitud;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CasoConBase;

class SolicitudDemoTest extends CasoConBase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->avisarA('ventas@ejemplo.test');
        DB::connection('pgsql_dueno')->table('solicitud_demo')->delete();
        cache()->flush();
    }

    protected function tearDown(): void
    {
        $this->avisarA(null);
        parent::tearDown();
    }

    private function avisarA(?string $correo): void
    {
        DB::connection('pgsql_dueno')->table('dato_negocio')->update(['correo_avisos' => $correo]);
    }

    private function enviar(array $cambios = []): TestResponse
    {
        return $this->postJson('/api/v1/solicitudes-demo', $cambios + [
            'nombre' => '  Rosa   Ejemplo ', 'empresa' => 'Transportes Ejemplo SAC', 'ruc' => '20100070970', 'telefono' => '987 654 321',
            'email' => 'rosa@ejemplo.test', 'flota' => '5_10', 'plan_interes' => 'OPERACION', 'mensaje' => "Primera línea\nsegunda", 'acepta' => true,
        ]);
    }

    private function guardadas(): array
    {
        return DB::connection('pgsql_dueno')->table('solicitud_demo')->get()->all();
    }

    #[Test]
    public function guarda_la_solicitud_con_su_consentimiento_y_avisa(): void
    {
        $this->enviar()->assertCreated()->assertExactJson(['data' => [], 'meta' => []]);

        [$s] = $this->guardadas();
        $this->assertSame(['Rosa Ejemplo', 'NUEVO', "Primera línea\nsegunda"], [$s->nombre, $s->etapa, $s->mensaje]);
        $this->assertStringContainsString('29733', $s->consentimiento_texto);
        $this->assertNotNull($s->consentimiento_at);
        $this->assertSame('127.0.0.1', $s->ip);
        Mail::assertSent(CorreoDeSolicitud::class, fn (CorreoDeSolicitud $c) => $c->hasTo('ventas@ejemplo.test') && $c->hasReplyTo('rosa@ejemplo.test'));
    }

    #[Test]
    public function el_correo_no_ejecuta_lo_que_escriba_la_persona(): void
    {
        $this->enviar(['nombre' => '<script>alert(1)</script>', 'mensaje' => '<img src=x onerror=alert(1)>'])->assertCreated();
        Mail::assertSent(CorreoDeSolicitud::class, function (CorreoDeSolicitud $c): bool {
            $html = $c->render();

            return ! str_contains($html, '<script>') && ! str_contains($html, '<img src=x') && str_contains($html, '5 a 10');
        });
    }

    #[Test]
    #[TestWith(['nombre', ''])]
    #[TestWith(['empresa', null])]
    #[TestWith(['ruc', '20100070971'])]
    #[TestWith(['telefono', 'llámeme'])]
    #[TestWith(['email', 'rosa'])]
    #[TestWith(['email', "rosa@ejemplo.test\r\nBcc: otro@ejemplo.test"])]
    #[TestWith(['flota', '7'])]
    #[TestWith(['plan_interes', 'Operación'])]
    #[TestWith(['acepta', false])]
    public function rechaza_datos_que_no_sirven_y_dice_cual(string $campo, mixed $valor): void
    {
        $this->enviar([$campo => $valor])->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        $this->assertSame([], $this->guardadas());
        Mail::assertNothingSent();
    }

    #[Test]
    public function lo_opcional_puede_faltar_y_sin_correo_configurado_igual_se_guarda(): void
    {
        $this->avisarA(null);
        $this->enviar(['ruc' => '', 'telefono' => null, 'mensaje' => ''])->assertCreated();
        $this->assertCount(1, $this->guardadas());
        Mail::assertNothingSent();
    }

    #[Test]
    public function a_un_robot_se_le_responde_igual_pero_no_se_guarda_nada(): void
    {
        $this->enviar(['sitio_web' => 'http://spam.test'])->assertCreated();
        $this->assertSame([], $this->guardadas());
        Mail::assertNothingSent();
    }

    #[Test]
    public function despues_de_diez_envios_en_una_hora_se_detiene(): void
    {
        foreach (range(1, 10) as $_) {
            $this->enviar()->assertCreated();
        }
        $this->enviar()->assertTooManyRequests();
        $this->assertCount(10, $this->guardadas());
    }

    #[Test]
    #[TestWith(['SELECT nombre FROM solicitud_demo'])]
    #[TestWith(["UPDATE solicitud_demo SET etapa = 'CERRADO'"])]
    #[TestWith(['DELETE FROM solicitud_demo'])]
    public function el_sistema_de_los_clientes_no_puede_leer_ni_cambiar_solicitudes(string $consulta): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('permission denied');
        DB::statement($consulta);
    }
}
