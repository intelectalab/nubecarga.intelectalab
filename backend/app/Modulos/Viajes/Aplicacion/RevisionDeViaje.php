<?php

namespace App\Modulos\Viajes\Aplicacion;

use App\Compartido\Dinero;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Documentos\Dominio\TipoDeDocumento;
use App\Modulos\Documentos\Infraestructura\DocumentoAdjunto;
use App\Modulos\Maestros\Dominio\Placa;
use App\Modulos\Maestros\Infraestructura\ListaDeConductores;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use App\Modulos\Tarifario\Aplicacion\SimuladorDeFlete;
use App\Modulos\Tarifario\Infraestructura\Modelos\Cotizacion;
use App\Modulos\Viajes\Dominio\Combinacion;
use App\Modulos\Viajes\Dominio\MargenConTercero;
use App\Modulos\Viajes\Dominio\RequisitosDelConductor;
use App\Modulos\Viajes\Dominio\UnidadDeMedida;
use App\Modulos\Viajes\Infraestructura\Disponibilidad;
use App\Modulos\Viajes\Infraestructura\Modelos\TerceroTransportista;
use Carbon\CarbonImmutable;

/**
 * Lo que impide programar un viaje, lo que solo se avisa y cuánto se cobra (docs 07 y 19).
 * La pantalla la pide mientras se llena y se repite al guardar: una sola regla para los dos.
 */
final class RevisionDeViaje
{
    /** Los demás documentos solo advierten: decisión de la dueña, 29/12/2026. */
    private const QUE_ADVIERTEN = [TipoDeDocumento::Soat, TipoDeDocumento::Citv, TipoDeDocumento::Habilitacion];

    public function __construct(private readonly Disponibilidad $disponibilidad, private readonly ListaDeConductores $conductores, private readonly SimuladorDeFlete $simulador) {}

