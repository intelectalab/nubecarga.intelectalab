<?php

namespace App\Modulos\Superadmin\Interfaz;

use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\Lista;
use App\Modulos\Sitio\Dominio\HojaDeReclamacion;
use App\Modulos\Superadmin\Aplicacion\Bitacora;
use App\Modulos\Superadmin\Aplicacion\Reclamaciones;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Infraestructura\Modelos\Reclamacion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ReclamacionesController
{
    private const ORDENES = ['numero' => 'correlativo', 'nombre' => 'lower(nombre)', 'vence' => 'vence'];

    private const ESTADOS = ['PENDIENTE' => ['Por responder', 'alerta'], 'VENCIDA' => ['Fuera de plazo', 'critico'], 'RESPONDIDA' => ['Respondida', 'ok']];

    public function __construct(private readonly Reclamaciones $reclamaciones, private readonly Bitacora $bitacora) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->consulta($filtros), $filtros, $this->fila(...));
    }

    public function resumen(): JsonResponse
    {
        $total = fn (string $estado) => $this->consulta(['estado' => $estado])->count();

        return $this->responder(['pendientes' => $total('PENDIENTE'), 'vencidas' => $total('VENCIDA'), 'respondidas' => $total('RESPONDIDA')]);
    }

    public function ver(string $id): JsonResponse
    {
        $r = Reclamacion::with('respondio')->findOrFail($id);

        return $this->responder($this->fila($r) + [
            'codigo_libro' => $r->codigo_libro,
            'documento' => HojaDeReclamacion::DOCUMENTOS[$r->documento_tipo].' '.$r->documento_numero,
            'domicilio' => $r->domicilio,
            'telefono' => $r->telefono,
            'apoderado' => $r->menor ? ['nombre' => $r->apoderado_nombre, 'domicilio' => $r->apoderado_domicilio, 'telefono' => $r->apoderado_telefono, 'correo' => $r->apoderado_email] : null,
            'bien' => HojaDeReclamacion::BIENES[$r->bien],
            'descripcion' => $r->descripcion,
            'monto' => $r->monto_centimos === null ? null : ['centimos' => $r->monto_centimos, 'moneda' => $r->moneda],
            'detalle' => $r->detalle,
            'pedido' => $r->pedido,
            'conformidad' => $r->conformidad_texto,
            'respuesta' => $r->respuesta === null ? null : ['texto' => $r->respuesta, 'fecha' => $r->respondida_at->toIso8601String(), 'persona' => $r->respondio->nombre, 'enviada' => $r->respuesta_enviada_at?->toIso8601String()],
            'historial' => $this->bitacora->historial('reclamacion', $id),
        ]);
    }

    public function contestar(Request $request, string $id): JsonResponse
    {
        $texto = trim($request->validate(['respuesta' => ['required', 'string', 'min:20', 'max:5000']], ['respuesta.min' => 'Explique la respuesta con un poco más de detalle.'])['respuesta']);
        $this->reclamaciones->responder($id, $texto, $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function reenviar(string $id): JsonResponse
    {
        $this->reclamaciones->reenviar($id);

        return $this->responder(estado: 202);
    }

    public function exportar(Request $request): BinaryFileResponse
    {
        $consulta = $this->consulta($this->filtros($request));
        $this->bitacora->registrar($request, Accion::Exporto, $request->attributes->get('superadmin')->id, sobre: 'Libro de reclamaciones');
        $filas = (function () use ($consulta) {
            foreach ($consulta->lazy(200) as $r) {
                [$estado, $tono] = self::ESTADOS[$r->situacion()];
                yield [$r->numero(), HojaDeReclamacion::TIPOS[$r->tipo], $r->created_at->setTimezone('America/Lima'), $r->nombre, HojaDeReclamacion::DOCUMENTOS[$r->documento_tipo].' '.$r->documento_numero, $r->email, $r->telefono,
                    $r->descripcion, $r->detalle, $r->pedido, $r->vence->format('d/m/Y'), new Marca($estado, $tono), $r->respondida_at?->setTimezone('America/Lima'), $r->respuesta];
            }
        })();

        return LibroExcel::descargar('reclamaciones-'.now('America/Lima')->format('Y-m-d').'.xlsx', 'Libro de reclamaciones', 'Superadmin, '.now('America/Lima')->format('d/m/Y H:i').'.',
            ['Hoja' => 18, 'Tipo' => 12, 'Registrada' => 19, 'Persona' => 30, 'Documento' => 20, 'Correo' => 30, 'Teléfono' => 16, 'Bien contratado' => 36, 'Detalle' => 60, 'Pedido' => 44, 'Responder hasta' => 17, 'Estado' => 17, 'Respondida' => 19, 'Respuesta' => 60], $filas);
    }

    private function consulta(array $filtros): Builder
    {
        $hoy = now('America/Lima')->format('Y-m-d');
        $estado = $filtros['estado'] ?? null;
        $consulta = Reclamacion::query()
            ->when($estado === 'PENDIENTE', fn (Builder $c) => $c->whereNull('respuesta')->where('vence', '>=', $hoy))
            ->when($estado === 'VENCIDA', fn (Builder $c) => $c->whereNull('respuesta')->where('vence', '<', $hoy))
            ->when($estado === 'RESPONDIDA', fn (Builder $c) => $c->whereNotNull('respuesta'))
            ->when($filtros['tipo'] ?? null, fn (Builder $c, string $t) => $c->where('tipo', $t))
            ->when($filtros['desde'] ?? null, fn (Builder $c, string $d) => $c->where('created_at', '>=', Carbon::parse($d, 'America/Lima')->startOfDay()->utc()))
            ->when($filtros['hasta'] ?? null, fn (Builder $c, string $h) => $c->where('created_at', '<', Carbon::parse($h, 'America/Lima')->addDay()->startOfDay()->utc()));
        Lista::buscar($consulta, $filtros['buscar'] ?? null, ["lpad(correlativo::text, 9, '0')", 'nombre', 'documento_numero', 'email']);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'numero'], $filtros['direccion'] ?? 'desc', 'id');

        return $consulta;
    }

    private function fila(Reclamacion $r): array
    {
        $estado = $r->situacion();

        return [
            'id' => $r->id,
            'numero' => $r->numero(),
            'tipo' => ['codigo' => $r->tipo, 'nombre' => HojaDeReclamacion::TIPOS[$r->tipo]],
            'nombre' => $r->nombre,
            'correo' => $r->email,
            'fecha' => $r->created_at->toIso8601String(),
            'vence' => $r->vence->format('Y-m-d'),
            'dias' => $estado === 'PENDIENTE' ? HojaDeReclamacion::diasQueQuedan($r->vence) : null,
            'estado' => ['codigo' => $estado, 'nombre' => self::ESTADOS[$estado][0]],
        ];
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(self::ORDENES)) + [
            'estado' => ['nullable', Rule::in(array_keys(self::ESTADOS))],
            'tipo' => ['nullable', Rule::in(array_keys(HojaDeReclamacion::TIPOS))],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);
    }

    private function responder(array $datos = [], int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => (object) $datos, 'meta' => (object) []], $estado);
    }
}
