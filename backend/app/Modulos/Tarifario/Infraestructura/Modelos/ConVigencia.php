<?php

namespace App\Modulos\Tarifario\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use App\Modulos\Tarifario\Dominio\Vigencia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Lo común a tarifas, recargos y costos: rigen entre dos fechas y no se editan. La base solo deja cambiar la fecha final y anular.
 * El modelo dice en CLAVE para qué es: con la misma clave rige uno solo a la vez.
 */
trait ConVigencia
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected function initializeConVigencia(): void
    {
        $this->mergeFillable([...self::CLAVE, 'precio_centimos', 'vigencia_desde', 'vigencia_hasta', 'reemplaza_id', 'reemplaza_hasta', 'creada_por']);
        $this->mergeCasts(['precio_centimos' => 'integer', 'anulada_en' => 'datetime']);
        $this->attributes += ['moneda' => 'PEN'];
    }

    public function vigencia(): Vigencia
    {
        return new Vigencia($this->vigencia_desde, $this->vigencia_hasta);
    }

    /** @param array<string, ?string> $clave */
    public function scopeParaLoMismo(Builder $consulta, array $clave): void
    {
        foreach (self::CLAVE as $campo) {
            $consulta->where($this->qualifyColumn($campo), $clave[$campo] ?? null); // Un valor vacío busca los vacíos.
        }
    }

    public function scopeQueRigen(Builder $consulta, string $dia): void
    {
        [$desde, $hasta] = [$this->qualifyColumn('vigencia_desde'), $this->qualifyColumn('vigencia_hasta')];
        $consulta->whereNull($this->qualifyColumn('anulada_en'))->where($desde, '<=', $dia)
            ->where(fn (Builder $c) => $c->whereNull($hasta)->orWhere($hasta, '>=', $dia));
    }

    /** El estado sale de las fechas: nadie lo escribe ni hay que actualizarlo cada día. Lleva el día de hoy dos veces. */
    public static function sqlDeEstado(): string
    {
        $t = (new self)->getTable();

        return "CASE WHEN {$t}.anulada_en IS NOT NULL THEN 'ANULADA' WHEN {$t}.vigencia_desde > ? THEN 'PROGRAMADA' WHEN {$t}.vigencia_hasta < ? THEN 'CERRADA' ELSE 'VIGENTE' END";
    }
}