    /**
     * @param  array<string, mixed>  $datos  ya validados: Viaje::DATOS más unidad_tercero, precio_centimos y recargos
     * @param  Cotizacion|null  $acordada  si el viaje nace de una, su precio no se vuelve a calcular
     * @return array{combinacion: ?Combinacion, configuracion: ?string, carga_norma: ?int, impedimentos: list<array{campo: string, mensaje: string}>, avisos: list<string>, no_disponibles: array<string, array<string, string>>, precio: array}
     */
    public function revisar(Usuario $actor, array $datos, int $km, ?Cotizacion $acordada, ?string $viajeId): array
    {
        $hoy = now('America/Lima')->toDateString();
        [$salida, $fin] = [$datos['fecha_programada'], $datos['fecha_fin_estimada']];
        $conFechas = $salida !== null && $fin !== null && $fin > $salida;
        $diaFin = $conFechas ? $fin->setTimezone('America/Lima')->toDateString() : $hoy;
        $diaSalida = $salida?->setTimezone('America/Lima')->toDateString() ?? $hoy;

        $impedimentos = $avisos = [];
        $impide = function (string $campo, string $mensaje) use (&$impedimentos): void {
            $impedimentos[] = ['campo' => $campo, 'mensaje' => $mensaje];
        };
        if ($salida !== null && $diaSalida < $hoy) {
            $impide('fecha_programada', 'La salida no puede ser de un día que ya pasó.');
        }
        if ($salida !== null && $fin !== null && $fin <= $salida) {
            $impide('fecha_fin_estimada', 'El viaje debe terminar después de la salida.');
        }

        $ocupados = $conFechas ? $this->disponibilidad->ocupados($actor, $salida, $fin, $viajeId) : ['vehiculo_id' => [], 'remolque_id' => [], 'conductor_id' => []];
        // Los conductores que no pueden salir se marcan en la lista antes de elegirlos.
        $problemas = [];
        foreach ($this->conductores->activos()->get() as $c) {
            if ($lista = RequisitosDelConductor::problemas($c->licencia_vence, $c->sctr_vence, $hoy, max($diaFin, $hoy))) {
                $problemas[$c->id] = implode('. ', $lista);
            }
        }

        $vehiculo = $datos['vehiculo_id'] ? Vehiculo::find($datos['vehiculo_id']) : null;
        $remolque = $datos['remolque_id'] ? Remolque::find($datos['remolque_id']) : null;
        $conductor = $datos['conductor_id'] ? Conductor::find($datos['conductor_id']) : null;
        foreach (['vehiculo_id' => [$vehiculo, 'La unidad'], 'remolque_id' => [$remolque, 'La carreta']] as $campo => [$unidad, $que]) {
            if ($datos[$campo] && $unidad?->estado !== 'ACTIVO') {
                $impide($campo, "{$que} elegida no existe o está inactiva. Elija otra.");
            } elseif ($unidad && isset($ocupados[$campo][$unidad->id])) {
                $impide($campo, "{$que} ".Placa::mostrar($unidad->placa)." ya está ocupada {$ocupados[$campo][$unidad->id]}. Elija otra o cambie las fechas.");
            }
        }
        if ($datos['conductor_id'] && $conductor?->estado !== 'ACTIVO') {
            $impide('conductor_id', 'El conductor elegido no existe o está inactivo. Elija otro.');
        } elseif ($conductor) {
            if (isset($ocupados['conductor_id'][$conductor->id])) {
                $impide('conductor_id', "{$conductor->nombreCompleto()} ya está ocupado {$ocupados['conductor_id'][$conductor->id]}. Elija a otra persona o cambie las fechas.");
            }
            if (isset($problemas[$conductor->id])) {
                $impide('conductor_id', "{$conductor->nombreCompleto()} no puede salir: ".lcfirst($problemas[$conductor->id]).'. Actualice el documento en «Conductores» o elija a otra persona.');
            }
        }

        $esDeTercero = $datos['modalidad_servicio'] === 'TERCERIZADO';
        if ($datos['tercero_id'] && TerceroTransportista::whereKey($datos['tercero_id'])->value('estado') !== 'ACTIVO') {
            $impide('tercero_id', 'El transportista elegido no existe o está inactivo. Elija otro.');
        }

        $combinacion = $norma = null;
        // De un tercero solo se sabe con qué tipo de unidad irá.
        $configuracion = $esDeTercero ? $datos['unidad_tercero'] : null;
        if ($vehiculo) {
            if ($problema = Combinacion::problema($vehiculo->tipo, $remolque?->configuracion)) {
                $impide('remolque_id', $problema);
            } else {
                $combinacion = Combinacion::de($vehiculo->tipo, $vehiculo->configuracion, $vehiculo->carga_util_kg, $remolque?->configuracion, $remolque?->carga_util_kg);
                $configuracion = $combinacion->codigo;
            }
        }
        $norma = $configuracion === null ? null : $this->disponibilidad->cargaDeLaNorma($configuracion, $diaSalida);
        $peso = $datos['peso_canonico_kg'];
        if ($configuracion !== null && $peso !== null) {
            if ($combinacion && $peso > $combinacion->cargaUtilKg) {
                $impide('peso_canonico_kg', 'La carga ('.self::kg($peso).') supera la carga útil de la unidad ('.self::kg($combinacion->cargaUtilKg).'). Baje el peso o elija otra unidad.');
            } elseif ($norma !== null && $peso > $norma) {
                $avisos[] = 'La carga ('.self::kg($peso).') entra en la unidad, pero supera los '.self::kg($norma)." que la norma del MTC fija para {$configuracion}. Revise el riesgo de multa.";
            }
        }
        if ($configuracion !== null && $norma === null) {
            $avisos[] = "La combinación {$configuracion} no figura en la tabla de la norma del MTC. Confirme que puede circular así.";
        }
        if ($combinacion && $conductor) {
            $categoria = $this->conductores->buscar($conductor->id)->licencia_categoria;
            if (RequisitosDelConductor::categoriaInsuficiente($categoria, $combinacion->codigo)) {
                $impide('conductor_id', "La licencia {$categoria} de {$conductor->nombreCompleto()} no alcanza para {$combinacion->codigo}: hace falta A-IIIb o A-IIIc.");
            } elseif (RequisitosDelConductor::categoriaDudosa($categoria, $combinacion->codigo)) {
                $avisos[] = "La licencia {$categoria} de {$conductor->nombreCompleto()} solo permite camiones de hasta 12 toneladas de peso bruto. Confirme el de esta unidad.";
            }
        }
        if ($acordada && $configuracion !== null && $acordada->unidad !== $configuracion) {
            $avisos[] = "La cotización {$acordada->nombre()} se hizo para {$acordada->unidad} y la unidad elegida es {$configuracion}. El precio acordado no cambia.";
        }
        if ($acordada?->peso_kg !== null && $peso !== null && $peso > $acordada->peso_kg) {
            $avisos[] = "La cotización {$acordada->nombre()} se hizo para ".self::kg($acordada->peso_kg).' y ahora son '.self::kg($peso).'. El precio acordado no cambia.';
        }
        array_push($avisos, ...$this->documentosPorRevisar(array_filter([$vehiculo, $remolque]), $hoy, $diaFin));
        if ($datos['tipo_carga'] === 'PELIGROSA' && $conductor) {
            $avisos[] = 'Es carga peligrosa. Confirme que el conductor tiene su certificado MATPEL vigente: todavía no se registra en el sistema.';
        }

        $precio = $this->precio($datos, $configuracion, $km, $acordada, $diaSalida);
        $costo = $esDeTercero ? $datos['costo_tercero_centimos'] : null;
        if ($costo !== null && $precio['subtotal'] !== null && $costo >= $precio['subtotal']) {
            $avisos[] = 'Al transportista se le paga '.Dinero::escrito($costo).' y al cliente se le cobra '.Dinero::escrito($precio['subtotal']).': el viaje no deja ganancia.';
        }

        return [
            'combinacion' => $combinacion, 'configuracion' => $configuracion, 'carga_norma' => $norma, 'impedimentos' => $impedimentos, 'avisos' => $avisos,
            'no_disponibles' => ['conductor_id' => $ocupados['conductor_id'] + array_map(lcfirst(...), $problemas)] + $ocupados,
            // Con un tercero no se cuenta el costo de la flota propia.
            'precio' => ['simulacion' => $esDeTercero ? null : $precio['simulacion'], 'margen_tercero' => MargenConTercero::de($precio['subtotal'], $costo)] + $precio,
        ];
    }

