<?php

namespace Tests\Feature\Modulos;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\CasoConBase;

class InicioTest extends CasoConBase
{
    use ConSuperadmin;

    private function inicio(): array
    {
        return $this->pedir('GET', '/superadmin/inicio')->assertOk()->json('data');
    }

    private function solicitud(string $empresa, int $diasAtras, string $etapa = 'NUEVO'): void
    {
        DB::connection('pgsql_dueno')->table('solicitud_demo')->insert(['id' => Str::uuid7(), 'empresa' => $empresa, 'nombre' => 'Rosa', 'telefono' => '987654321', 'email' => 'rosa@ejemplo.test', 'flota' => '5_10', 'plan_interes' => 'OPERACION', 'etapa' => $etapa, 'consentimiento_at' => now(), 'consentimiento_texto' => 'Acepto', 'created_at' => now()->subDays($diasAtras), 'updated_at' => now()]);
    }

    #[Test]
    public function sin_nada_por_atender_los_grupos_van_vacios(): void
    {
        $this->entrar();
        $datos = $this->inicio();
        $this->assertSame([0, 0, 0], [$datos['reclamos']['total'], $datos['reclamos']['vencidos'], $datos['solicitudes']['total']]);
        $this->assertSame(['SIN_CORREO_DE_AVISOS', 'DATOS_POR_COMPLETAR', 'LEGAL_SIN_PUBLICAR', 'LEGAL_SIN_PUBLICAR'], array_column($datos['pagina'], 'clave'));
        $this->assertSame(['la dirección', 'el correo', 'el WhatsApp'], $datos['pagina'][1]['faltan']);
    }

    #[Test]
    public function primero_va_lo_mas_antiguo_y_solo_lo_que_nadie_respondio(): void
    {
        $this->entrar();
        foreach ([1, 9, 3, 2, 4, 5] as $dias) {
            $this->solicitud("Empresa de {$dias}", $dias);
        }
        $this->solicitud('Ya contactada', 20, 'CONTACTADO');
        $datos = $this->inicio()['solicitudes'];
        $this->assertSame([6, [9, 5, 4, 3, 2]], [$datos['total'], array_column($datos['filas'], 'dias')]);
        $this->assertSame('Empresa de 9', $datos['filas'][0]['empresa']);
    }

    #[Test]
    public function separa_los_reclamos_fuera_de_plazo(): void
    {
        $this->entrar();
        $hoja = ['tipo' => 'RECLAMO', 'nombre' => 'Rosa Ejemplo', 'documento_tipo' => 'DNI', 'documento_numero' => '12345678', 'domicilio' => 'Av. Lima 100', 'telefono' => '987654321', 'email' => 'rosa@ejemplo.test',
            'menor' => false, 'bien' => 'SERVICIO', 'descripcion' => 'Plan Operación', 'detalle' => 'No me llegó la respuesta que me ofrecieron.', 'pedido' => 'Que me respondan por correo.', 'acepta' => true];
        $this->pedir('POST', '/reclamaciones', $hoja)->assertCreated();
        $datos = $this->inicio()['reclamos'];
        $this->assertSame([1, 0], [$datos['total'], $datos['vencidos']]);
        $this->assertGreaterThan(10, $datos['filas'][0]['dias']);

        $this->travel(40)->days();
        $this->ingresar()->assertOk();
        $datos = $this->inicio()['reclamos'];
        $this->assertSame([1, 1, null], [$datos['total'], $datos['vencidos'], $datos['filas'][0]['dias']]);
    }

    #[Test]
    public function una_empresa_deja_de_estar_sin_plan_cuando_empieza_el_suyo(): void
    {
        $this->entrar();
        $total = fn () => $this->inicio()['sin_plan']['total'];
        $antes = $total();
        $plan = ['plan' => 'GESTION', 'precio_centimos' => 6200, 'modalidad' => 'VEHICULO_MES'];
        $this->pedir('POST', "/superadmin/empresas/{$this->tenant}/planes", $plan + ['desde' => now('America/Lima')->addDay()->format('Y-m-d')])->assertCreated();
        $this->assertSame($antes, $total());
        $this->pedir('POST', "/superadmin/empresas/{$this->tenant}/planes", $plan + ['desde' => now('America/Lima')->format('Y-m-d')])->assertCreated();
        $this->assertSame($antes - 1, $total());
    }

    #[Test]
    public function muestra_las_invitaciones_de_empresas_activas(): void
    {
        $this->entrar();
        $antes = $this->inicio()['invitaciones']['total'];
        DB::connection('pgsql_dueno')->statement('ALTER TABLE usuario NO FORCE ROW LEVEL SECURITY');
        try {
            DB::connection('pgsql_dueno')->table('usuario')->where('id', $this->admin->id)->update(['estado' => 'INVITADO']);
        } finally {
            DB::connection('pgsql_dueno')->statement('ALTER TABLE usuario FORCE ROW LEVEL SECURITY');
        }
        $this->assertSame($antes + 1, $this->inicio()['invitaciones']['total']);
        $this->pedir('POST', "/superadmin/empresas/{$this->tenant}/suspension", ['motivo' => 'Dejó de operar'])->assertOk();
        $this->assertSame($antes, $this->inicio()['invitaciones']['total']);
    }
}
