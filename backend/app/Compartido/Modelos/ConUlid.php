<?php

namespace App\Compartido\Modelos;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Support\Str;

/** Identificador ULID (ordenado por fecha) escrito como uuid, el tipo de columna de PostgreSQL. */
trait ConUlid
{
    use HasUuids;

    public function newUniqueId(): string
    {
        return Str::ulid()->toRfc4122();
    }
}
