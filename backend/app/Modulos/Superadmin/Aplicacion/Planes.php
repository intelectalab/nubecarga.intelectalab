<?php

namespace App\Modulos\Superadmin\Aplicacion;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Infraestructura\Modelos\PlanVersion;
use App\Modulos\Superadmin\Infraestructura\Modelos\Superadmin;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class Planes
{
    public function __construct(private readonly Bitacora $bitacora) {}

    /**
     * Publica una versión nueva. `$desde` es la versión que la persona tenía en pantalla: si otra ya la cambió, no se pisa.
     *
     * @param  array<string, mixed>  $datos
     */
    public function cambiar(string $codigo, int $desde, array $datos, Superadmin $actor, Request $request): void
    {
        $cambiado = new ErrorDeNegocio('PLAN_CAMBIADO', 'Otra persona cambió este plan mientras usted lo editaba. Recargue la página y vuelva a hacer su cambio.', 409);
        $antes = PlanVersion::where('codigo', $codigo)->orderByDesc('version')->firstOrFail();
        if ($antes->version !== $desde) {
            throw $cambiado;
        }

        $nueva = new PlanVersion($datos + ['codigo' => $codigo, 'version' => $desde + 1, 'moneda' => 'PEN', 'usuario_id' => $actor->id]);
        $campos = ['nombre' => 'nombre', 'para' => 'a quién va dirigido', 'nota' => 'nota', 'incluye' => 'qué incluye', 'no_incluye' => 'qué no incluye', 'etiqueta' => 'etiqueta', 'precio_centimos' => 'precio', 'modalidad' => 'forma de cobro', 'precio_visible' => 'mostrar el precio'];
        $cambios = array_filter($campos, fn (string $c) => $nueva->$c !== $antes->$c, ARRAY_FILTER_USE_KEY);
        if ($cambios === []) {
            throw new ErrorDeNegocio('SIN_CAMBIOS', 'No cambió nada. Modifique algún dato o cierre la ventana.', 422);
        }

        try {
            DB::connection('pgsql_plataforma')->transaction(function () use ($nueva, $cambios, $actor, $request): void {
                $nueva->save();
                $this->bitacora->registrar($request, Accion::CambioPlan, $actor->id, 'plan_version', $nueva->id, $nueva->nombre, "Versión {$nueva->version}. Cambió: ".implode(', ', $cambios));
            });
        } catch (UniqueConstraintViolationException) {
            throw $cambiado;
        }
    }
}
