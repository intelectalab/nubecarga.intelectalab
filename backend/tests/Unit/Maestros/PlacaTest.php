<?php

namespace Tests\Unit\Maestros;

use App\Modulos\Maestros\Dominio\Placa;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PlacaTest extends TestCase
{
    #[Test]
    public function se_guarda_sin_guion_y_se_muestra_con_guion(): void
    {
        foreach (['v2j-841', 'V2J 841', ' V2J–841 ', 'V2J841'] as $escrita) {
            $this->assertSame('V2J841', Placa::normalizar($escrita));
        }
        $this->assertSame('V2J-841', Placa::mostrar('V2J841'));
    }

    #[Test]
    public function dice_que_tiene_de_malo(): void
    {
        $this->assertNull(Placa::problema('V2J841'));
        $this->assertNull(Placa::problema('ABC123'));
        $this->assertSame('La placa tiene 6 letras y números, y escribió 5.', Placa::problema('V2J84'));
        $this->assertStringContainsString('solo lleva letras y números', Placa::problema('V2J_41'));
        $this->assertStringContainsString('solo lleva letras y números', Placa::problema('ÑÑÑ123'));
        $this->assertStringContainsString('combina', Placa::problema('123456'));
        $this->assertStringContainsString('combina', Placa::problema('ABCDEF'));
        $this->assertNotNull(Placa::problema("V2J841\n"));
    }
}
