<?php

namespace App\Modulos\Superadmin\Interfaz;

use App\Modulos\Acceso\Dominio\Ruc;
use App\Modulos\Sitio\Dominio\PlanDeInteres;
use App\Modulos\Superadmin\Aplicacion\Bitacora;
use App\Modulos\Superadmin\Aplicacion\DocumentosLegales;
use App\Modulos\Superadmin\Aplicacion\Planes;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Infraestructura\Modelos\DatoNegocio;
use App\Modulos\Superadmin\Infraestructura\Modelos\DocumentoLegal;
use App\Modulos\Superadmin\Infraestructura\Modelos\PlanVersion;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Lo que se publica en la página: planes, documentos legales y datos del negocio. */
final class PaginaController
{
    public function __construct(private readonly Planes $planes, private readonly DocumentosLegales $legales, private readonly Bitacora $bitacora) {}

    public function planes(): JsonResponse
    {
        $versiones = PlanVersion::with('usuario')->orderByDesc('version')->get()->groupBy('codigo');
        $orden = array_filter(PlanDeInteres::cases(), fn (PlanDeInteres $p) => $p !== PlanDeInteres::NoSabe);

        return $this->responder(array_values(array_map(fn (PlanDeInteres $p) => $this->version($versiones[$p->value][0]) + [
            'codigo' => $p->value,
            'anteriores' => $versiones[$p->value]->skip(1)->map($this->version(...))->values(),
        ], $orden)));
    }

