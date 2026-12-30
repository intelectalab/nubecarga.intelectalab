<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Ubigeo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CasoConBase;
use Tests\ConEmpresas;

class ClientesTest extends CasoConBase
{
    use ConEmpresas;

    private const RUC = '20131312955';

    private function datos(array $cambios = []): array
    {
        return $cambios + [
            'tipo_documento' => 'RUC', 'numero_documento' => self::RUC, 'razon_social' => 'Minera Sur SAC', 'direccion' => 'Av. Los Frutales 220', 'ubigeo' => '150103',
            'contacto_nombre' => 'Rosa Huamán', 'contacto_telefono' => '+51 987 654 321', 'contacto_email' => 'rosa@ejemplo.test', 'condicion_pago_dias' => 30,
        ];
    }

    private function cliente(array $cambios = [], ?string $tenant = null): string
    {
        return $this->contexto()->durante($tenant ?? $this->tenant, fn () => Cliente::create($this->datos($cambios))->id);
    }

    #[Test]
    public function solo_entran_los_roles_permitidos(): void
    {
        $id = $this->cliente();
        $rutas = [['GET', '/clientes'], ['GET', '/clientes/resumen'], ['GET', '/clientes/exportacion'], ['POST', '/clientes'], ['GET', "/clientes/{$id}"],
            ['PUT', "/clientes/{$id}"], ['POST', "/clientes/{$id}/desactivacion"], ['DELETE', "/clientes/{$id}/desactivacion"]];
        foreach ([...$rutas, ['GET', '/ubigeos']] as [$m, $r]) {
            $this->pedir($m, $r)->assertUnauthorized();
        }
        $this->como($this->persona('TALLER', 'Raúl'));
        foreach ($rutas as [$m, $r]) {
            $this->pedir($m, $r)->assertForbidden();
        }
        $this->assertCount(count($rutas), array_keys($this->auditoria(), 'INTENTO_SIN_PERMISO', true));
        foreach (['OPERACIONES', 'CONTABILIDAD'] as $rol) {
            $this->como($this->persona($rol, $rol))->pedir('GET', '/clientes')->assertOk()->assertJsonPath('meta.total', 1);
        }
    }

    #[Test]
    public function clientes_de_otra_empresa_no_existen(): void
    {
        [$ajena] = $this->empresa();
        $id = $this->cliente(['razon_social' => 'Cliente ajeno'], $ajena);
        $this->como($this->admin);
        $this->pedir('GET', '/clientes')->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/clientes/resumen')->assertJsonPath('data.activos', 0);
        foreach ([['GET', ''], ['PUT', ''], ['POST', '/desactivacion'], ['DELETE', '/desactivacion']] as [$m, $resto]) {
            $this->pedir($m, "/clientes/{$id}{$resto}", $this->datos(['razon_social' => 'Robado']))->assertNotFound();
        }
        // El mismo RUC puede ser cliente de dos empresas, y la respuesta no delata a la otra.
        $this->pedir('POST', '/clientes', $this->datos(['tenant_id' => $ajena]))->assertCreated();
        $this->assertSame(['Cliente ajeno'], $this->contexto()->durante($ajena, fn () => Cliente::pluck('razon_social')->all()));
        $this->assertStringNotContainsString('ajeno', $this->leerExcel('/clientes/exportacion'));
        // La segunda barrera: aunque el código olvide el filtro.
        $this->assertSame(1, $this->contexto()->durante($this->tenant, fn () => DB::table('cliente')->count()));
    }

