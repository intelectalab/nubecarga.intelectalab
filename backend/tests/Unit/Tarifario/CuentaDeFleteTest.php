<?php

namespace Tests\Unit\Tarifario;

use App\Modulos\Tarifario\Dominio\CuentaDeFlete;
use App\Modulos\Tarifario\Dominio\FormaDeRecargo;
use App\Modulos\Tarifario\Dominio\ModeloDeTarifa;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class CuentaDeFleteTest extends TestCase
{
    #[Test]
    #[TestWith(['FIJO', 20000, 520000, 5, 20000])]
    #[TestWith(['HORA', 6000, 520000, 3, 18000])]
    #[TestWith(['PORCENTAJE', 1500, 520000, 9, 78000])] // 15 % de S/ 5,200
    #[TestWith(['PORCENTAJE', 1550, 333, 1, 52])] // 51.6 céntimos
    #[TestWith(['PORCENTAJE', 5000, 1, 1, 1])] // medio céntimo sube
    public function el_recargo_se_calcula_segun_como_se_cobra(string $forma, int $valor, int $flete, int $horas, int $monto): void
    {
        $this->assertSame($monto, FormaDeRecargo::from($forma)->monto($valor, $flete, $horas));
    }

    #[Test]
    public function suma_recargos_e_igv_y_compara_con_el_costo(): void
    {
        $c = new CuentaDeFlete(520000, [78000, 20000]);
        $this->assertSame([618000, 111240, 729240], [$c->subtotal, $c->igv, $c->total]);
        // El caso del doc 20: S/ 5,200 menos 1,000 km a S/ 4.38 deja S/ 820, el 15.8 %.
        $doc = new CuentaDeFlete(520000, []);
        $this->assertSame([82000, 15.8], [$doc->margen(438000), $doc->porcentaje(438000)]);
        $this->assertSame(-356000, $doc->margen(438 * CuentaDeFlete::kmACostear(1000, true)));
        $this->assertSame(1, (new CuentaDeFlete(3, []))->igv); // 0.54 céntimos
    }

    #[Test]
    #[TestWith(['VIAJE', 437999, 1000, 438, true])]
    #[TestWith(['VIAJE', 438000, 1000, 438, false])]
    #[TestWith(['VIAJE', 1, 1000, null, false])]
    #[TestWith(['KILOMETRO', 437, null, 438, true])]
    #[TestWith(['TONELADA', 1, 1000, 438, false])] // No se sabe cuánta carga va.
    public function avisa_la_tarifa_que_no_cubre_el_costo(string $modelo, int $precio, ?int $km, ?int $costo, bool $bajo): void
    {
        $this->assertSame($bajo, CuentaDeFlete::tarifaBajoCosto(ModeloDeTarifa::from($modelo), $precio, $km, $costo));
    }
}
