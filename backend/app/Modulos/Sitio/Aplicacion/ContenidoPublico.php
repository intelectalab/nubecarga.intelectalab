<?php

namespace App\Modulos\Sitio\Aplicacion;

use App\Modulos\Sitio\Dominio\PlanDeInteres;
use Illuminate\Support\Facades\DB;

/** Lo que muestra la página y se administra desde el superadmin. */
final class ContenidoPublico
{
    /** Dirección de la página => tipo de documento. */
    public const LEGALES = ['terminos' => 'TERMINOS', 'privacidad' => 'PRIVACIDAD'];

    /** @return array<string, mixed> */
    public function todo(): array
    {
        $n = DB::table('dato_negocio')->first();

        return [
            'negocio' => ['razon_social' => $n->razon_social, 'ruc' => $n->ruc, 'direccion' => $n->direccion, 'correo' => $n->correo, 'whatsapp' => $n->whatsapp],
            'planes' => array_map(fn (object $p) => [
                'codigo' => $p->codigo,
                'nombre' => $p->nombre,
                'para' => $p->para,
                'nota' => $p->nota,
                'incluye' => json_decode($p->incluye),
                'no_incluye' => $p->no_incluye,
                'etiqueta' => $p->etiqueta,
                // Un precio oculto no sale de la API.
                'precio' => $p->precio_visible ? ['centimos' => $p->precio_centimos, 'moneda' => $p->moneda] : null,
                'modalidad' => $p->modalidad,
            ], self::planesVigentes()),
            'legales' => DB::table('documento_legal')->where('estado', 'PUBLICADO')->pluck('tipo')->all(),
        ];
    }

    /** @return array<string, mixed>|null */
    public function legal(string $pagina): ?array
    {
        $d = DB::table('documento_legal')->where('estado', 'PUBLICADO')->where('tipo', self::LEGALES[$pagina])->first(['titulo', 'cuerpo', 'version', 'publicado_at']);

        return $d === null ? null : ['titulo' => $d->titulo, 'cuerpo' => $d->cuerpo, 'version' => $d->version, 'publicado' => now()->parse($d->publicado_at)->toIso8601String()];
    }

    public static function negocio(): object
    {
        return DB::table('dato_negocio')->first();
    }

    public static function correoDeAvisos(): ?string
    {
        return DB::table('dato_negocio')->value('correo_avisos');
    }

    /** La última versión de cada plan. @return list<object> */
    public static function planesVigentes(?string $conexion = null): array
    {
        return DB::connection($conexion)->select("SELECT * FROM (SELECT DISTINCT ON (codigo) * FROM plan_version ORDER BY codigo, version DESC) p
            ORDER BY array_position(ARRAY['CUMPLIMIENTO', 'OPERACION', 'GESTION'], codigo::text)");
    }

    /** Cómo se llama hoy cada opción de «plan de interés». @return array<string, string> */
    public static function nombresDePlanes(?string $conexion = null): array
    {
        return array_column(self::planesVigentes($conexion), 'nombre', 'codigo') + [PlanDeInteres::NoSabe->value => PlanDeInteres::NoSabe->nombre()];
    }
}
