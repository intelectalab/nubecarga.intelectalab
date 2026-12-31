<?php

namespace App\Modulos\Viajes\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Guias\Dominio\MotivoDeTraslado;
use App\Modulos\Viajes\Dominio\EstadoDeViaje;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** El centro del sistema: una ejecución de traslado (doc 05). En pantalla se llama «orden de viaje». */
class Viaje extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'viaje';

    /** Lo que se escribe. El precio, las capacidades, el número y el estado los pone el servidor. */
    public const DATOS = ['sucursal_id', 'cliente_id', 'ruta_id', 'origen_ubigeo', 'origen_direccion', 'destino_ubigeo', 'destino_direccion', 'tipo_carga', 'descripcion_carga', 'cantidad_declarada', 'unidad_medida', 'peso_canonico_kg',
        'vuelve_vacio', 'fecha_programada', 'fecha_fin_estimada', 'vehiculo_id', 'remolque_id', 'conductor_id', 'modalidad_servicio', 'tercero_id', 'costo_tercero_centimos',
        'remitente', 'remitente_tipo_documento', 'remitente_numero_documento', 'remitente_nombre', 'destinatario', 'destinatario_tipo_documento', 'destinatario_numero_documento', 'destinatario_nombre', 'bultos',
        'carga_propia', 'motivo_traslado', 'motivo_detalle', 'proveedor_tipo_documento', 'proveedor_numero_documento', 'proveedor_nombre', 'origen_sucursal_id', 'destino_sucursal_id'];

    protected $fillable = self::DATOS;

    protected $attributes = ['estado' => 'BORRADOR', 'moneda' => 'PEN', 'modalidad_servicio' => 'PROPIO', 'remitente' => 'CLIENTE', 'carga_propia' => false];

    protected $casts = [
        'numero' => 'integer', 'estado' => EstadoDeViaje::class, 'km' => 'integer', 'cantidad_declarada' => 'float', 'peso_canonico_kg' => 'integer', 'vuelve_vacio' => 'boolean',
        'fecha_programada' => 'immutable_datetime', 'fecha_fin_estimada' => 'immutable_datetime', 'programado_en' => 'datetime', 'anulado_en' => 'datetime',
        'carga_util_kg' => 'integer', 'carga_util_nominal_kg' => 'integer', 'flete_centimos' => 'integer', 'recargos' => 'array', 'subtotal_centimos' => 'integer', 'costo_tercero_centimos' => 'integer', 'documentos_relacionados' => 'array', 'remitente_sin_guia' => 'boolean', 'bultos' => 'integer',
        'carga_propia' => 'boolean', 'motivo_traslado' => MotivoDeTraslado::class,
    ];

    public function nombre(): string
    {
        return $this->numero === null ? 'Orden en borrador' : "Orden {$this->numero}";
    }

    /** Lo hace otro transportista: no ocupa unidad ni conductor propios. */
    public function esDeTercero(): bool
    {
        return $this->modalidad_servicio === 'TERCERIZADO';
    }

    /** Con su propia carga la empresa es remitente; con la de un cliente, transportista. */
    public function tipoDeGuia(): string
    {
        return $this->carga_propia ? 'REMITENTE' : 'TRANSPORTISTA';
    }

    /** «Traslado entre locales de la empresa», «Otros: muestras para una feria», o null. */
    public function motivo(): ?string
    {
        return implode(': ', array_filter([$this->motivo_traslado?->nombre(), $this->motivo_detalle])) ?: null;
    }

    /** «Agrícola Sur SAC (RUC 20…)», «el cliente», «la empresa», o null si todavía no se sabe. */
    public function parte(string $que): ?string
    {
        return match ($this->{$que}) {
            'CLIENTE' => 'el cliente',
            'EMPRESA' => 'la empresa',
            'OTRO' => "{$this->{"{$que}_nombre"}} ({$this->{"{$que}_tipo_documento"}} {$this->{"{$que}_numero_documento"}})",
            default => null,
        };
    }

    /**
     * Lo guardado, como lo espera la revisión.
     *
     * @param  array<string, mixed>  $cambios
     */
    public function paraRevisar(array $cambios = []): array
    {
        return $cambios + $this->only(self::DATOS) + [
            'unidad_tercero' => $this->esDeTercero() ? $this->configuracion : null, 'precio_centimos' => $this->origen_precio === 'MANUAL' ? $this->flete_centimos : null,
            'recargos' => array_map(fn (array $x) => ['tipo' => $x['tipo'], 'horas' => $x['horas'] ?? null], $this->recargos ?? []),
        ];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudDeFlete::class);
    }

    /** Quien está limitado a sucursales ve los de esas y los que registró (doc 17). */
    #[Scope]
    protected function visiblePara(Builder $consulta, Usuario $actor): void
    {
        if (! $actor->todas_las_sucursales) {
            $consulta->where(fn (Builder $c) => $c->where('viaje.creado_por', $actor->id)->orWhereIn('viaje.sucursal_id', $actor->sucursales()->pluck('sucursal.id')));
        }
    }
}