    public function cambiarPlan(Request $request, string $codigo): JsonResponse
    {
        $datos = $request->validate([
            'desde' => ['required', 'integer'],
            'nombre' => ['required', 'string', 'max:40'],
            'para' => ['required', 'string', 'max:200'],
            'nota' => ['nullable', 'string', 'max:120'],
            'incluye' => ['required', 'array', 'min:1', 'max:12'],
            'incluye.*' => ['required', 'string', 'max:120'],
            'no_incluye' => ['nullable', 'string', 'max:120'],
            'etiqueta' => ['nullable', 'string', 'max:40'],
            'precio_centimos' => ['nullable', 'integer', 'min:1', 'max:100000000', 'required_if_accepted:precio_visible'],
            'modalidad' => ['required', 'in:MES,VEHICULO_MES'],
            'precio_visible' => ['required', 'boolean'],
        ], ['precio_centimos.required_if_accepted' => 'Escriba el precio para poder mostrarlo.'],
            ['para' => 'a quién va dirigido', 'incluye' => 'qué incluye', 'incluye.*' => 'cada línea de qué incluye', 'no_incluye' => 'qué no incluye', 'precio_centimos' => 'precio', 'modalidad' => 'forma de cobro']);
        $desde = (int) $datos['desde'];
        unset($datos['desde']);
        $datos = ['incluye' => array_values(array_map(trim(...), $datos['incluye'])), 'precio_visible' => $request->boolean('precio_visible')]
            + array_map(fn (mixed $v) => is_string($v) ? trim($v) : $v, $datos) + ['nota' => null, 'no_incluye' => null, 'etiqueta' => null, 'precio_centimos' => null];
        $this->planes->cambiar($codigo, $desde, $datos, $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function legales(): JsonResponse
    {
        $documentos = DocumentoLegal::with('publicador')->where('estado', '<>', 'DESCARTADO')->orderByDesc('version')
            ->get(['id', 'tipo', 'estado', 'version', 'cambio', 'revisado', 'publicado_por', 'publicado_at', 'updated_at'])->groupBy('tipo');

        return $this->responder(array_map(fn (string $tipo, string $nombre) => [
            'tipo' => $tipo,
            'nombre' => $nombre,
            'borrador' => ($b = $documentos->get($tipo)?->firstWhere('estado', 'BORRADOR')) ? ['id' => $b->id, 'fecha' => $b->updated_at->toIso8601String()] : null,
            'versiones' => ($documentos->get($tipo) ?? collect())->where('estado', '<>', 'BORRADOR')->map(fn (DocumentoLegal $d) => [
                'id' => $d->id, 'version' => $d->version, 'vigente' => $d->estado === 'PUBLICADO', 'cambio' => $d->cambio, 'revisado' => $d->revisado,
                'persona' => $d->publicador->nombre, 'fecha' => $d->publicado_at->toIso8601String(),
            ])->values(),
        ], array_keys(DocumentosLegales::NOMBRES), DocumentosLegales::NOMBRES));
    }

    public function crearBorrador(Request $request, string $tipo): JsonResponse
    {
        return $this->responder(['id' => $this->legales->crearBorrador($tipo, $request->attributes->get('superadmin'))], 201);
    }

    public function verLegal(string $id): JsonResponse
    {
        $d = DocumentoLegal::where('estado', '<>', 'DESCARTADO')->findOrFail($id);

        return $this->responder([
            'id' => $d->id, 'tipo' => $d->tipo, 'nombre' => DocumentosLegales::NOMBRES[$d->tipo], 'estado' => $d->estado, 'version' => $d->version,
            'titulo' => $d->titulo, 'cuerpo' => $d->cuerpo, 'cambio' => $d->cambio, 'publicado' => $d->publicado_at?->toIso8601String(),
        ]);
    }

    public function guardarLegal(Request $request, string $id): JsonResponse
    {
        $datos = $request->validate(['titulo' => ['required', 'string', 'max:120'], 'cuerpo' => ['required', 'string', 'max:60000'], 'cambio' => ['nullable', 'string', 'max:300']],
            attributes: ['titulo' => 'título', 'cuerpo' => 'texto', 'cambio' => 'qué cambió']);
        $this->legales->guardar($id, ['titulo' => trim($datos['titulo']), 'cuerpo' => trim(str_replace("\r", '', $datos['cuerpo'])), 'cambio' => $datos['cambio'] ?? null]);

        return $this->responder();
    }

    public function publicarLegal(Request $request, string $id): JsonResponse
    {
        $request->validate(['revisado' => ['required', 'boolean']]);
        $this->legales->publicar($id, $request->boolean('revisado'), $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function descartarLegal(Request $request, string $id): JsonResponse
    {
        $this->legales->descartar($id, $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function negocio(): JsonResponse
    {
        return $this->responder(DatoNegocio::findOrFail(1)->only(['razon_social', 'ruc', 'direccion', 'correo', 'whatsapp', 'correo_avisos']));
    }

    public function cambiarNegocio(Request $request): JsonResponse
    {
        $nombres = ['razon_social' => 'razón social', 'ruc' => 'RUC', 'direccion' => 'dirección', 'correo' => 'correo público', 'whatsapp' => 'WhatsApp', 'correo_avisos' => 'correo de avisos'];
        $request->merge(['whatsapp' => preg_replace('/[\s+()-]/', '', (string) $request->input('whatsapp')) ?: null]);
        $datos = $request->validate([
            'razon_social' => ['required', 'string', 'max:200'],
            'ruc' => ['required', 'string', function (string $campo, mixed $valor, Closure $falla): void {
                if (! Ruc::esValido($valor)) {
                    $falla('Ese RUC no es válido. Revise sus 11 dígitos.');
                }
            }],
            'direccion' => ['nullable', 'string', 'max:250'],
            'correo' => ['nullable', 'string', 'max:254', 'email:rfc'],
            'whatsapp' => ['nullable', 'regex:/^\d{9,15}$/'],
            'correo_avisos' => ['nullable', 'string', 'max:254', 'email:rfc'],
        ], ['whatsapp.regex' => 'Escriba el número completo, por ejemplo 987 654 321.'], $nombres);
        // Un celular peruano escrito sin código de país lleva el 51.
        if (preg_match('/^9\d{8}$/', $datos['whatsapp'] ?? '')) {
            $datos['whatsapp'] = '51'.$datos['whatsapp'];
        }

        DB::connection('pgsql_plataforma')->transaction(function () use ($datos, $nombres, $request): void {
            $n = DatoNegocio::lockForUpdate()->findOrFail(1)->fill($datos);
            $cambios = array_intersect_key($nombres, $n->getDirty());
            if ($cambios !== []) {
                $n->save();
                $this->bitacora->registrar($request, Accion::CambioNegocio, $request->attributes->get('superadmin')->id, 'dato_negocio', sobre: 'Datos del negocio', detalle: 'Cambió: '.implode(', ', $cambios));
            }
        });

        return $this->responder();
    }

    /** @return array<string, mixed> */
    private function version(PlanVersion $p): array
    {
        return [
            'version' => $p->version,
            'nombre' => $p->nombre,
            'para' => $p->para,
            'nota' => $p->nota,
            'incluye' => $p->incluye,
            'no_incluye' => $p->no_incluye,
            'etiqueta' => $p->etiqueta,
            'precio' => $p->precio_centimos === null ? null : ['centimos' => $p->precio_centimos, 'moneda' => $p->moneda],
            'modalidad' => $p->modalidad,
            'precio_visible' => $p->precio_visible,
            'persona' => $p->usuario?->nombre,
            'fecha' => $p->created_at->toIso8601String(),
        ];
    }

    private function responder(array $datos = [], int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos === [] ? (object) [] : $datos, 'meta' => (object) []], $estado);
    }
}
