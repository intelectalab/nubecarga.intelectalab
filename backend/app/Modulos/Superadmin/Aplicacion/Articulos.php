<?php

namespace App\Modulos\Superadmin\Aplicacion;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Sitio\Infraestructura\ImagenDelBlog;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Infraestructura\Modelos\Articulo;
use App\Modulos\Superadmin\Infraestructura\Modelos\Superadmin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Artículos del blog: se escriben como borrador y se publican ahora o en una fecha. */
final class Articulos
{
    public function __construct(private readonly Bitacora $bitacora) {}

    /** @param array<string, mixed> $datos */
    public function crear(array $datos, Superadmin $actor): string
    {
        return $this->enTransaccion(fn () => Articulo::create($datos + ['slug' => $this->direccionLibre($datos['titulo']), 'usuario_id' => $actor->id])->id);
    }

    /** @param array<string, mixed> $datos */
    public function guardar(string $id, array $datos, Superadmin $actor, Request $request): void
    {
        $this->enTransaccion(function () use ($id, $datos, $actor, $request): void {
            $a = $this->abrir($id);
            $a->fill($datos);
            // Una dirección que ya se publicó no cambia: hay enlaces compartidos que dejarían de abrir.
            if ($a->publicado_at === null && $a->isDirty('titulo')) {
                $a->slug = $this->direccionLibre($a->titulo, $id);
            }
            if ($a->estado === 'PUBLICADO') {
                $this->exigirCompleto($a);
            }
            if (! $a->isDirty()) {
                return;
            }
            $a->save();
            if ($a->estado === 'PUBLICADO') {
                $this->anotar($request, Accion::CambioArticulo, $actor, $a);
            }
        });
    }

    public function publicar(string $id, ?Carbon $fecha, Superadmin $actor, Request $request): void
    {
        $this->enTransaccion(function () use ($id, $fecha, $actor, $request): void {
            $a = $this->abrir($id);
            if ($a->situacion() === 'PUBLICADO') {
                throw new ErrorDeNegocio('YA_PUBLICADO', 'El artículo ya está publicado. Para cambiar su fecha, quítelo primero de la página.', 409);
            }
            $this->exigirCompleto($a);
            $a->update(['estado' => 'PUBLICADO', 'publicado_at' => $fecha ?? now()]);
            $this->anotar($request, Accion::PublicoArticulo, $actor, $a, $fecha ? 'Programado para el '.$fecha->copy()->setTimezone('America/Lima')->format('d/m/Y H:i') : null);
        });
    }

    public function retirar(string $id, Superadmin $actor, Request $request): void
    {
        $this->enTransaccion(function () use ($id, $actor, $request): void {
            $a = $this->abrir($id);
            if ($a->estado === 'BORRADOR') {
                return;
            }
            $a->update(['estado' => 'BORRADOR']);
            $this->anotar($request, Accion::RetiroArticulo, $actor, $a);
        });
    }

    public function archivar(string $id, Superadmin $actor, Request $request): void
    {
        $this->enTransaccion(function () use ($id, $actor, $request): void {
            $a = $this->abrir($id);
            if ($a->estado !== 'BORRADOR') {
                throw new ErrorDeNegocio('ARTICULO_PUBLICADO', 'El artículo está en la página. Quítelo de la página antes de archivarlo.', 409);
            }
            $a->delete();
            $this->anotar($request, Accion::ArchivoArticulo, $actor, $a);
        });
    }

    public function restaurar(string $id, Superadmin $actor, Request $request): void
    {
        $this->enTransaccion(function () use ($id, $actor, $request): void {
            $a = Articulo::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $a->restore();
            $this->anotar($request, Accion::RestauroArticulo, $actor, $a);
        });
    }

    public function ponerImagen(string $id, UploadedFile $archivo, string $texto, Superadmin $actor, Request $request): void
    {
        $this->abrir($id, false);
        // El archivo anterior se conserva: la página puede seguir mostrándolo un minuto más.
        $nombre = ImagenDelBlog::guardar($archivo);
        $this->cambiarImagen($id, $nombre, $texto, $actor, $request);
    }

    public function quitarImagen(string $id, Superadmin $actor, Request $request): void
    {
        $this->cambiarImagen($id, null, null, $actor, $request);
    }

    private function cambiarImagen(string $id, ?string $nombre, ?string $texto, Superadmin $actor, Request $request): void
    {
        $this->enTransaccion(function () use ($id, $nombre, $texto, $actor, $request): void {
            $a = $this->abrir($id);
            $a->update(['imagen' => $nombre, 'imagen_texto' => $texto]);
            if ($a->estado === 'PUBLICADO') {
                $this->anotar($request, Accion::CambioArticulo, $actor, $a, $nombre === null ? 'Quitó la imagen' : 'Cambió la imagen');
            }
        });
    }

    private function abrir(string $id, bool $bloquear = true): Articulo
    {
        return Articulo::when($bloquear, fn ($c) => $c->lockForUpdate())->findOrFail($id);
    }

    private function exigirCompleto(Articulo $a): void
    {
        $faltan = array_filter(['el resumen' => $a->resumen, 'el texto' => $a->cuerpo], fn (?string $v) => trim((string) $v) === '');
        if ($faltan !== []) {
            throw new ErrorDeNegocio('ARTICULO_INCOMPLETO', 'Falta escribir '.implode(' y ', array_keys($faltan)).' para que el artículo esté en la página.', 422);
        }
    }

    private function direccionLibre(string $titulo, ?string $menos = null): string
    {
        $base = trim(Str::limit(Str::slug($titulo, '-', 'es'), 140, ''), '-') ?: 'articulo';
        $ocupadas = Articulo::withTrashed()->where('slug', 'like', $base.'%')->when($menos, fn ($c) => $c->where('id', '<>', $menos))->pluck('slug')->all();
        for ($slug = $base, $n = 2; in_array($slug, $ocupadas, true); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    private function anotar(Request $request, Accion $accion, Superadmin $actor, Articulo $a, ?string $detalle = null): void
    {
        $this->bitacora->registrar($request, $accion, $actor->id, 'blog_articulo', $a->id, $a->titulo, $detalle);
    }

    private function enTransaccion(Closure $accion): mixed
    {
        return DB::connection('pgsql_plataforma')->transaction($accion);
    }
}
