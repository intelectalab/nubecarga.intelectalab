<?php

namespace App\Modulos\Sitio\Interfaz;

use App\Modulos\Sitio\Aplicacion\Blog;
use App\Modulos\Sitio\Aplicacion\ContenidoPublico;
use App\Modulos\Sitio\Infraestructura\ImagenDelBlog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class ContenidoController
{
    public function __construct(private readonly ContenidoPublico $contenido) {}

    public function ver(): JsonResponse
    {
        return new JsonResponse(['data' => $this->contenido->todo(), 'meta' => (object) []]);
    }

    public function legal(string $pagina): JsonResponse
    {
        return new JsonResponse(['data' => $this->contenido->legal($pagina) ?? abort(404), 'meta' => (object) []]);
    }

    public function blog(): JsonResponse
    {
        return new JsonResponse(['data' => Blog::entradas(), 'meta' => (object) []]);
    }

    public function articulo(string $slug): JsonResponse
    {
        return new JsonResponse(['data' => Blog::articulo($slug) ?? abort(404), 'meta' => (object) []]);
    }

    /** Solo la imagen de un artículo publicado: PostgreSQL no deja ver los demás. */
    public function imagen(string $nombre): Response
    {
        abort_unless(DB::table('blog_articulo')->where('imagen', $nombre)->exists(), 404);

        return new Response(ImagenDelBlog::leer($nombre) ?? abort(404), 200, ['Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=86400']);
    }
}