    #[Test]
    public function crear_editar_desactivar_y_activar_queda_en_la_auditoria(): void
    {
        $this->como($this->admin);
        $this->travel(1)->seconds();
        $id = $this->pedir('POST', '/clientes', $this->datos(['razon_social' => '  Minera   Sur SAC ', 'estado' => 'INACTIVO']))->assertCreated()->json('data.id');
        $this->pedir('GET', "/clientes/{$id}")->assertJsonPath('data.razon_social', 'Minera Sur SAC')->assertJsonPath('data.estado', 'ACTIVO')
            ->assertJsonPath('data.distrito', ['distrito' => 'Ate', 'provincia' => 'Lima', 'departamento' => 'Lima'])->assertJsonMissingPath('data.tenant_id');

        $this->travel(1)->seconds();
        $this->pedir('PUT', "/clientes/{$id}", $this->datos())->assertOk(); // Sin cambios no se registra nada.
        $this->travel(1)->seconds();
        $this->pedir('PUT', "/clientes/{$id}", $this->datos(['condicion_pago_dias' => 0, 'ubigeo' => '040101', 'contacto_email' => null]))->assertOk();
        $this->travel(1)->seconds();
        $this->pedir('POST', "/clientes/{$id}/desactivacion")->assertOk();
        $this->pedir('POST', "/clientes/{$id}/desactivacion")->assertOk();
        $this->pedir('GET', '/clientes/resumen')->assertJsonPath('data', ['activos' => 0, 'inactivos' => 1]);
        $this->travel(1)->seconds();
        $this->pedir('DELETE', "/clientes/{$id}/desactivacion")->assertOk();
        $this->pedir('GET', '/clientes/resumen')->assertJsonPath('data', ['activos' => 1, 'inactivos' => 0]);
        $this->assertSame(['INGRESO', 'CREO', 'MODIFICO', 'DESACTIVO', 'ACTIVO'], $this->auditoria());

        $filas = $this->pedir('GET', '/auditoria?grupo=CLIENTES&buscar=minera&orden=fecha&direccion=asc')->assertJsonPath('meta.total', 4)->json('data');
        $this->assertSame(['Creó', 'Modificó', 'Desactivó', 'Activó'], array_column($filas, 'accion'));
        $this->assertSame('Minera Sur SAC', $filas[1]['sobre']);
        $this->assertSame('Distrito: Ate, Lima, Lima. Correo: rosa@ejemplo.test. Plazo de pago: 30 días', $filas[1]['antes']);
        $this->assertStringContainsString('Distrito: Arequipa, Arequipa, Arequipa.', $filas[1]['despues']);
        $this->assertStringContainsString('Plazo de pago: al contado', $filas[1]['despues']);
        $this->assertSame(['Estado: Activo', 'Estado: Inactivo'], [$filas[2]['antes'], $filas[2]['despues']]);
        $this->pedir('GET', '/auditoria?grupo=PERMISOS')->assertJsonPath('meta.total', 0);
    }

    #[Test]
    public function no_hay_dos_clientes_con_el_mismo_documento(): void
    {
        $id = $this->cliente();
        $otro = $this->cliente(['tipo_documento' => 'DNI', 'numero_documento' => '45678912', 'razon_social' => 'Julia Ñahui']);
        $this->como($this->admin)->pedir('POST', '/clientes', $this->datos(['razon_social' => 'Copia']))->assertUnprocessable()
            ->assertJsonPath('error.codigo', 'CLIENTE_REPETIDO')->assertJsonPath('error.campo', 'numero_documento')
            ->assertJsonPath('error.mensaje', 'Ya tiene registrado el RUC 20131312955: Minera Sur SAC. Búsquelo en la lista en vez de crear otro.');
        $this->pedir('PUT', "/clientes/{$otro}", $this->datos())->assertUnprocessable()->assertJsonPath('error.codigo', 'CLIENTE_REPETIDO');
        $this->pedir('POST', "/clientes/{$id}/desactivacion")->assertOk();
        $this->assertStringContainsString('Está inactivo', $this->pedir('POST', '/clientes', $this->datos())->assertUnprocessable()->json('error.mensaje'));
        $this->pedir('GET', '/clientes')->assertJsonPath('meta.total', 2);
    }

