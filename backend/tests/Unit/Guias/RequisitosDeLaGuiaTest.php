<?php

namespace Tests\Unit\Guias;

use App\Modulos\Guias\Dominio\RequisitosDeLaGuia;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RequisitosDeLaGuiaTest extends TestCase
{
    private const COMPLETA = [
        'transportista' => ['registro_mtc' => '15M1'], 'documentos' => [['tipo' => '09', 'numero' => 'T001-1']], 'remitente_sin_guia' => false,
        'vehiculo' => ['placa' => 'V2J-841', 'habilitacion' => '1', 'carreta' => null, 'habilitacion_carreta' => null],
        'destinatario' => ['nombre' => 'X'], 'partida' => ['direccion' => 'A'], 'llegada' => ['direccion' => 'B'],
        'conductor' => ['nombre' => 'Luis Paredes', 'licencia' => 'Q1'], 'carga' => ['descripcion' => 'Cemento', 'bultos' => 14],
    ];

    #[Test]
    public function completa_no_le_falta_nada(): void
    {
        $this->assertSame([], RequisitosDeLaGuia::faltan(self::COMPLETA, '2027-03-11', '2027-03-11'));
        $this->assertSame([], RequisitosDeLaGuia::avisos(self::COMPLETA));
    }

    #[Test]
    public function dice_todo_lo_que_falta_a_la_vez(): void
    {
        $faltan = RequisitosDeLaGuia::faltan(['destinatario' => null, 'carga' => ['descripcion' => null, 'bultos' => null], 'conductor' => ['nombre' => 'Luis Paredes', 'licencia' => null]] + self::COMPLETA, '2027-03-10', '2027-03-11');
        $this->assertCount(4, $faltan);
        $this->assertStringContainsString('10/03/2027', $faltan[3]);
        $this->assertCount(1, RequisitosDeLaGuia::avisos(['carga' => ['bultos' => null]] + self::COMPLETA));
        $this->assertCount(2, RequisitosDeLaGuia::avisos(['transportista' => ['registro_mtc' => null], 'vehiculo' => ['placa' => 'A', 'habilitacion' => null, 'carreta' => 'B', 'habilitacion_carreta' => null]] + self::COMPLETA));
        // Ya en camino no se mira la fecha programada.
        $this->assertSame([], RequisitosDeLaGuia::faltan(self::COMPLETA, null, '2027-03-11'));
    }

    #[Test]
    public function exige_la_guia_del_remitente_o_el_comprobante_que_la_reemplaza(): void
    {
        $faltan = fn (array $tipos, bool $sinGuia) => RequisitosDeLaGuia::faltan(['documentos' => array_map(fn ($t) => ['tipo' => $t, 'numero' => 'X'], $tipos), 'remitente_sin_guia' => $sinGuia] + self::COMPLETA, '2027-03-11', '2027-03-11');
        $this->assertStringContainsString('Falta la guía del remitente', $faltan(['01'], false)[0]);
        $this->assertStringContainsString('comprobante', $faltan([], true)[0]);
        $this->assertCount(1, $faltan(['92', '91'], true)); // la cita del puerto no sustenta la carga
        $this->assertSame([], $faltan(['01'], true));
        $this->assertSame([], $faltan(['50', '92'], true));
        $this->assertSame([], $faltan(['09', '92'], false));
    }
}
