<?php

namespace Tests\Unit\Tarifario;

use App\Modulos\Tarifario\Dominio\CambioDePrecio;
use App\Modulos\Tarifario\Dominio\ModeloDeTarifa;
use App\Modulos\Tarifario\Dominio\Vigencia;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class PrecioTest extends TestCase
{
    #[Test]
    #[TestWith(['VIAJE', 480000, 1, 480000])]
    #[TestWith(['TONELADA', 12500, 28000, 350000])] // S/ 125 por 28 t
    #[TestWith(['TONELADA', 12550, 28450, 357048])] // 3,570.475: medio céntimo sube
    #[TestWith(['TONELADA', 1, 499, 0])]
    #[TestWith(['TONELADA', 1, 500, 1])]
    #[TestWith(['KILOMETRO', 450, 1012, 455400])]
    #[TestWith(['PALETA', 8000, 20, 160000])]
    #[TestWith(['BULTO', 350, 300, 105000])]
    public function el_flete_se_calcula_en_centimos_enteros(string $modelo, int $precio, int $cantidad, int $flete): void
    {
        $this->assertSame($flete, ModeloDeTarifa::from($modelo)->flete($precio, $cantidad));
    }

    #[Test]
    public function el_ejemplo_por_kilometro_usa_los_de_la_ruta(): void
    {
        $this->assertSame(1012, ModeloDeTarifa::Kilometro->cantidadDeEjemplo(1012));
        $this->assertSame(28000, ModeloDeTarifa::Tonelada->cantidadDeEjemplo(1012));
    }

    #[Test]
    #[TestWith(['2027-01-01', '2027-01-31', '2027-01-31', null, true])]
    #[TestWith(['2027-01-01', '2027-01-31', '2027-02-01', null, false])]
    #[TestWith(['2027-01-01', null, '2030-01-01', '2030-01-02', true])]
    #[TestWith(['2027-03-01', null, '2027-01-01', '2027-02-28', false])]
    public function los_dos_dias_del_borde_cuentan(string $desde, ?string $hasta, string $desde2, ?string $hasta2, bool $cruza): void
    {
        $this->assertSame($cruza, (new Vigencia($desde, $hasta))->cruza(new Vigencia($desde2, $hasta2)));
        $this->assertSame($cruza, (new Vigencia($desde2, $hasta2))->cruza(new Vigencia($desde, $hasta)));
    }

    #[Test]
    public function el_dia_anterior_respeta_meses_y_bisiestos(): void
    {
        $this->assertSame('2028-02-29', Vigencia::diaAntes('2028-03-01'));
        $this->assertSame('2026-12-31', Vigencia::diaAntes('2027-01-01'));
        $this->assertSame('01/03/2028', Vigencia::escrita('2028-03-01'));
    }

    #[Test]
    public function solo_se_compara_lo_que_se_cobra_igual(): void
    {
        $this->assertSame(6.7, CambioDePrecio::porcentaje(ModeloDeTarifa::Viaje, 450000, ModeloDeTarifa::Viaje, 480000));
        $this->assertSame(-10.0, CambioDePrecio::porcentaje(ModeloDeTarifa::Viaje, 100, ModeloDeTarifa::Viaje, 90));
        $this->assertNull(CambioDePrecio::porcentaje(ModeloDeTarifa::Viaje, 450000, ModeloDeTarifa::Tonelada, 12500));
    }
}
