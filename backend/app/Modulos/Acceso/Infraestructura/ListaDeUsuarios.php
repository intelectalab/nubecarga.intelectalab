<?php

namespace App\Modulos\Acceso\Infraestructura;

use App\Modulos\Acceso\Infraestructura\Modelos\Sesion;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class ListaDeUsuarios
{
    public const ORDENES = [
        'nombre' => 'usuario.nombre',
        'correo' => 'usuario.email',
        'rol' => 'rol.nombre',
        'ultimo_acceso' => 'usuario.ultimo_acceso',
        'estado' => 'usuario.estado',
    ];

    /** @param array{buscar?: ?string, rol?: ?string, sucursal?: ?string, estado?: ?string, acceso?: ?string, orden?: ?string, direccion?: ?string} $filtros */
    public function consulta(Usuario $actor, array $filtros): Builder
    {
        $consulta = Usuario::query()->select('usuario.*')->join('rol', 'rol.id', '=', 'usuario.rol_id')
            ->with('rol', 'sucursales')->withCount('sesionesAbiertas')->visiblePara($actor);

        if ($texto = trim($filtros['buscar'] ?? '')) {
            // Sin tildes ni mayúsculas: «perez» encuentra a «Pérez».
            $patron = '%'.addcslashes($texto, '\\%_').'%';
            $limpio = fn (string $x) => "translate(lower({$x}), 'áéíóúüñ', 'aeiouun')";
            $consulta->where(fn (Builder $c) => $c
                ->whereRaw($limpio('usuario.nombre').' LIKE '.$limpio('?'), [$patron])
                ->orWhereRaw($limpio('usuario.email').' LIKE '.$limpio('?'), [$patron]));
        }
        if ($rol = $filtros['rol'] ?? null) {
            $consulta->where('rol.codigo', $rol);
        }
        if ($estado = $filtros['estado'] ?? null) {
            $consulta->where('usuario.estado', $estado);
        }
        if ($sucursal = $filtros['sucursal'] ?? null) {
            $consulta->where(fn (Builder $c) => $c->where('usuario.todas_las_sucursales', true)
                ->orWhereHas('sucursales', fn (Builder $s) => $s->where('sucursal.id', $sucursal)));
        }
        match ($filtros['acceso'] ?? null) {
            'HOY' => $consulta->where('usuario.ultimo_acceso', '>=', now('America/Lima')->startOfDay()->utc()),
            'SEMANA' => $consulta->where('usuario.ultimo_acceso', '>=', now()->subDays(7)),
            'INACTIVO' => $consulta->where('usuario.ultimo_acceso', '<', now()->subDays(30)),
            'NUNCA' => $consulta->whereNull('usuario.ultimo_acceso'),
            default => null,
        };

        $columna = self::ORDENES[$filtros['orden'] ?? 'nombre'];
        $direccion = ($filtros['direccion'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        return $consulta->orderByRaw("{$columna} {$direccion} NULLS LAST")->orderBy('usuario.id');
    }

    public function resumen(Usuario $actor): array
    {
        $visibles = fn () => Usuario::query()->visiblePara($actor);
        $ultimo = $visibles()->whereNotNull('ultimo_acceso')->orderByDesc('ultimo_acceso')->first();

        return [
            'activos' => $visibles()->where('estado', 'ACTIVO')->count(),
            'roles' => $visibles()->where('estado', 'ACTIVO')->distinct()->count('rol_id'),
            'administradores' => $visibles()->where('estado', 'ACTIVO')->whereRelation('rol', 'codigo', 'ADMINISTRADOR')->count(),
            'ultimo_acceso' => $ultimo === null ? null : ['nombre' => $ultimo->nombre, 'fecha' => $ultimo->ultimo_acceso->toIso8601String()],
            'fallidos_24h' => DB::table('log_auditoria')->whereIn('accion', ['INGRESO_FALLIDO', 'INGRESO_EN_PAUSA'])
                ->where('tenant_id', $actor->tenant_id)->where('fecha_hora', '>=', now()->subDay())
                ->whereIn('usuario_id', $visibles()->select('usuario.id'))->count(),
            'sesiones_abiertas' => Sesion::whereNull('revocada_en')->where('vence', '>', now())
                ->whereIn('usuario_id', $visibles()->select('usuario.id'))->count(),
        ];
    }
}
