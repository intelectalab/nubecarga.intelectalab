<?php

namespace App\Modulos\Tarifario\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use App\Modulos\Tarifario\Dominio\ModeloDeTarifa;
use App\Modulos\Tarifario\Dominio\Vigencia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Con cliente es un convenio. La base solo deja cambiar la fecha final y anular. */
class Tarifa extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'tarifa';

    /** Para qué es el precio. Con la misma clave rige una sola tarifa a la vez. */
    public const CLAVE = ['ruta_id', 'cliente_id', 'unidad', 'tipo_carga'];

    protected $fillable = [...self::CLAVE, 'modelo', 'precio_centimos', 'vigencia_desde', 'vigencia_hasta', 'reemplaza_id', 'reemplaza_hasta', 'creada_por'];

    protected $attributes = ['moneda' => 'PEN'];

    protected $casts = ['precio_centimos' => 'integer', 'modelo' => ModeloDeTarifa::class, 'anulada_en' => 'datetime'];

    public function vigencia(): Vigencia
    {
        return new Vigencia($this->vigencia_desde, $this->vigencia_hasta);
    }

    /** @param array<string, ?string> $clave */
    public function scopeParaLoMismo(Builder $consulta, array $clave): void
    {
        foreach (self::CLAVE as $campo) {
            $consulta->where("tarifa.{$campo}", $clave[$campo]); // Un valor vacío busca los vacíos.
        }
    }
}