    /** @param array<Vehiculo|Remolque> $unidades */
    private function documentosPorRevisar(array $unidades, string $hoy, string $fin): array
    {
        $enUso = DocumentoAdjunto::whereIn('entidad_id', array_map(fn ($u) => $u->id, $unidades))->whereNull('archivado_en')->get();
        $avisos = [];
        foreach ($unidades as $u) {
            foreach (self::QUE_ADVIERTEN as $tipo) {
                if ($tipo === TipoDeDocumento::Soat && $u instanceof Remolque) {
                    continue; // La carreta no lleva SOAT propio.
                }
                $vence = $enUso->first(fn (DocumentoAdjunto $d) => $d->entidad_id === $u->id && $d->tipo === $tipo);
                $dia = $vence?->fecha_vencimiento?->toDateString();
                $placa = Placa::mostrar($u->placa);
                if ($vence === null) {
                    $avisos[] = "{$placa} no tiene registrado: {$tipo->nombre()}.";
                } elseif ($dia !== null && $dia < $fin) {
                    $avisos[] = "{$tipo->nombre()} de {$placa} ".($dia < $hoy ? 'venció' : 'vence').' el '.implode('/', array_reverse(explode('-', $dia))).($dia < $hoy ? '.' : ', antes de que termine el viaje.');
                }
            }
        }

        return $avisos;
    }

