<?php

namespace App\Modulos\Sitio\Aplicacion;

use App\Modulos\Sitio\Dominio\Categoria;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Lo que la página muestra del blog. PostgreSQL ya le oculta borradores, programados y archivados. */
final class Blog
{
    private const MAXIMO = 60;

    /** @return list<array<string, mixed>> de lo último a lo primero */
    public static function entradas(int $cuantas = self::MAXIMO, ?string $menos = null): array
    {
        return DB::table('blog_articulo')->when($menos, fn ($c) => $c->where('slug', '<>', $menos))->orderByDesc('publicado_at')->orderBy('id')->limit($cuantas)->get()->map(self::tarjeta(...))->all();
    }

    /** @return array<string, mixed>|null */
    public static function articulo(string $slug): ?array
    {
        $a = DB::table('blog_articulo')->where('slug', $slug)->first();

        return $a === null ? null : self::tarjeta($a) + ['cuerpo' => $a->cuerpo, 'otras' => self::entradas(3, $slug)];
    }

    public static function minutos(string $texto): int
    {
        return max(1, (int) ceil(count(preg_split('/\s+/u', trim($texto))) / 200));
    }

    /** @return array<string, mixed> */
    private static function tarjeta(object $a): array
    {
        return [
            'slug' => $a->slug,
            'titulo' => $a->titulo,
            'resumen' => $a->resumen,
            'categoria' => ['codigo' => $a->categoria, 'nombre' => Categoria::from($a->categoria)->nombre()],
            'imagen' => $a->imagen,
            'imagen_texto' => $a->imagen_texto,
            'publicado' => Carbon::parse($a->publicado_at)->toIso8601String(),
            'minutos' => self::minutos($a->cuerpo),
        ];
    }
}
