<?php

namespace App\Modulos\Acceso\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Excel\LibroExcel;
use App\Modulos\Acceso\Aplicacion\DatosDeUsuario;
use App\Modulos\Acceso\Aplicacion\GestionDeUsuarios;
use App\Modulos\Acceso\Aplicacion\Permisos;
use App\Modulos\Acceso\Dominio\Permiso;
use App\Modulos\Acceso\Dominio\RolBase;
use App\Modulos\Acceso\Infraestructura\ListaDeUsuarios;
use App\Modulos\Acceso\Infraestructura\Modelos\Rol;
use App\Modulos\Acceso\Infraestructura\Modelos\Sucursal;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class UsuarioController
{
    private const ESTADOS = ['INVITADO' => 'Invitado', 'ACTIVO' => 'Activo', 'SUSPENDIDO' => 'Suspendido'];

    public function __construct(
        private readonly GestionDeUsuarios $gestion,
        private readonly ListaDeUsuarios $lista,
        private readonly Permisos $permisos,
    ) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);
        $pagina = $this->lista->consulta($request->user(), $filtros)
            ->paginate($filtros['por_pagina'] ?? 20, page: $filtros['pagina'] ?? 1);

        return new JsonResponse([
            'data' => array_map($this->fila(...), $pagina->items()),
            'meta' => ['pagina' => $pagina->currentPage(), 'paginas' => $pagina->lastPage(), 'por_pagina' => $pagina->perPage(), 'total' => $pagina->total()],
        ]);
    }

    public function resumen(Request $request): JsonResponse
    {
        return $this->datos($this->lista->resumen($request->user()));
    }

    public function opciones(Request $request): JsonResponse
    {
        $actor = $request->user();
        $propios = $this->permisos->de($actor);
        $orden = array_column(RolBase::cases(), 'value');
        $sucursales = $actor->todas_las_sucursales ? Sucursal::query() : $actor->sucursales();

        return $this->datos([
            'roles' => Rol::all()->sortBy(fn (Rol $r) => array_search($r->codigo, $orden, true))->values()->map(function (Rol $r) use ($propios): array {
                $rol = RolBase::from($r->codigo);
                $permisos = Permiso::resultantes($rol, $this->permisos->empresa($rol));

                return [
                    'codigo' => $r->codigo,
                    'nombre' => $r->nombre,
                    'permisos' => $permisos,
                    'usa_panel' => $rol->usaPanel(),
                    'puede_darlo' => $rol->usaPanel() && array_diff($permisos, $propios) === [],
                ];
            }),
            'sucursales' => $sucursales->orderBy('nombre')->get()->map(fn (Sucursal $s) => ['id' => $s->id, 'nombre' => $s->nombre]),
            'puede_dar_todas' => $actor->todas_las_sucursales,
            'permisos' => array_map(fn (Permiso $p) => [
                'codigo' => $p->value, 'nombre' => $p->nombre(), 'critico' => $p->esCritico(), 'puede_darlo' => in_array($p->value, $propios, true),
            ], Permiso::cases()),
        ]);
    }

    public function ver(Request $request, string $id): JsonResponse
    {
        $usuario = Usuario::with('rol', 'sucursales')->withCount('sesionesAbiertas')->visiblePara($request->user())->findOrFail($id);

        return $this->datos($this->fila($usuario) + [
            'excepciones' => (object) $this->permisos->excepciones($usuario),
        ]);
    }

    public function invitar(Request $request): JsonResponse
    {
        $correo = $request->validate(['correo' => ['required', 'string', 'max:254', 'email']])['correo'];
        $usuario = $this->gestion->invitar($this->recibir($request), $correo, $request);

        return $this->datos(['id' => $usuario->id], 201);
    }

    public function editar(Request $request, string $id): JsonResponse
    {
        $this->gestion->editar($id, $this->recibir($request), $request);

        return $this->datos([]);
    }

    public function reenviar(Request $request, string $id): JsonResponse
    {
        $this->gestion->reenviarInvitacion($id, $request);

        return $this->datos([], 202);
    }

    public function suspender(Request $request, string $id): JsonResponse
    {
        $this->gestion->suspender($id, $request);

        return $this->datos([]);
    }

    public function reactivar(Request $request, string $id): JsonResponse
    {
        $this->gestion->reactivar($id, $request);

        return $this->datos([]);
    }

    public function cerrarSesiones(Request $request, string $id): JsonResponse
    {
        return $this->datos(['cerradas' => $this->gestion->cerrarSesiones($id, $request)]);
    }

    public function exportar(Request $request, Auditoria $auditoria): BinaryFileResponse
    {
        $actor = $request->user();
        $usuarios = $this->lista->consulta($actor, $this->filtros($request))->get();
        $auditoria->registrar('EXPORTO', 'usuario', null, $actor->id, despues: ['filas' => $usuarios->count()], request: $request);
        $hoy = now('America/Lima');

        return LibroExcel::descargar(
            "usuarios-{$hoy->format('Y-m-d')}.xlsx",
            'Usuarios',
            "{$actor->tenant->nombre()}, {$hoy->format('d/m/Y H:i')}. ".($usuarios->count() === 1 ? '1 usuario' : "{$usuarios->count()} usuarios").'.',
            ['Usuario' => 30, 'Correo' => 34, 'Rol' => 17, 'Sucursales' => 30, 'Último acceso' => 19, 'Segundo factor' => 16, 'Estado' => 14],
            $usuarios->map(fn (Usuario $u) => [
                $u->nombre, $u->email, $u->rol->nombre,
                $u->todas_las_sucursales ? 'Todas' : $u->sucursales->sortBy('nombre')->implode('nombre', ', '),
                $u->ultimo_acceso?->setTimezone('America/Lima'), 'Sin activar', self::ESTADOS[$u->estado],
            ]),
        );
    }

    private function fila(Usuario $u): array
    {
        return [
            'id' => $u->id,
            'nombre' => $u->nombre,
            'correo' => $u->email,
            'rol' => ['codigo' => $u->rol->codigo, 'nombre' => $u->rol->nombre],
            'todas_las_sucursales' => $u->todas_las_sucursales,
            'sucursales' => $u->sucursales->sortBy('nombre')->values()->map(fn (Sucursal $s) => ['id' => $s->id, 'nombre' => $s->nombre]),
            'ultimo_acceso' => $u->ultimo_acceso?->toIso8601String(),
            'segundo_factor' => false, // Llega en la tanda 3.
            'estado' => $u->estado,
            'sesiones_abiertas' => $u->sesiones_abiertas_count,
        ];
    }

    private function filtros(Request $request): array
    {
        return $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'rol' => ['nullable', Rule::enum(RolBase::class)],
            'sucursal' => ['nullable', 'uuid'],
            'estado' => ['nullable', Rule::in(array_keys(self::ESTADOS))],
            'acceso' => ['nullable', Rule::in(['HOY', 'SEMANA', 'INACTIVO', 'NUNCA'])],
            'orden' => ['nullable', Rule::in(array_keys(ListaDeUsuarios::ORDENES))],
            'direccion' => ['nullable', Rule::in(['asc', 'desc'])],
            'pagina' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'por_pagina' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);
    }

    private function recibir(Request $request): DatosDeUsuario
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'rol' => ['required', Rule::enum(RolBase::class)],
            'todas_las_sucursales' => ['required', 'boolean'],
            'sucursales' => ['present', 'array', 'max:200'],
            // El modelo ya filtra por empresa: una sucursal ajena no existe para esta persona.
            'sucursales.*' => ['uuid', function (string $campo, mixed $id, \Closure $falla): void {
                if (is_string($id) && ! Sucursal::whereKey($id)->exists()) {
                    $falla('Una de las sucursales ya no existe. Recargue la página.');
                }
            }],
            'excepciones' => ['present', 'array'],
            'excepciones.*' => ['boolean'],
        ]);
        $excepciones = [];
        foreach ($datos['excepciones'] as $permiso => $permitido) {
            abort_if(Permiso::tryFrom((string) $permiso) === null, 422);
            $excepciones[$permiso] = (bool) $permitido;
        }

        return new DatosDeUsuario(trim($datos['nombre']), RolBase::from($datos['rol']), (bool) $datos['todas_las_sucursales'], $datos['sucursales'], $excepciones);
    }

    private function datos(array $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos === [] ? (object) [] : $datos, 'meta' => (object) []], $estado);
    }
}
