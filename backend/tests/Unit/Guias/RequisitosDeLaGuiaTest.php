<?php

namespace Tests\Unit\Guias;

use App\Modulos\Guias\Dominio\RequisitosDeLaGuia;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RequisitosDeLaGuiaTest extends TestCase
{
    private const COMPLETA = [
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
        $this->assertCount(1, RequisitosDeLaGuia::avisos(['carga' => ['bultos' => null]]));
    }
}
