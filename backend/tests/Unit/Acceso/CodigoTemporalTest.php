<?php

namespace Tests\Unit\Acceso;

use App\Modulos\Acceso\Dominio\CodigoTemporal;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class CodigoTemporalTest extends TestCase
{
    /** Valores publicados en el RFC 6238, con sus últimos 6 dígitos. */
    #[Test]
    #[TestWith([59, '287082'])]
    #[TestWith([1111111109, '081804'])]
    #[TestWith([1234567890, '005924'])]
    #[TestWith([20000000000, '353130'])]
    public function coincide_con_el_estandar(int $hora, string $codigo): void
    {
        $secreto = CodigoTemporal::base32('12345678901234567890');
        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secreto);
        $this->assertSame($codigo, CodigoTemporal::calcular($secreto, CodigoTemporal::paso($hora)));
    }

    #[Test]
    public function acepta_un_reloj_algo_distinto_pero_no_uno_viejo(): void
    {
        $secreto = CodigoTemporal::secretoNuevo();
        $codigo = CodigoTemporal::calcular($secreto, 1000);
        $this->assertSame(1000, CodigoTemporal::pasoValido($secreto, $codigo, 1001 * 30));
        $this->assertNull(CodigoTemporal::pasoValido($secreto, $codigo, 1003 * 30));
    }
}