    #[Test]
    #[TestWith([['numero_documento' => '20131312956'], 'numero_documento', 'Hay un número mal escrito. Según los 10 primeros, el RUC debería terminar en 5, y escribió 6. Compare los 11 con la ficha RUC; el error puede estar en cualquiera.'])]
    #[TestWith([['numero_documento' => '99131312955'], 'numero_documento', 'El RUC empieza con 10, 15, 16, 17 o 20, y escribió 99.'])]
    #[TestWith([['numero_documento' => '2013131295'], 'numero_documento', 'El RUC tiene 11 dígitos y escribió 10.'])]
    #[TestWith([['tipo_documento' => 'DNI', 'numero_documento' => '1234567A'], 'numero_documento', 'El DNI solo lleva números.'])]
    #[TestWith([['tipo_documento' => 'CE'], 'tipo_documento', null])]
    #[TestWith([['tipo_documento' => ['RUC']], 'tipo_documento', null])]
    #[TestWith([['numero_documento' => ['x']], 'numero_documento', null])]
    #[TestWith([['razon_social' => '   '], 'razon_social', 'Falta el nombre o razón social.'])]
    #[TestWith([['ubigeo' => '999999'], 'ubigeo', null])]
    #[TestWith([['contacto_telefono' => 'llamar luego'], 'contacto_telefono', null])]
    #[TestWith([['contacto_email' => 'rosa'], 'contacto_email', null])]
    #[TestWith([['condicion_pago_dias' => null], 'condicion_pago_dias', 'Falta el plazo de pago.'])]
    #[TestWith([['condicion_pago_dias' => 366], 'condicion_pago_dias', null])]
    #[TestWith([['condicion_pago_dias' => 7.5], 'condicion_pago_dias', null])]
    public function rechaza_datos_malos_y_dice_cual(array $malo, string $campo, ?string $mensaje): void
    {
        $r = $this->como($this->admin)->pedir('POST', '/clientes', $this->datos($malo))->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        if ($mensaje !== null) {
            $r->assertJsonPath('error.mensaje', $mensaje);
        }
        $this->assertStringNotContainsString('_', $r->json('error.mensaje'));
        $this->pedir('GET', '/clientes')->assertJsonPath('meta.total', 0);
    }

    #[Test]
    public function la_lista_busca_filtra_ordena_y_exporta_en_toda_la_tabla(): void
    {
        for ($i = 10; $i < 22; $i++) {
            $this->cliente(['tipo_documento' => 'DNI', 'numero_documento' => "456789{$i}", 'razon_social' => "Persona {$i}", 'condicion_pago_dias' => $i, 'ubigeo' => '040101', 'contacto_nombre' => null]);
        }
        $this->cliente(['razon_social' => '=1+1 Cervecería']);
        $this->como($this->admin);
        $nombres = fn (string $q) => array_column($this->pedir('GET', "/clientes?{$q}")->assertOk()->json('data'), 'razon_social');
        $this->assertSame(['=1+1 Cervecería'], $nombres('buscar=cerveceria'));
        $this->assertSame(['=1+1 Cervecería'], $nombres('buscar=huaman'));
        $this->assertSame(['Persona 15'], $nombres('buscar=45678915'));
        $this->assertSame(['=1+1 Cervecería'], $nombres('departamento=15'));
        $this->assertCount(10, $nombres('documento=DNI&por_pagina=10'));
        $this->assertSame(['=1+1 Cervecería', 'Persona 21'], array_slice($nombres('orden=plazo&direccion=desc&por_pagina=10'), 0, 2));
        $this->assertSame([], $nombres('estado=INACTIVO'));
        foreach (['orden=tenant_id', 'departamento=1%25', 'estado=OTRO', 'documento=CE'] as $malo) {
            $this->pedir('GET', "/clientes?{$malo}")->assertUnprocessable();
        }
        $texto = $this->leerExcel('/clientes/exportacion?departamento=15');
        $this->assertStringContainsString('Días de plazo', $texto);
        $this->assertStringContainsString('=1+1 Cervecería', $texto);
        $this->assertStringNotContainsString('Persona 1', $texto);
        $this->assertContains('EXPORTO', $this->auditoria());
    }

    #[Test]
    public function los_distritos_estan_completos_y_nadie_los_cambia(): void
    {
        $r = $this->como($this->persona('TALLER', 'Raúl'))->pedir('GET', '/ubigeos')->assertOk()->assertJsonCount(1893, 'data');
        $r->assertJsonPath('data.0', ['codigo' => '010101', 'departamento' => 'Amazonas', 'provincia' => 'Chachapoyas', 'distrito' => 'Chachapoyas']);
        $this->assertCount(25, array_unique(array_column($r->json('data'), 'departamento')));
        $this->assertSame('Ate, Lima, Lima', Ubigeo::find('150103')->completo());
        $this->expectException(QueryException::class);
        DB::table('ubigeo')->where('codigo', '150103')->update(['distrito' => 'Otro']);
    }

    private function leerExcel(string $ruta): string
    {
        $lector = new Reader;
        $lector->open($this->pedir('GET', $ruta)->assertOk()->baseResponse->getFile()->getPathname());
        $filas = [];
        foreach ($lector->getSheetIterator() as $hoja) {
            foreach ($hoja->getRowIterator() as $fila) {
                $filas[] = $fila->toArray();
            }
        }
        $lector->close();

        return json_encode($filas, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
