<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Sistema\Aplicacion\RevisorDeServicios;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class SistemaTest extends TestCase
{
    private function conServicios(array $servicios): void
    {
        $this->mock(RevisorDeServicios::class)->shouldReceive('revisar')->andReturn($servicios);
    }

    #[Test]
    public function el_estado_dice_que_servicio_no_responde(): void
    {
        $this->conServicios(['redis' => true, 'almacenamiento' => false]);

        $this->getJson('/api/v1/estado')->assertOk()->assertExactJson([
            'data' => ['redis' => true, 'almacenamiento' => false],
            'meta' => ['todo_responde' => false],
        ]);
    }

    #[Test]
    public function una_ruta_inexistente_responde_con_el_formato_de_error(): void
    {
        $this->getJson('/api/v1/no-existe')->assertNotFound()
            ->assertJsonPath('error.codigo', 'NO_ENCONTRADO')->assertJsonPath('error.campo', null);
    }

    #[Test]
    public function la_validacion_responde_en_espanol_y_senala_el_campo(): void
    {
        Route::post('/api/v1/_prueba', fn () => request()->validate(['placa' => 'required']));

        $this->postJson('/api/v1/_prueba')->assertUnprocessable()->assertExactJson([
            'error' => ['codigo' => 'DATOS_INVALIDOS', 'mensaje' => 'Falta placa.', 'campo' => 'placa'],
        ]);
    }

    #[Test]
    public function un_error_interno_no_muestra_el_detalle_tecnico(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/v1/_falla', fn () => throw new RuntimeException('clave-secreta'));

        $respuesta = $this->getJson('/api/v1/_falla')->assertInternalServerError()
            ->assertJsonPath('error.codigo', 'ERROR_INTERNO');
        $this->assertStringNotContainsString('clave-secreta', $respuesta->getContent());
    }
}
