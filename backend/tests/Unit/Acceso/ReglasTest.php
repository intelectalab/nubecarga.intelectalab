<?php

namespace Tests\Unit\Acceso;

use App\Modulos\Acceso\Dominio\ReglaDeClave;
use App\Modulos\Acceso\Dominio\Ruc;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class ReglasTest extends TestCase
{
    #[Test]
    #[TestWith(['corta', 'Tiene 5 de los 12 caracteres que necesita.'])]
    #[TestWith(['aaaaaaaaaaaaaaaa', 'Repite muy pocos caracteres. Use al menos 5 distintos.'])]
    #[TestWith(['mrojas y su perro', 'No use su correo dentro de la contraseña.'])]
    #[TestWith(['Contraseña123456', 'Es muy fácil de adivinar. Pruebe con una frase de varias palabras.'])]
    #[TestWith(['camión rojo en Puno', null])]
    public function la_contrasena_explica_que_le_falta(string $clave, ?string $problema): void
    {
        $this->assertSame($problema, ReglaDeClave::problema($clave, 'mrojas@ejemplo.pe', 12, 128));
    }

    #[Test]
    public function el_ruc_comprueba_su_digito(): void
    {
        $this->assertTrue(Ruc::esValido('20131312955')); // SUNAT
        $this->assertFalse(Ruc::esValido('20131312956'));
        $this->assertFalse(Ruc::esValido('2013131295'));
        $this->assertFalse(Ruc::esValido('99131312955'));
    }
}
