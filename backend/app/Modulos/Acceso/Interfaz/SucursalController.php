<?php

namespace App\Modulos\Acceso\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Excel\LibroExcel;
use App\Compartido\Http\Lista;
use App\Modulos\Acceso\Aplicacion\GestionDeSucursales;
use App\Modulos\Acceso\Infraestructura\Modelos\Sucursal;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class SucursalController
{
    private const ORDENES = ['nombre' => 'nombre', 'direccion' => 'direccion', 'personas' => 'usuarios_count'];

    public function __construct(private readonly GestionDeSucursales $gestion) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $request->validate(Lista::reglas(array_keys(self::ORDENES)));

        return Lista::responder($this->consulta($request->user(), $filtros), $filtros, $this->fila(...), ['personas_en_todas' => $this->enTodas()]);
    }

    public function crear(Request $request): JsonResponse
    {
        $sucursal = $this->gestion->crear(...$this->recibir($request), request: $request);

        return new JsonResponse(['data' => ['id' => $sucursal->id], 'meta' => (object) []], 201);
    }

    public function editar(Request $request, string $id): JsonResponse
    {
        $this->gestion->editar($id, ...$this->recibir($request), request: $request);

        return new JsonResponse(['data' => (object) [], 'meta' => (object) []]);
    }

    public function quitar(Request $request, string $id): JsonResponse
    {
        $this->gestion->quitar($id, $request);

        return new JsonResponse(['data' => (object) [], 'meta' => (object) []]);
    }

    public function exportar(Request $request, Auditoria $auditoria): BinaryFileResponse
    {
        $actor = $request->user();
        $filas = $this->consulta($actor, $request->validate(Lista::reglas(array_keys(self::ORDENES))))->get();
        $auditoria->registrar('EXPORTO', 'sucursal', null, $actor->id, despues: ['filas' => $filas->count()], request: $request);

        return LibroExcel::descargar('sucursales-'.now('America/Lima')->format('Y-m-d').'.xlsx', 'Sucursales',
            $actor->tenant->nombre().', '.now('America/Lima')->format('d/m/Y H:i').'.',
            ['Sucursal' => 28, 'Dirección' => 50, 'Código de SUNAT' => 18, 'Personas asignadas' => 20],
            $filas->map(fn (Sucursal $s) => [$s->nombre, $s->direccion, $s->codigo_sunat, $s->usuarios_count]));
    }

    private function consulta(Usuario $actor, array $filtros): Builder
    {
        return Sucursal::query()->withCount('usuarios')
            ->when(! $actor->todas_las_sucursales, fn (Builder $c) => $c->whereIn('id', $actor->sucursales()->pluck('sucursal.id')))
            ->tap(fn (Builder $c) => Lista::buscar($c, $filtros['buscar'] ?? null, ['nombre', "coalesce(direccion, '')"]))
            ->tap(fn (Builder $c) => Lista::ordenar($c, self::ORDENES[$filtros['orden'] ?? 'nombre'], $filtros['direccion'] ?? 'asc', 'id'));
    }

    private function enTodas(): int
    {
        return Usuario::where('todas_las_sucursales', true)->where('estado', '<>', 'SUSPENDIDO')->count();
    }

    private function fila(Sucursal $s): array
    {
        return ['id' => $s->id, 'nombre' => $s->nombre, 'direccion' => $s->direccion, 'codigo_sunat' => $s->codigo_sunat, 'personas' => $s->usuarios_count];
    }

    /** @return array{nombre: string, direccion: ?string, codigo: ?string} */
    private function recibir(Request $request): array
    {
        $datos = $request->validate(['nombre' => ['required', 'string', 'max:120'], 'direccion' => ['nullable', 'string', 'max:250'], 'codigo_sunat' => ['nullable', 'string', 'regex:/^\d{4}$/D']],
            ['codigo_sunat.*' => 'Escriba los 4 números del código, como figuran en su ficha RUC.']);

        return ['nombre' => trim($datos['nombre']), 'direccion' => trim($datos['direccion'] ?? '') ?: null, 'codigo' => $datos['codigo_sunat'] ?? null];
    }
}
