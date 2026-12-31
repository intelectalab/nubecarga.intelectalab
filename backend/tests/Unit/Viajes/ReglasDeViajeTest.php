<?php

namespace Tests\Unit\Viajes;

use App\Modulos\Viajes\Dominio\Combinacion;
use App\Modulos\Viajes\Dominio\RequisitosDelConductor;
use App\Modulos\Viajes\Dominio\UnidadDeMedida;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class ReglasDeViajeTest extends TestCase
{
    #[Test]
    #[TestWith(['TRACTO', null, false])]
    #[TestWith(['TRACTO', 'S3', true])]
    #[TestWith(['TRACTO', 'R2', false])]
    #[TestWith(['CAMION', null, true])]
    #[TestWith(['CAMION', 'R2', true])]
    #[TestWith(['CAMION', 'S3', false])]
    public function que_se_puede_enganchar(string $tipo, ?string $carreta, bool $sePuede): void
    {
        $this->assertSame($sePuede, Combinacion::problema($tipo, $carreta) === null);
    }

    #[Test]
    public function el_tracto_carga_solo_en_la_carreta_y_el_camion_en_los_dos(): void
    {
        $t = Combinacion::de('TRACTO', 'T3', 9000, 'S3', 30000);
        $this->assertSame(['T3S3', 30000], [$t->codigo, $t->cargaUtilKg]);
        $c = Combinacion::de('CAMION', 'C3', 15000, 'R2', 10000);
        $this->assertSame(['C3R2', 25000], [$c->codigo, $c->cargaUtilKg]);
        $this->assertSame(8000, Combinacion::de('CAMION', 'C2', 8000, null, null)->cargaUtilKg);
    }

    /** D.S. 007-2016-MTC, artículo 9.1. */
    #[Test]
    #[TestWith(['A-IIb', 'T3S3', 'no'])]
    #[TestWith(['A-IIIa', 'T3S3', 'no'])]
    #[TestWith(['A-IIIb', 'T3S3', 'si'])]
    #[TestWith(['A-IIIc', 'C4', 'si'])]
    #[TestWith(['A-IIb', 'C3', 'no'])]
    #[TestWith(['A-IIb', 'C2', 'duda'])]
    #[TestWith(['A-IIb', 'C2R2', 'no'])]
    #[TestWith(['A-IIIb', 'C2', 'si'])]
    public function la_licencia_debe_alcanzar_para_la_unidad(string $categoria, string $combinacion, string $espera): void
    {
        $this->assertSame($espera, match (true) {
            RequisitosDelConductor::categoriaInsuficiente($categoria, $combinacion) => 'no',
            RequisitosDelConductor::categoriaDudosa($categoria, $combinacion) => 'duda',
            default => 'si',
        });
    }

    #[Test]
    public function los_documentos_deben_durar_hasta_que_termine_el_viaje(): void
    {
        $this->assertSame([], RequisitosDelConductor::problemas('2027-03-15', '2027-03-15', '2027-03-10', '2027-03-15'));
        $this->assertSame(
            ['Su licencia vence el 14/03/2027, antes de que termine el viaje', 'Su SCTR venció el 09/03/2027'],
            RequisitosDelConductor::problemas('2027-03-14', '2027-03-09', '2027-03-10', '2027-03-15'),
        );
        $this->assertCount(2, RequisitosDelConductor::problemas(null, null, '2027-03-10', '2027-03-15'));
    }

    #[Test]
    public function solo_las_medidas_de_peso_dicen_cuantos_kilos_son(): void
    {
        $this->assertSame(28500, UnidadDeMedida::Tonelada->kilos(28.5, 1));
        $this->assertSame(1234, UnidadDeMedida::Tonelada->kilos(1.234, null));
        $this->assertSame(500, UnidadDeMedida::Kilo->kilos(500, null));
        $this->assertNull(UnidadDeMedida::Paleta->kilos(20, null));
        $this->assertSame(18000, UnidadDeMedida::Paleta->kilos(20, 18000));
    }
}
