<?php

namespace App\Modulos\Auditoria\Aplicacion;

use App\Modulos\Acceso\Dominio\Permiso;
use App\Modulos\Acceso\Infraestructura\Modelos\Rol;
use App\Modulos\Acceso\Infraestructura\Modelos\Sucursal;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Auditoria\Dominio\Accion;
use App\Modulos\Auditoria\Infraestructura\Evento;

/** Convierte un registro en palabras que entienda la persona: sin códigos internos ni identificadores. */
final class Relato
{
    private const CAMPOS = [
        'nombre' => 'Nombre', 'direccion' => 'Dirección', 'estado' => 'Estado', 'rol' => 'Rol', 'ruc' => 'RUC',
        'razon_social' => 'Razón social', 'todas_las_sucursales' => 'Todas las sucursales', 'sucursales' => 'Sucursales',
        'excepciones' => 'Excepciones', 'sesiones_cerradas' => 'Sesiones cerradas', 'segundo_factor' => 'Segundo factor',
        'filas' => 'Filas', 'permiso' => 'Necesitaba',
    ];

    private const ENTIDADES = ['usuario' => 'Usuarios', 'sucursal' => 'Sucursales', 'log_auditoria' => 'Auditoría', 'tenant' => 'La empresa', 'sesion' => 'Su sesión', 'permiso' => 'Permisos'];

    private const ESTADOS = ['INVITADO' => 'Invitado', 'ACTIVO' => 'Activo', 'SUSPENDIDO' => 'Suspendido'];

    /** @var array<string, string>|null */
    private ?array $roles = null;

    /** @var array<string, string>|null */
    private ?array $sucursales = null;

    /** @var array<string, string> */
    private array $personas = [];

    public function contar(Evento $e): array
    {
        [$antes, $despues] = [$e->valores_antes ?? [], $e->valores_despues ?? []];
        if ($antes !== [] && $despues !== []) {
            // Solo lo que cambió.
            $iguales = array_filter(array_keys($antes), fn ($c) => array_key_exists($c, $despues) && $antes[$c] == $despues[$c]);
            [$antes, $despues] = [array_diff_key($antes, array_flip($iguales)), array_diff_key($despues, array_flip($iguales))];
        }

        return [
            'id' => $e->id,
            'fecha' => $e->fecha_hora->toIso8601String(),
            'usuario' => $e->usuario?->nombre ?? 'Sistema',
            'rol' => $e->rol_codigo === null ? null : $this->rol($e->rol_codigo),
            'accion' => Accion::nombre($e->accion),
            'critica' => in_array($e->accion, Accion::CRITICAS, true),
            'alerta' => in_array($e->accion, ['INTENTO_SIN_PERMISO', 'INGRESO_FALLIDO', 'INGRESO_EN_PAUSA', 'SEGUNDO_FACTOR_FALLIDO', 'SESION_CERRADA_POR_CODIGO_REPETIDO'], true),
            'sobre' => $this->sobre($e),
            'antes' => $this->valores($antes),
            'despues' => $this->valores($despues),
            'origen' => $this->origen($e->ip),
        ];
    }

    private function sobre(Evento $e): string
    {
        return match (true) {
            $e->entidad === 'usuario' && $e->entidad_id !== null => $e->entidad_id === $e->usuario_id ? 'Su cuenta' : $this->persona($e->entidad_id),
            $e->entidad === 'sucursal' && $e->entidad_id !== null => $this->sucursal($e->entidad_id),
            $e->entidad === 'permiso_empresa' => 'Rol '.$this->rol($e->valores_despues['rol'] ?? ''),
            default => self::ENTIDADES[$e->entidad] ?? 'Otro',
        };
    }

    private function valores(array $valores): string
    {
        // La base no conserva el orden: siempre se cuenta igual.
        $orden = array_flip(array_keys(self::CAMPOS));
        uksort($valores, fn ($a, $b) => ($orden[$a] ?? 99) <=> ($orden[$b] ?? 99));
        $partes = [];
        foreach ($valores as $campo => $valor) {
            // La dirección interna que se intentó abrir no le dice nada a la persona.
            if ($campo === 'accion') {
                continue;
            }
            $nombre = self::CAMPOS[$campo] ?? Permiso::tryFrom((string) $campo)?->nombre() ?? 'Otro dato';
            $partes[] = $nombre.': '.$this->valor((string) $campo, $valor);
        }

        return implode('. ', $partes);
    }

    private function valor(string $campo, mixed $valor): string
    {
        return match (true) {
            $campo === 'segundo_factor' => $valor ? 'activo' : 'sin activar',
            is_bool($valor) => $valor ? 'sí' : 'no',
            $valor === null, $valor === [], $valor === '' => 'ninguna',
            $campo === 'rol' => $this->rol((string) $valor),
            $campo === 'estado' => self::ESTADOS[$valor] ?? 'Otro',
            $campo === 'permiso' => Permiso::tryFrom((string) $valor)?->nombre() ?? 'ser administrador',
            $campo === 'sucursales' => implode(', ', array_map($this->sucursal(...), (array) $valor)),
            $campo === 'excepciones' => implode(', ', array_map(fn ($p, $si) => (Permiso::tryFrom((string) $p)?->nombre() ?? 'Otro').($si ? ' (permitido)' : ' (quitado)'), array_keys((array) $valor), (array) $valor)),
            is_scalar($valor) => (string) $valor,
            default => 'varios datos',
        };
    }

    private function rol(string $codigo): string
    {
        $this->roles ??= Rol::pluck('nombre', 'codigo')->all();

        return $this->roles[$codigo] ?? 'Otro';
    }

    private function sucursal(string $id): string
    {
        $this->sucursales ??= Sucursal::withTrashed()->pluck('nombre', 'id')->all();

        return $this->sucursales[$id] ?? 'Otra sucursal';
    }

    private function persona(string $id): string
    {
        return $this->personas[$id] ??= Usuario::withTrashed()->whereKey($id)->value('nombre') ?? 'Otra persona';
    }

    /** Como el prototipo: basta para comparar de dónde vino sin mostrar la dirección completa. */
    private function origen(?string $ip): string
    {
        return match (true) {
            $ip === null => 'Sistema',
            str_contains($ip, ':') => implode(':', array_slice(explode(':', $ip), 0, 2)).':x',
            default => implode('.', array_slice(explode('.', $ip), 0, 2)).'.x.x',
        };
    }
}
