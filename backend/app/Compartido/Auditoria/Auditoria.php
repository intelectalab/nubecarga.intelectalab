<?php

namespace App\Compartido\Auditoria;

use App\Compartido\Tenencia\ContextoTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Quién hizo qué, cuándo y desde dónde (doc 04). Nunca recibe contraseñas ni códigos. */
final class Auditoria
{
    public function __construct(private readonly ContextoTenant $contexto) {}

    public function registrar(
        string $accion,
        string $entidad,
        ?string $entidadId,
        ?string $usuarioId,
        ?array $antes = null,
        ?array $despues = null,
        ?Request $request = null,
    ): void {
        DB::table('log_auditoria')->insert([
            'id' => Str::ulid()->toRfc4122(),
            'tenant_id' => $this->contexto->idObligatorio(),
            'usuario_id' => $usuarioId,
            // El rol de ese momento: puede cambiar después.
            'rol_codigo' => $usuarioId === null ? null : DB::table('usuario')->join('rol', 'rol.id', '=', 'usuario.rol_id')->where('usuario.id', $usuarioId)->value('rol.codigo'),
            'fecha_hora' => now(),
            'entidad' => $entidad,
            'entidad_id' => $entidadId,
            'accion' => $accion,
            'valores_antes' => $antes === null ? null : json_encode($antes, JSON_THROW_ON_ERROR),
            'valores_despues' => $despues === null ? null : json_encode($despues, JSON_THROW_ON_ERROR),
            'ip' => $request?->ip(),
            'agente' => self::agente($request),
        ]);
    }

    public static function agente(?Request $request): ?string
    {
        return $request?->userAgent() === null ? null : mb_substr(mb_scrub($request->userAgent()), 0, 300);
    }
}
