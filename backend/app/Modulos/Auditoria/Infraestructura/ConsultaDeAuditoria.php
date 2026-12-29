<?php

namespace App\Modulos\Auditoria\Infraestructura;

use App\Compartido\Http\Lista;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Auditoria\Dominio\Accion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

final class ConsultaDeAuditoria
{
    public const ORDENES = ['fecha' => 'log_auditoria.fecha_hora', 'usuario' => 'usuario.nombre'];

    /** @param array{buscar?: ?string, usuario?: ?string, grupo?: ?string, desde?: ?string, hasta?: ?string, orden?: ?string, direccion?: ?string} $filtros */
    public function consulta(Usuario $actor, array $filtros): Builder
    {
        $consulta = $this->visible($actor)->select('log_auditoria.*')->with('usuario')
            ->leftJoin('usuario', 'usuario.id', '=', 'log_auditoria.usuario_id');

        if ($id = $filtros['usuario'] ?? null) {
            // Lo que hizo y también lo que le hicieron.
            $consulta->where(fn (Builder $c) => $c->where('log_auditoria.usuario_id', $id)
                ->orWhere(fn (Builder $c) => $c->where('entidad', 'usuario')->where('entidad_id', $id)));
        }
        if ($grupo = $filtros['grupo'] ?? null) {
            $grupo === 'SUCURSALES'
                ? $consulta->where('entidad', 'sucursal')
                : $consulta->where(fn (Builder $c) => $c->whereIn('accion', Accion::delGrupo($grupo))
                    ->when($grupo === 'PERMISOS', fn (Builder $c) => $c->orWhere(fn (Builder $c) => $c->where('accion', 'MODIFICO')->where('entidad', 'usuario'))));
        }
        if ($desde = $filtros['desde'] ?? null) {
            $consulta->where('fecha_hora', '>=', Carbon::parse($desde, 'America/Lima')->startOfDay()->utc());
        }
        if ($hasta = $filtros['hasta'] ?? null) {
            $consulta->where('fecha_hora', '<', Carbon::parse($hasta, 'America/Lima')->addDay()->startOfDay()->utc());
        }
        Lista::buscar($consulta, $filtros['buscar'] ?? null, ["coalesce(usuario.nombre, '')", "coalesce(usuario.email, '')", "coalesce(valores_antes ->> 'nombre', '')", "coalesce(valores_despues ->> 'nombre', '')"]);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'fecha'], $filtros['direccion'] ?? 'desc', 'log_auditoria.id');

        return $consulta;
    }

    public function resumen(Usuario $actor): array
    {
        $hoy = fn () => $this->visible($actor)->where('fecha_hora', '>=', now('America/Lima')->startOfDay()->utc());

        return [
            'eventos' => $hoy()->count(),
            'personas' => $hoy()->distinct()->count('usuario_id'),
            'criticas' => $hoy()->whereIn('accion', Accion::CRITICAS)->count(),
            'sin_permiso' => $hoy()->where('accion', 'INTENTO_SIN_PERMISO')->count(),
            'desde' => $this->visible($actor)->min('fecha_hora'),
        ];
    }

    /** Un administrador limitado a sucursales solo ve lo que hicieron las personas de esas sucursales. */
    private function visible(Usuario $actor): Builder
    {
        return Evento::query()->when(! $actor->todas_las_sucursales,
            fn (Builder $c) => $c->whereIn('log_auditoria.usuario_id', Usuario::query()->visiblePara($actor)->select('usuario.id')));
    }
}
