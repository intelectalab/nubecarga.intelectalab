<?php

namespace App\Modulos\Superadmin\Interfaz;

use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\Lista;
use App\Modulos\Sitio\Aplicacion\Blog;
use App\Modulos\Sitio\Dominio\Categoria;
use App\Modulos\Sitio\Infraestructura\ImagenDelBlog;
use App\Modulos\Superadmin\Aplicacion\Articulos;
use App\Modulos\Superadmin\Aplicacion\Bitacora;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Infraestructura\Modelos\Articulo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class BlogController
{
    private const ORDENES = ['titulo' => 'lower(titulo)', 'fecha' => 'publicado_at', 'cambio' => 'updated_at'];

    private const ESTADOS = ['BORRADOR' => 'Borrador', 'PROGRAMADO' => 'Programado', 'PUBLICADO' => 'Publicado', 'ARCHIVADO' => 'Archivado'];

    public function __construct(private readonly Articulos $articulos, private readonly Bitacora $bitacora) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->consulta($filtros), $filtros, $this->fila(...));
    }

    public function ver(string $id): JsonResponse
    {
        $a = Articulo::withTrashed()->findOrFail($id);

        return $this->responder($this->fila($a) + ['resumen' => $a->resumen, 'cuerpo' => $a->cuerpo, 'imagen' => $a->imagen, 'imagen_texto' => $a->imagen_texto, 'historial' => $this->bitacora->historial('blog_articulo', $id)]);
    }

    public function crear(Request $request): JsonResponse
    {
        return $this->responder(['id' => $this->articulos->crear($this->datos($request), $request->attributes->get('superadmin'))], 201);
    }

    public function guardar(Request $request, string $id): JsonResponse
    {
        $this->articulos->guardar($id, $this->datos($request), $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function publicar(Request $request, string $id): JsonResponse
    {
        $fecha = $request->validate(['fecha' => ['nullable', 'date_format:Y-m-d\TH:i']], ['fecha.date_format' => 'Elija el día y la hora.'])['fecha'] ?? null;
        $fecha = $fecha === null ? null : Carbon::createFromFormat('Y-m-d\TH:i', $fecha, 'America/Lima')->startOfMinute()->utc();
        if ($fecha?->isPast()) {
            return new JsonResponse(['error' => ['codigo' => 'FECHA_PASADA', 'mensaje' => 'Esa fecha ya pasó. Elija una posterior o publique ahora.', 'campo' => 'fecha']], 422);
        }
        $this->articulos->publicar($id, $fecha, $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function retirar(Request $request, string $id): JsonResponse
    {
        $this->articulos->retirar($id, $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function archivar(Request $request, string $id): JsonResponse
    {
        $this->articulos->archivar($id, $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function restaurar(Request $request, string $id): JsonResponse
    {
        $this->articulos->restaurar($id, $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function verImagen(string $id): Response
    {
        $nombre = Articulo::withTrashed()->findOrFail($id)->imagen ?? abort(404);

        return new Response(ImagenDelBlog::leer($nombre) ?? abort(404), 200, ['Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function ponerImagen(Request $request, string $id): JsonResponse
    {
        $datos = $request->validate(['imagen' => ['required', 'file'], 'imagen_texto' => ['required', 'string', 'max:200']], attributes: ['imagen_texto' => 'qué muestra la imagen']);
        $this->articulos->ponerImagen($id, $datos['imagen'], trim($datos['imagen_texto']), $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function quitarImagen(Request $request, string $id): JsonResponse
    {
        $this->articulos->quitarImagen($id, $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function exportar(Request $request): BinaryFileResponse
    {
        $consulta = $this->consulta($this->filtros($request));
        $this->bitacora->registrar($request, Accion::Exporto, $request->attributes->get('superadmin')->id, sobre: 'Blog');
        $filas = (function () use ($consulta) {
            foreach ($consulta->lazy(200) as $a) {
                $estado = $a->situacion();
                yield [$a->titulo, $a->categoria->nombre(), new Marca(self::ESTADOS[$estado], $estado === 'PUBLICADO' ? 'ok' : 'neutro'), $a->publicado_at?->setTimezone('America/Lima'), $a->updated_at->setTimezone('America/Lima'), $a->resumen];
            }
        })();

        return LibroExcel::descargar('blog-'.now('America/Lima')->format('Y-m-d').'.xlsx', 'Artículos del blog', 'Superadmin, '.now('America/Lima')->format('d/m/Y H:i').'.',
            ['Título' => 56, 'Tema' => 14, 'Estado' => 15, 'Publicación' => 20, 'Último cambio' => 20, 'Resumen' => 70], $filas);
    }

    private function consulta(array $filtros): Builder
    {
        $estado = $filtros['estado'] ?? null;
        $consulta = Articulo::query()
            ->when($estado === 'ARCHIVADO', fn (Builder $c) => $c->onlyTrashed())
            ->when($estado === 'BORRADOR', fn (Builder $c) => $c->where('estado', 'BORRADOR'))
            ->when($estado === 'PROGRAMADO', fn (Builder $c) => $c->where('estado', 'PUBLICADO')->where('publicado_at', '>', now()))
            ->when($estado === 'PUBLICADO', fn (Builder $c) => $c->where('estado', 'PUBLICADO')->where('publicado_at', '<=', now()))
            ->when($filtros['categoria'] ?? null, fn (Builder $c, string $x) => $c->where('categoria', $x));
        Lista::buscar($consulta, $filtros['buscar'] ?? null, ['titulo', "coalesce(resumen, '')"]);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'cambio'], $filtros['direccion'] ?? 'desc', 'id');

        return $consulta;
    }

    private function fila(Articulo $a): array
    {
        $estado = $a->situacion();

        return [
            'id' => $a->id,
            'titulo' => $a->titulo,
            'slug' => $a->slug,
            'categoria' => ['codigo' => $a->categoria->value, 'nombre' => $a->categoria->nombre()],
            'estado' => ['codigo' => $estado, 'nombre' => self::ESTADOS[$estado]],
            'publicado' => $a->publicado_at?->toIso8601String(),
            'cambio' => $a->updated_at->toIso8601String(),
            'minutos' => Blog::minutos($a->cuerpo),
        ];
    }

    private function datos(Request $request): array
    {
        $datos = $request->validate([
            'titulo' => ['required', 'string', 'max:140'],
            'categoria' => ['required', Rule::enum(Categoria::class)],
            'resumen' => ['nullable', 'string', 'max:300'],
            'cuerpo' => ['nullable', 'string', 'max:60000'],
        ], attributes: ['titulo' => 'título', 'categoria' => 'tema', 'cuerpo' => 'texto']);

        return [
            'titulo' => preg_replace('/\s+/u', ' ', trim($datos['titulo'])),
            'categoria' => $datos['categoria'],
            'resumen' => trim($datos['resumen'] ?? '') ?: null,
            'cuerpo' => trim(str_replace("\r", '', $datos['cuerpo'] ?? '')),
        ];
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(self::ORDENES)) + ['estado' => ['nullable', Rule::in(array_keys(self::ESTADOS))], 'categoria' => ['nullable', Rule::enum(Categoria::class)]]);
    }

    private function responder(array $datos = [], int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => (object) $datos, 'meta' => (object) []], $estado);
    }
}
