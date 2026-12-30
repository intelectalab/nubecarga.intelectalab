<?php

namespace Tests\Unit\Documentos;

use App\Modulos\Documentos\Dominio\EstadoDeVencimiento;
use App\Modulos\Documentos\Dominio\TipoDeDocumento;
use App\Modulos\Maestros\Dominio\TipoDeUnidad;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class VencimientoTest extends TestCase
{
    #[Test]
    public function el_estado_cambia_en_los_dias_del_documento(): void
    {
        foreach ([[-1, 'VENCIDO'], [0, 'CRITICO'], [7, 'CRITICO'], [8, 'PROXIMO'], [30, 'PROXIMO'], [31, 'VIGENTE'], [null, 'VIGENTE']] as [$dias, $estado]) {
            $this->assertSame($estado, EstadoDeVencimiento::segun($dias)->value, "{$dias} días");
        }
        // El filtro de la lista y la etiqueta dicen lo mismo.
        for ($dias = -40; $dias <= 60; $dias++) {
            foreach (EstadoDeVencimiento::cases() as $e) {
                [$desde, $hasta] = $e->dias();
                $dentro = ($desde === null || $dias >= $desde) && ($hasta === null || $dias <= $hasta);
                $this->assertSame($dentro, EstadoDeVencimiento::segun($dias) === $e);
            }
        }
    }

    #[Test]
    public function la_carreta_no_lleva_soat(): void
    {
        $this->assertContains(TipoDeDocumento::Soat, TipoDeDocumento::de(TipoDeUnidad::Camion));
        $this->assertSame([TipoDeDocumento::Citv, TipoDeDocumento::Habilitacion, TipoDeDocumento::TarjetaDePropiedad], TipoDeDocumento::de(TipoDeUnidad::Carreta));
    }
}
