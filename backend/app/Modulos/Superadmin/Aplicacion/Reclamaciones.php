<?php

namespace App\Modulos\Superadmin\Aplicacion;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Infraestructura\EnviarRespuestaDeReclamacion;
use App\Modulos\Superadmin\Infraestructura\Modelos\Reclamacion;
use App\Modulos\Superadmin\Infraestructura\Modelos\Superadmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class Reclamaciones
{
    public function __construct(private readonly Bitacora $bitacora) {}

    /** Se responde una sola vez: la respuesta es la constancia que puede pedir el Indecopi. */
    public function responder(string $id, string $texto, Superadmin $actor, Request $request): void
    {
        DB::connection('pgsql_plataforma')->transaction(function () use ($id, $texto, $actor, $request): void {
            $r = Reclamacion::lockForUpdate()->findOrFail($id);
            if ($r->respuesta !== null) {
                throw new ErrorDeNegocio('YA_RESPONDIDA', 'Esta hoja ya tiene respuesta y no se puede cambiar. Recargue la página para verla.', 409);
            }
            $r->update(['respuesta' => $texto, 'respondida_at' => now(), 'respondida_por' => $actor->id]);
            // La auditoría guarda el número de la hoja, no los datos de la persona.
            $this->bitacora->registrar($request, Accion::RespondioReclamacion, $actor->id, 'reclamacion', $r->id, 'Hoja N.° '.$r->numero());
        });
        EnviarRespuestaDeReclamacion::dispatch($id);
    }

    public function reenviar(string $id): void
    {
        $r = Reclamacion::findOrFail($id);
        if ($r->respuesta === null || $r->respuesta_enviada_at !== null) {
            throw new ErrorDeNegocio('NADA_QUE_ENVIAR', $r->respuesta === null ? 'Esta hoja todavía no tiene respuesta.' : 'La respuesta ya se envió. Recargue la página.', 409);
        }
        EnviarRespuestaDeReclamacion::dispatch($id);
    }
}
