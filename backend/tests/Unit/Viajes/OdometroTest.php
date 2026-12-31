<?php

namespace Tests\Unit\Viajes;

use App\Modulos\Viajes\Dominio\Odometro;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class OdometroTest extends TestCase
{
    #[Test]
    #[TestWith([412350, 413350, 988, 'VALIDADO_ODOMETRO', null])]
    #[TestWith([0, 1250, 1000, 'VALIDADO_ODOMETRO', null])]
    #[TestWith([0, 1251, 1000, 'SOSPECHOSO', 'KM_FUERA_DE_RANGO'])]
    #[TestWith([0, 750, 1000, 'VALIDADO_ODOMETRO', null])]
    #[TestWith([0, 749, 1000, 'SOSPECHOSO', 'KM_FUERA_DE_RANGO'])]
    #[TestWith([413350, 412350, 1000, 'SOSPECHOSO', 'ODOMETRO_IMPOSIBLE'])]
    #[TestWith([null, 5000, 1000, 'DECLARADO', 'SIN_ODOMETRO'])]
    #[TestWith([5000, null, 1000, 'DECLARADO', 'SIN_ODOMETRO'])]
    public function el_kilometraje_se_acepta_hasta_un_cuarto_de_diferencia(?int $inicial, ?int $final, int $km, string $nivel, ?string $motivo): void
    {
        $this->assertSame(['nivel_confianza' => $nivel, 'incluir_en_indicadores' => $motivo === null, 'motivo_exclusion' => $motivo], Odometro::evaluar($inicial, $final, $km));
    }

    #[Test]
    public function el_final_no_puede_ser_igual_ni_menor(): void
    {
        $this->assertTrue(Odometro::imposible(100, 100));
        $this->assertTrue(Odometro::imposible(100, 99));
        $this->assertFalse(Odometro::imposible(100, 101));
        $this->assertFalse(Odometro::imposible(null, 101));
    }
}
