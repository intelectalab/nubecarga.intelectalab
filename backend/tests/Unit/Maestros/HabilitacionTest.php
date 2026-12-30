<?php

namespace Tests\Unit\Maestros;

use App\Modulos\Maestros\Dominio\Habilitacion;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class HabilitacionTest extends TestCase
{
    #[Test]
    #[TestWith(['2027-01-01', '2027-01-01', []])]
    #[TestWith(['2026-12-29', '2026-12-29', []])] // El día que vence todavía vale.
    #[TestWith(['2026-12-28', '2027-01-01', ['Licencia vencida']])]
    #[TestWith(['2027-01-01', '2026-12-28', ['SCTR vencido']])]
    #[TestWith([null, null, ['Falta la licencia', 'Falta el SCTR']])]
    #[TestWith(['2027-01-01', null, ['Falta el SCTR']])]
    public function sin_licencia_o_sctr_vigentes_no_esta_habilitado(?string $licencia, ?string $sctr, array $problemas): void
    {
        $this->assertSame($problemas, Habilitacion::problemas($licencia, $sctr, '2026-12-29'));
    }
}
