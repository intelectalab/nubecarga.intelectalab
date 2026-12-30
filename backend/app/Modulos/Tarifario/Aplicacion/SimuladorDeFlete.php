<?php

namespace App\Modulos\Tarifario\Aplicacion;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Tarifario\Dominio\CuentaDeFlete;
use App\Modulos\Tarifario\Dominio\ModeloDeTarifa;
use App\Modulos\Tarifario\Infraestructura\CatalogoDeTarifas;
use App\Modulos\Tarifario\Infraestructura\ListaDeCostos;
use App\Modulos\Tarifario\Infraestructura\ListaDeRecargos;
use App\Modulos\Tarifario\Infraestructura\ListaDeTarifas;

/** Cuánto cobrar por un flete y si alcanza para el costo (doc 11). No guarda nada. */
final class SimuladorDeFlete
{
    public function __construct(private readonly ListaDeTarifas $tarifas, private readonly ListaDeRecargos $recargos, private readonly ListaDeCostos $costos, private readonly CatalogoDeTarifas $catalogo) {}

    /**
     * @param  array{unidad: string, tipo_carga: string, cliente_id: ?string, peso_kg: ?int, cantidad: ?int, precio_centimos: ?int, costo_km_centimos: ?int, vuelve_vacio: bool, recargos: list<array{tipo: string, horas: ?int}>}  $datos  ya validados
     * @param  bool  $veCosto  sin este permiso solo se dice si alcanza, sin cifras
     */
    public function simular(string $rutaId, int $km, array $datos, bool $veCosto, string $dia): array
    {
        $flete = $this->flete($rutaId, $km, $datos, $dia);
        if (! isset($flete['monto'])) {
            return ['flete' => $flete, 'cuenta' => null, 'alcanza' => null, 'costo' => null];
        }

        $recargos = $this->recargos($datos['recargos'], $flete['monto'], $dia);
        $cuenta = new CuentaDeFlete($flete['monto'], array_column($recargos, 'monto'));
        $porKm = ($veCosto ? $datos['costo_km_centimos'] : null) ?? ($this->costos->vigentes($dia)[$datos['unidad']] ?? null)?->precio_centimos;
        $kmACostear = CuentaDeFlete::kmACostear($km, $datos['vuelve_vacio']);
        $costo = $porKm === null ? null : $porKm * $kmACostear;

        return [
            'flete' => $flete,
            'cuenta' => ['recargos' => $recargos, 'subtotal' => $cuenta->subtotal, 'igv' => $cuenta->igv, 'total' => $cuenta->total, 'porcentaje_igv' => CuentaDeFlete::IGV],
            'alcanza' => $costo === null ? null : $cuenta->margen($costo) >= 0,
            'costo' => $costo === null || ! $veCosto ? null : ['por_km' => $porKm, 'km' => $kmACostear, 'monto' => $costo, 'margen' => $cuenta->margen($costo), 'porcentaje' => $cuenta->porcentaje($costo)],
        ];
    }

    /** Sin «monto» todavía no se puede calcular: no hay precio, o falta decir cuánta carga va. */
    private function flete(string $rutaId, int $km, array $datos, string $dia): array
    {
        if ($datos['precio_centimos'] !== null) {
            return ['origen' => 'MANUAL', 'monto' => $datos['precio_centimos']];
        }
        $tarifa = $this->tarifas->queSeCobra($rutaId, $datos['unidad'], $datos['tipo_carga'], $datos['cliente_id'], $dia);
        if ($tarifa === null) {
            return ['origen' => null];
        }
        $flete = [
            'origen' => $tarifa->ruta_id === null ? 'CUALQUIER_RUTA' : 'RUTA',
            'tarifa_id' => $tarifa->id, 'convenio' => $tarifa->cliente_nombre, 'modelo' => $tarifa->modelo->value, 'precio' => $tarifa->precio_centimos,
        ];
        $cantidad = match ($tarifa->modelo) {
            ModeloDeTarifa::Viaje => 1,
            ModeloDeTarifa::Kilometro => $km,
            ModeloDeTarifa::Tonelada => $datos['peso_kg'],
            default => $datos['cantidad'],
        };

        return $cantidad === null ? $flete : $flete + ['cantidad' => $cantidad, 'monto' => $tarifa->modelo->flete($tarifa->precio_centimos, $cantidad)];
    }

    /** @return list<array{tipo: string, nombre: string, forma: string, valor: int, horas: ?int, monto: int}> */
    private function recargos(array $pedidos, int $flete, string $dia): array
    {
        $vigentes = $this->recargos->vigentes($dia);

        return array_map(function (array $pedido) use ($vigentes, $flete): array {
            $nombre = $this->catalogo->recargos()[$pedido['tipo']]->nombre;
            $recargo = $vigentes[$pedido['tipo']] ?? throw new ErrorDeNegocio('RECARGO_SIN_PRECIO', "«{$nombre}» no tiene un precio vigente. Quítelo o pida al administrador que lo registre.", 422, 'recargos');
            $horas = $recargo->forma->value === 'HORA' ? $pedido['horas'] ?? 1 : null;

            return ['tipo' => $pedido['tipo'], 'nombre' => $nombre, 'forma' => $recargo->forma->value, 'valor' => $recargo->valor(), 'horas' => $horas, 'monto' => $recargo->forma->monto($recargo->valor(), $flete, $horas ?? 1)];
        }, $pedidos);
    }
}
