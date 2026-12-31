<?php

namespace Tests\Unit\Viajes;

use App\Modulos\Viajes\Dominio\MargenConTercero;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class MargenConTerceroTest extends TestCase
{
    /** Doc 20, caso I. */
    #[Test]
    public function solo_descuenta_lo_que_se_le_paga(): void
    {
        $this->assertSame(['monto' => 110000, 'porcentaje' => 21.15], MargenConTercero::de(520000, 410000));
        $this->assertSame(['monto' => -20000, 'porcentaje' => -5.0], MargenConTercero::de(400000, 420000));
        $this->assertNull(MargenConTercero::de(null, 410000));
        $this->assertNull(MargenConTercero::de(520000, null));
    }
}
