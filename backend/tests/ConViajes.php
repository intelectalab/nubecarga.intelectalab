<?php

namespace Tests;

use App\Modulos\Documentos\Infraestructura\DocumentoAdjunto;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** Flota, precios y órdenes para probar los viajes. Va junto con ConEmpresas. */
trait ConViajes
{
    protected function setUpTraits(): array
    {
        $this->travelTo(now()->parse('2027-03-10 12:00:00', 'America/Lima'));

        return parent::setUpTraits();
    }

    protected function en(?string $tenant, callable $hacer): mixed
    {
        return $this->contexto()->durante($tenant ?? $this->tenant, $hacer);
    }

    protected function ruta(?string $tenant = null, string $nombre = 'Lima a Arequipa'): string
    {
        return $this->en($tenant, fn () => Ruta::firstOrCreate(['nombre' => $nombre], ['origen_ubigeo' => '150103', 'destino_ubigeo' => '040103', 'km_reales' => 1000])->id);
    }

    protected function cliente(?string $tenant = null, string $nombre = 'Minera Sur SAC'): string
    {
        return $this->en($tenant, fn () => Cliente::firstOrCreate(['razon_social' => $nombre], ['tipo_documento' => 'DNI', 'numero_documento' => (string) random_int(10000000, 99999999), 'condicion_pago_dias' => 30])->id);
    }

    protected function tracto(?string $tenant = null, string $placa = 'V2J841'): string
    {
        return $this->en($tenant, fn () => Vehiculo::firstOrCreate(['placa' => $placa], ['tipo' => 'TRACTO', 'configuracion' => 'T3', 'propio' => true])->id);
    }

    protected function camion(int $carga = 8000, string $configuracion = 'C2', string $placa = 'C3A111'): string
    {
        return $this->en(null, fn () => Vehiculo::firstOrCreate(['placa' => $placa], ['tipo' => 'CAMION', 'configuracion' => $configuracion, 'propio' => true, 'carga_util_kg' => $carga])->id);
    }

    protected function carreta(?string $tenant = null, string $placa = 'R1T882', int $carga = 32000): string
    {
        return $this->en($tenant, fn () => Remolque::firstOrCreate(['placa' => $placa], ['tipo' => 'CARRETA', 'configuracion' => 'S3', 'carroceria' => 'PLATAFORMA', 'carga_util_kg' => $carga])->id);
    }

    protected function conductor(?string $tenant = null, string $nombres = 'Luis', ?string $licencia = '2028-01-01', ?string $sctr = '2028-01-01', string $categoria = 'A-IIIb'): string
    {
        return $this->en($tenant, function () use ($nombres, $licencia, $sctr, $categoria): string {
            if ($ya = Conductor::firstWhere('nombres', $nombres)) {
                return $ya->id;
            }
            $id = Conductor::create(['nombres' => $nombres, 'apellidos' => 'Paredes', 'tipo_documento' => 'DNI', 'numero_documento' => (string) random_int(10000000, 99999999)])->id;
            foreach (array_filter(['LICENCIA' => $licencia, 'SCTR' => $sctr]) as $tipo => $vence) {
                $this->documento('conductor', $id, $tipo, $vence, $tipo === 'LICENCIA' ? $categoria : null);
            }

            return $id;
        });
    }

    protected function documento(string $entidad, string $id, string $tipo, string $vence, ?string $categoria = null): void
    {
        DocumentoAdjunto::create(['entidad' => $entidad, 'entidad_id' => $id, 'tipo' => $tipo, 'numero' => '1', 'categoria' => $categoria, 'fecha_vencimiento' => $vence,
            'nombre_archivo' => 'x.pdf', 'ruta_s3' => uniqid('x', true), 'tipo_mime' => 'application/pdf', 'tamano_bytes' => 1, 'huella_sha256' => str_repeat('a', 64), 'subido_por' => DB::table('usuario')->value('id')]);
    }

    /** Tarifa S/ 4,800 por viaje y peligrosa 15 %. */
    protected function precios(): static
    {
        $this->como($this->admin);
        $desde = ['vigencia_desde' => '2027-03-10'];
        $this->pedir('POST', '/tarifas', $desde + ['ruta_id' => $this->ruta(), 'unidad' => 'T3S3', 'modelo' => 'VIAJE', 'precio_centimos' => 480000])->assertCreated();
        $this->pedir('POST', '/recargos', $desde + ['tipo' => 'PELIGROSA', 'forma' => 'PORCENTAJE', 'porcentaje_centesimos' => 1500])->assertCreated();

        return $this;
    }

    protected function carga(array $cambios = []): array
    {
        return $cambios + [
            'cliente_id' => $this->cliente(), 'ruta_id' => $this->ruta(), 'origen_ubigeo' => '150103', 'origen_direccion' => 'Av. Argentina 1200', 'destino_ubigeo' => '040103', 'destino_direccion' => 'Km 5 Variante',
            'tipo_carga' => 'GENERAL', 'descripcion_carga' => 'Cemento', 'cantidad_declarada' => 28, 'unidad_medida' => 'TM',
        ];
    }

    protected function datos(array $cambios = []): array
    {
        return $cambios + $this->carga() + [
            'salida' => '2027-03-11T05:00', 'fin' => '2027-03-13T18:00', 'vehiculo_id' => $this->tracto(), 'remolque_id' => $this->carreta(), 'conductor_id' => $this->conductor(),
            'programar' => true, 'subtotal_centimos' => 480000,
        ];
    }

    protected function programar(array $cambios = []): TestResponse
    {
        return $this->pedir('POST', '/viajes', $this->datos($cambios));
    }

    protected function solicitar(array $cambios = []): TestResponse
    {
        return $this->pedir('POST', '/solicitudes-flete', $this->carga($cambios) + ['fecha_requerida' => '2027-03-12']);
    }

    /** Otra unidad completa, para no chocar con la primera. */
    protected function otra(): array
    {
        return ['vehiculo_id' => $this->tracto(null, 'V9Z999'), 'remolque_id' => $this->carreta(null, 'R9Z999'), 'conductor_id' => $this->conductor(null, 'Pedro')];
    }
}
