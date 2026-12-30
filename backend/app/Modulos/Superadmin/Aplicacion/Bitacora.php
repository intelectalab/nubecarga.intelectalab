<?php

namespace App\Modulos\Superadmin\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Infraestructura\Modelos\Evento;
use Illuminate\Http\Request;

/** Quién del equipo hizo qué y cuándo. Nunca recibe contraseñas ni códigos. */
final class Bitacora
{
    public function registrar(Request $request, Accion $accion, ?string $usuarioId, ?string $entidad = null, ?string $entidadId = null, ?string $sobre = null, ?string $detalle = null): void
    {
        Evento::create([
            'usuario_id' => $usuarioId,
            'fecha_hora' => now(),
            'accion' => $accion,
            'entidad' => $entidad,
            'entidad_id' => $entidadId,
            'sobre' => $sobre,
            'detalle' => $detalle,
            'ip' => $request->ip(),
            'agente' => Auditoria::agente($request),
        ]);
    }

    /** @return list<array<string, string|null>> lo que se hizo sobre un registro, de lo último a lo primero */
    public function historial(string $entidad, string $id): array
    {
        return Evento::with('usuario')->where('entidad', $entidad)->where('entidad_id', $id)->orderByDesc('fecha_hora')->orderByDesc('id')->limit(100)->get()
            ->map(fn (Evento $e) => [
                'id' => $e->id,
                'fecha' => $e->fecha_hora->toIso8601String(),
                'persona' => $e->usuario?->nombre,
                'accion' => $e->accion->nombre(),
                'detalle' => $e->detalle,
            ])->all();
    }
}
