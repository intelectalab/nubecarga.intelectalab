<?php

namespace App\Modulos\Superadmin\Interfaz;

use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\Lista;
use App\Modulos\Superadmin\Aplicacion\Bitacora;
use App\Modulos\Superadmin\Aplicacion\Equipo;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Dominio\RolDelEquipo;
use App\Modulos\Superadmin\Infraestructura\Modelos\SesionDeSuperadmin;
use App\Modulos\Superadmin\Infraestructura\Modelos\Superadmin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class EquipoController
{
    private const ORDENES = ['nombre' => 'lower(nombre)', 'rol' => 'rol', 'acceso' => 'ultimo_acceso', 'estado' => 'estado'];

    private const ESTADOS = ['INVITADO' => ['Invitación pendiente', 'alerta'], 'ACTIVO' => ['Activo', 'ok'], 'RETIRADO' => ['Retirado', 'neutro']];

    public function __construct(private readonly Equipo $equipo, private readonly Bitacora $bitacora) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);
        $yo = $request->attributes->get('superadmin')->id;

        return Lista::responder($this->consulta($filtros), $filtros, fn (Superadmin $p) => [
            'id' => $p->id,
            'nombre' => $p->nombre,
            'correo' => $p->email,
            'rol' => ['codigo' => $p->rol->value, 'nombre' => $p->rol->nombre()],
            'estado' => $p->estado,
            'ultimo_acceso' => $p->ultimo_acceso?->toIso8601String(),
            'sesiones' => (int) $p->sesiones,
            'enlace_vencido' => $p->estado === 'INVITADO' && $p->activacion_vence?->isPast() === true,
            'soy_yo' => $p->id === $yo,
        ]);
    }

    public function invitar(Request $request): JsonResponse
    {
        $request->merge(['correo' => mb_strtolower(trim((string) $request->input('correo')))]);
        $datos = $request->validate(['nombre' => ['required', 'string', 'max:120'], 'correo' => ['required', 'max:254', 'email:rfc'], 'rol' => ['required', Rule::enum(RolDelEquipo::class)]]);
        $this->equipo->invitar(preg_replace('/\s+/u', ' ', trim($datos['nombre'])), $datos['correo'], RolDelEquipo::from($datos['rol']), $request->attributes->get('superadmin'), $request);

        return $this->responder(201);
    }

    public function enviarInvitacion(Request $request, string $id): JsonResponse
    {
        $this->equipo->enviarInvitacion($id, $request->attributes->get('superadmin'), $request);

        return $this->responder(202);
    }

    public function cambiarRol(Request $request, string $id): JsonResponse
    {
        $rol = RolDelEquipo::from($request->validate(['rol' => ['required', Rule::enum(RolDelEquipo::class)]])['rol']);
        $this->equipo->cambiarRol($id, $rol, $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function cerrarSesiones(Request $request, string $id): JsonResponse
    {
        $this->equipo->cerrarSesiones($id, $request->attributes->get('superadmin_sesion'), $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function retirar(Request $request, string $id): JsonResponse
    {
        $this->equipo->retirar($id, $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function exportar(Request $request): BinaryFileResponse
    {
        $consulta = $this->consulta($this->filtros($request));
        $this->bitacora->registrar($request, Accion::Exporto, $request->attributes->get('superadmin')->id, sobre: 'Usuarios del equipo');
        $filas = (function () use ($consulta) {
            foreach ($consulta->lazy(200) as $p) {
                [$estado, $tono] = self::ESTADOS[$p->estado];
                yield [$p->nombre, $p->email, $p->rol->nombre(), $p->ultimo_acceso?->setTimezone('America/Lima'), (int) $p->sesiones, $tono === 'neutro' ? $estado : new Marca($estado, $tono)];
            }
        })();

        return LibroExcel::descargar('equipo-'.now('America/Lima')->format('Y-m-d').'.xlsx', 'Usuarios del equipo', 'Superadmin, '.now('America/Lima')->format('d/m/Y H:i').'.',
            ['Persona' => 34, 'Correo' => 36, 'Rol' => 18, 'Último ingreso' => 20, 'Sesiones abiertas' => 19, 'Estado' => 22], $filas);
    }

    private function consulta(array $filtros): Builder
    {
        $consulta = Superadmin::query()->select('superadmin_usuario.*')
            ->selectSub(SesionDeSuperadmin::selectRaw('count(*)')->whereColumn('usuario_id', 'superadmin_usuario.id')->whereNull('revocada_en')
                ->where('vence', '>', now())->where('ultimo_uso', '>', now()->subMinutes(config('superadmin.inactividad_minutos'))), 'sesiones')
            ->when($filtros['rol'] ?? null, fn (Builder $c, string $r) => $c->where('rol', $r))
            ->when($filtros['estado'] ?? null, fn (Builder $c, string $e) => $c->where('estado', $e));
        Lista::buscar($consulta, $filtros['buscar'] ?? null, ['nombre', 'email']);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'nombre'], $filtros['direccion'] ?? 'asc', 'superadmin_usuario.id');

        return $consulta;
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(self::ORDENES)) + [
            'rol' => ['nullable', Rule::enum(RolDelEquipo::class)],
            'estado' => ['nullable', Rule::in(array_keys(self::ESTADOS))],
        ]);
    }

    private function responder(int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => (object) [], 'meta' => (object) []], $estado);
    }
}
