<?php

namespace App\Modulos\Tarifario\Aplicacion;

use App\Compartido\Dinero;
use App\Compartido\Pdf\DocumentoPdf;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Tarifario\Dominio\EstadoDeCotizacion;
use App\Modulos\Tarifario\Dominio\ModeloDeTarifa;
use App\Modulos\Tarifario\Infraestructura\CatalogoDeTarifas;
use App\Modulos\Tarifario\Infraestructura\LogoDeEmpresa;
use App\Modulos\Tarifario\Infraestructura\Modelos\Cotizacion;
use App\Modulos\Tarifario\Infraestructura\Modelos\DatosDocumento;
use App\Modulos\Tarifario\Infraestructura\Modelos\Tarifa;
use Carbon\CarbonImmutable;

/**
 * Lo que recibe el cliente. Se arma con una lista cerrada de datos: el costo, el margen y el motivo de vender bajo costo no pasan por aquí.
 */
final class ArmadoDeCotizacion
{
    public function __construct(private readonly CatalogoDeTarifas $catalogo, private readonly LogoDeEmpresa $logos) {}

    /** Con los nombres escritos y no solo sus identificadores: así el documento no cambia aunque después cambie el cliente o la empresa. */
    public function contenido(Cotizacion $c, Usuario $prepara): array
    {
        $empresa = $prepara->tenant;
        $propios = DatosDocumento::first();
        $cliente = Cliente::withTrashed()->findOrFail($c->cliente_id);

        return [
            'empresa' => [
                'nombre' => $empresa->nombre(), 'razon_social' => $empresa->razon_social, 'ruc' => $empresa->ruc,
                'logo' => $propios?->logo_s3, 'direccion' => $propios?->direccion, 'telefono' => $propios?->telefono, 'correo' => $propios?->correo,
            ],
            'cliente' => ['nombre' => $cliente->razon_social, 'documento' => "{$cliente->tipo_documento} {$cliente->numero_documento}", 'atencion' => $cliente->contacto_nombre],
            'ruta' => Ruta::withTrashed()->whereKey($c->ruta_id)->value('nombre'),
            'unidad' => $c->unidad,
            'carga' => $this->catalogo->cargas()[$c->tipo_carga],
            'peso' => $c->peso_kg === null ? null : self::toneladas($c->peso_kg),
            'detalle' => $c->detalle_carga,
            'lineas' => $this->lineas($c),
            'subtotal' => $c->subtotal_centimos, 'porcentaje_igv' => $c->porcentaje_igv, 'igv' => $c->igv_centimos, 'total' => $c->total_centimos,
            'condiciones' => $c->condiciones,
            'preparada_por' => $prepara->nombre,
        ];
    }

    /** Una emitida sale de lo guardado; un borrador se arma con lo de ahora y lleva la marca de borrador. */
    public function pdf(Cotizacion $c, Usuario $actor): string
    {
        $contenido = $c->documento ?? $this->contenido($c, $actor);
        $nombre = $c->nombre();

        return DocumentoPdf::desde(view('tarifario-pdf::cotizacion', $contenido + [
            'numero' => $c->numero === null ? null : $nombre,
            'fecha' => self::fechaLarga(($c->emitida_en ?? now())->setTimezone('America/Lima')->toDateString()),
            'valida' => self::fechaLarga($c->valida_hasta),
            'logo' => $this->logos->incrustado($contenido['empresa']['logo']),
        ])->render(), "Cotización {$nombre}", $c->numero === null ? 'Borrador, sin validez' : "{$contenido['empresa']['razon_social']}, RUC {$contenido['empresa']['ruc']}. {$nombre}");
    }

    /** «COT-0042.pdf» */
    public static function archivo(Cotizacion $c): string
    {
        return ($c->numero === null ? 'borrador' : EstadoDeCotizacion::numero($c->numero)).'.pdf';
    }

    /** «29 de enero de 2027» */
    public static function fechaLarga(string $dia): string
    {
        return CarbonImmutable::parse($dia)->locale('es')->isoFormat('D [de] MMMM [de] YYYY');
    }

    /** @return list<array{concepto: string, detalle: ?string, monto: int}> */
    private function lineas(Cotizacion $c): array
    {
        $tarifa = $c->tarifa_id === null ? null : Tarifa::withTrashed()->findOrFail($c->tarifa_id);
        $lineas = [[
            'concepto' => $tarifa === null ? 'Flete' : 'Flete '.mb_strtolower($tarifa->modelo->nombre()),
            'detalle' => $tarifa === null || $tarifa->modelo === ModeloDeTarifa::Viaje ? null : Dinero::escrito($tarifa->precio_centimos).' × '.match ($tarifa->modelo) {
                ModeloDeTarifa::Tonelada => self::toneladas($c->peso_kg),
                ModeloDeTarifa::Kilometro => number_format($c->km).' km',
                ModeloDeTarifa::Paleta => number_format($c->cantidad).($c->cantidad === 1 ? ' paleta' : ' paletas'),
                default => number_format($c->cantidad).($c->cantidad === 1 ? ' bulto' : ' bultos'),
            },
            'monto' => $c->flete_centimos,
        ]];
        foreach ($c->recargos as $r) {
            $lineas[] = ['concepto' => "Recargo: {$r['nombre']}", 'monto' => $r['monto'], 'detalle' => match ($r['forma']) {
                'PORCENTAJE' => rtrim(rtrim(sprintf('%d.%02d', intdiv($r['valor'], 100), $r['valor'] % 100), '0'), '.').' % del flete',
                'HORA' => Dinero::escrito($r['valor'])." × {$r['horas']} ".($r['horas'] === 1 ? 'hora' : 'horas'),
                default => null,
            }];
        }

        return $lineas;
    }

    /** «28 toneladas», «28.5 toneladas» */
    private static function toneladas(int $kg): string
    {
        $n = rtrim(rtrim(sprintf('%d.%03d', intdiv($kg, 1000), $kg % 1000), '0'), '.');

        return $n.($kg === 1000 ? ' tonelada' : ' toneladas');
    }
}
