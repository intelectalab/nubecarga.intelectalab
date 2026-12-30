<?php

namespace App\Compartido\Excel;

use DateTimeInterface;

/** Una fecha sin hora, como un vencimiento. */
final readonly class Dia
{
    public function __construct(public ?DateTimeInterface $fecha) {}
}
