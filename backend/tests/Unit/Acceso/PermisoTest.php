<?php

namespace Tests\Unit\Acceso;

use App\Modulos\Acceso\Dominio\Permiso;
use App\Modulos\Acceso\Dominio\RolBase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PermisoTest extends TestCase
{
    #[Test]
    public function la_matriz_es_la_del_documento(): void
    {
        $esperada = [
            // Administrador, Operaciones, Contabilidad, Taller, Conductor, Cliente
            'VER_VIAJES' => 'SI SI SI NO PROPIO PROPIO',
            'PROGRAMAR_VIAJES' => 'SI SI NO NO NO NO',
            'EMITIR_GRE' => 'SI SI SI NO NO NO',
            'ANULAR_GRE' => 'SI SI SI NO NO NO',
            'REGISTRAR_GASTO' => 'SI SI SI NO POR_VALIDAR NO',
            'APROBAR_GASTO' => 'SI SI SI NO NO NO',
            'CERRAR_LIQUIDACION' => 'SI SI SI NO NO NO',
            'REABRIR_LIQUIDACION' => 'SI NO NO NO NO NO',
            'EMITIR_FACTURA' => 'SI NO SI NO NO NO',
            'VER_TARIFAS' => 'SI SI NO NO NO NO',
            'CAMBIAR_TARIFA' => 'SI NO NO NO NO NO',
            'CAMBIAR_COSTEO' => 'SI NO NO NO NO NO',
            'VER_MARGENES' => 'SI CONFIGURABLE SI NO NO NO',
            'ORDENES_TALLER' => 'SI NO NO SI NO NO',
            'ALMACEN_REPUESTOS' => 'SI NO NO SI NO NO',
            'TESORERIA' => 'SI NO SI NO NO NO',
            'GESTIONAR_CLIENTES' => 'SI SI SI NO NO NO',
            'VER_UNIDADES' => 'SI SI NO SI NO NO',
            'GESTIONAR_UNIDADES' => 'SI SI NO NO NO NO',
            'GESTIONAR_CONDUCTORES' => 'SI SI NO NO NO NO',
            'VER_RUTAS' => 'SI SI SI NO NO NO',
            'GESTIONAR_RUTAS' => 'SI SI NO NO NO NO',
            'GESTIONAR_USUARIOS' => 'SI NO NO NO NO NO',
        ];
        $real = [];
        foreach (Permiso::cases() as $p) {
            $real[$p->value] = implode(' ', array_map(fn (RolBase $r) => $p->alcance($r)->value, RolBase::cases()));
        }
        $this->assertSame($esperada, $real);
    }

    #[Test]
    public function las_excepciones_suman_y_restan_pero_no_al_administrador(): void
    {
        $this->assertNotContains('VER_MARGENES', Permiso::resultantes(RolBase::Operaciones));
        $this->assertContains('VER_MARGENES', Permiso::resultantes(RolBase::Operaciones, ['VER_MARGENES' => true]));
        $this->assertNotContains('VER_MARGENES', Permiso::resultantes(RolBase::Operaciones, ['VER_MARGENES' => true], ['VER_MARGENES' => false]));
        $this->assertContains('TESORERIA', Permiso::resultantes(RolBase::Taller, [], ['TESORERIA' => true]));
        $this->assertCount(23, Permiso::resultantes(RolBase::Administrador, [], ['GESTIONAR_USUARIOS' => false]));
    }
}