    /** Sin «subtotal» todavía no hay precio y «falta» dice qué escribir; la carga propia no se cobra. La tarifa es la que rige el día de la salida. */
    private function precio(array $datos, ?string $unidad, int $km, ?Cotizacion $acordada, string $dia): array
    {
        if ($datos['carga_propia']) {
            return ['origen' => null, 'cotizacion' => null, 'tarifa_id' => null, 'flete' => null, 'recargos' => [], 'subtotal' => null, 'simulacion' => null, 'falta' => null];
        }
        if ($acordada) {
            return ['origen' => 'COTIZACION', 'cotizacion' => $acordada->nombre(), 'tarifa_id' => $acordada->tarifa_id, 'flete' => $acordada->flete_centimos, 'recargos' => $acordada->recargos, 'subtotal' => $acordada->subtotal_centimos, 'simulacion' => null, 'falta' => null];
        }
        $vacio = ['origen' => null, 'cotizacion' => null, 'tarifa_id' => null, 'flete' => null, 'recargos' => [], 'subtotal' => null, 'simulacion' => null];
        if ($unidad === null && $datos['precio_centimos'] === null) {
            return $vacio + ['falta' => ['campo' => $datos['modalidad_servicio'] === 'TERCERIZADO' ? 'unidad_tercero' : 'vehiculo_id', 'mensaje' => 'Elija la unidad para calcular el flete.']];
        }
        $medida = UnidadDeMedida::tryFrom((string) $datos['unidad_medida']);
        $s = $this->simulador->simular($datos['ruta_id'], $km, [
            'unidad' => $unidad ?? '', 'tipo_carga' => $datos['tipo_carga'], 'cliente_id' => $datos['cliente_id'], 'peso_kg' => $datos['peso_canonico_kg'],
            'cantidad' => in_array($medida, [UnidadDeMedida::Paleta, UnidadDeMedida::Bulto], true) ? (int) $datos['cantidad_declarada'] : null,
            'precio_centimos' => $datos['precio_centimos'], 'costo_km_centimos' => null, 'vuelve_vacio' => $datos['vuelve_vacio'], 'recargos' => $datos['recargos'],
        ], true, $dia);
        $modelo = $s['flete']['modelo'] ?? null;
        // Las paletas no se cobran con una tarifa por bulto, ni al revés.
        $otraMedida = ($modelo === 'PALETA' && $medida !== UnidadDeMedida::Paleta) || ($modelo === 'BULTO' && $medida !== UnidadDeMedida::Bulto);
        $falta = match (true) {
            $s['flete']['origen'] === null => ['campo' => 'precio_centimos', 'mensaje' => "No hay tarifa para esta ruta con {$unidad}. Escriba el precio del flete."],
            $otraMedida => ['campo' => 'unidad_medida', 'mensaje' => 'Esta tarifa se cobra por '.mb_strtolower($modelo).'. Declare la carga en '.mb_strtolower($modelo).'s, o escriba el precio.'],
            $s['cuenta'] === null => ['campo' => 'peso_canonico_kg', 'mensaje' => 'Esta tarifa se cobra por tonelada. Escriba el peso de la carga.'],
            default => null,
        };
        if ($falta) {
            return $vacio + ['falta' => $falta];
        }

        return [
            'origen' => $s['flete']['origen'] === 'MANUAL' ? 'MANUAL' : 'TARIFA', 'cotizacion' => null, 'tarifa_id' => $s['flete']['tarifa_id'] ?? null,
            'flete' => $s['flete']['monto'], 'recargos' => $s['cuenta']['recargos'], 'subtotal' => $s['cuenta']['subtotal'], 'simulacion' => $s, 'falta' => null,
        ];
    }

    private static function kg(int $kilos): string
    {
        return number_format($kilos).' kg';
    }

    /** De «2027-03-10T05:00», hora del Perú. */
    public static function momento(?string $local): ?CarbonImmutable
    {
        return $local === null ? null : CarbonImmutable::createFromFormat('Y-m-d\TH:i', $local, 'America/Lima')->startOfMinute()->utc();
    }
}
