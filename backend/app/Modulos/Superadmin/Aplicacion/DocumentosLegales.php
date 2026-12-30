<?php

namespace App\Modulos\Superadmin\Aplicacion;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Infraestructura\Modelos\DatoNegocio;
use App\Modulos\Superadmin\Infraestructura\Modelos\DocumentoLegal;
use App\Modulos\Superadmin\Infraestructura\Modelos\Superadmin;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Términos y privacidad por versiones: se prepara un borrador, se publica y el anterior queda reemplazado, sin borrarse. */
final class DocumentosLegales
{
    public const NOMBRES = ['TERMINOS' => 'Términos y condiciones', 'PRIVACIDAD' => 'Política de privacidad'];

    /** Lo que el texto base deja por llenar. Mientras quede uno, no se puede publicar. */
    public const POR_COMPLETAR = '[COMPLETAR';

    public function __construct(private readonly Bitacora $bitacora) {}

    /** Copia lo publicado o, si es el primero, parte del texto base con los datos del negocio. */
    public function crearBorrador(string $tipo, Superadmin $actor): string
    {
        $vigente = DocumentoLegal::where('tipo', $tipo)->where('estado', 'PUBLICADO')->first();
        try {
            return DocumentoLegal::create([
                'tipo' => $tipo,
                'titulo' => $vigente->titulo ?? self::NOMBRES[$tipo],
                'cuerpo' => $vigente->cuerpo ?? $this->textoBase($tipo),
                'usuario_id' => $actor->id,
            ])->id;
        } catch (UniqueConstraintViolationException) {
            throw new ErrorDeNegocio('YA_HAY_BORRADOR', 'Ya hay un borrador de este documento. Recargue la página y ábralo.', 409);
        }
    }

    /** @param array{titulo: string, cuerpo: string, cambio: ?string} $datos */
    public function guardar(string $id, array $datos): void
    {
        DB::connection('pgsql_plataforma')->transaction(fn () => $this->borrador($id)->update($datos));
    }

    public function publicar(string $id, bool $revisado, Superadmin $actor, Request $request): void
    {
        DB::connection('pgsql_plataforma')->transaction(function () use ($id, $revisado, $actor, $request): void {
            $d = $this->borrador($id);
            $faltan = substr_count($d->cuerpo, self::POR_COMPLETAR);
            if ($faltan > 0) {
                throw new ErrorDeNegocio('FALTA_COMPLETAR', ($faltan === 1 ? 'Queda 1 dato' : "Quedan {$faltan} datos").' por completar en el texto. Busque «[COMPLETAR» y escriba lo que falta.', 422);
            }
            DocumentoLegal::where('tipo', $d->tipo)->where('estado', 'PUBLICADO')->update(['estado' => 'REEMPLAZADO']);
            $d->update([
                'estado' => 'PUBLICADO',
                'version' => (int) DocumentoLegal::where('tipo', $d->tipo)->max('version') + 1,
                'revisado' => $revisado,
                'publicado_por' => $actor->id,
                'publicado_at' => now(),
            ]);
            $this->bitacora->registrar($request, Accion::PublicoLegal, $actor->id, 'documento_legal', $d->id, self::NOMBRES[$d->tipo],
                "Versión {$d->version}. ".($revisado ? 'Marcado como revisado por un abogado' : 'Sin revisión de un abogado'));
        });
    }

    public function descartar(string $id, Superadmin $actor, Request $request): void
    {
        DB::connection('pgsql_plataforma')->transaction(function () use ($id, $actor, $request): void {
            $d = $this->borrador($id);
            $d->update(['estado' => 'DESCARTADO']);
            $this->bitacora->registrar($request, Accion::DescartoBorrador, $actor->id, 'documento_legal', $d->id, self::NOMBRES[$d->tipo]);
        });
    }

    private function borrador(string $id): DocumentoLegal
    {
        $d = DocumentoLegal::lockForUpdate()->findOrFail($id);
        if ($d->estado !== 'BORRADOR') {
            throw new ErrorDeNegocio('YA_NO_ES_BORRADOR', 'Este texto ya no es un borrador y no se puede cambiar. Recargue la página.', 409);
        }

        return $d;
    }

    private function textoBase(string $tipo): string
    {
        $n = DatoNegocio::findOrFail(1);
        $o = fn (?string $valor, string $que) => $valor ?? self::POR_COMPLETAR.": {$que}]";

        return strtr(file_get_contents(__DIR__.'/../Infraestructura/Textos/'.strtolower($tipo).'.txt'), [
            "\r" => '',
            '{razon_social}' => $n->razon_social,
            '{ruc}' => $n->ruc,
            '{direccion}' => $o($n->direccion, 'dirección de la empresa'),
            '{correo}' => $o($n->correo, 'correo de contacto'),
        ]);
    }
}
