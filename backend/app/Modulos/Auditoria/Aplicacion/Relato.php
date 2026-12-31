<?php

namespace App\Modulos\Auditoria\Aplicacion;

use App\Compartido\Dinero;
use App\Modulos\Acceso\Dominio\Permiso;
use App\Modulos\Acceso\Infraestructura\Modelos\Rol;
use App\Modulos\Acceso\Infraestructura\Modelos\Sucursal;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Auditoria\Dominio\Accion;
use App\Modulos\Auditoria\Infraestructura\Evento;
use App\Modulos\Documentos\Dominio\TipoDeDocumento;
use App\Modulos\Maestros\Dominio\Placa;
use App\Modulos\Maestros\Dominio\TipoDeUnidad;
use App\Modulos\Maestros\Infraestructura\CatalogoDeUnidades;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Maestros\Infraestructura\Modelos\Ubigeo;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use App\Modulos\Maestros\Infraestructura\TramosOficiales;
use App\Modulos\Tarifario\Dominio\FormaDeRecargo;
use App\Modulos\Tarifario\Dominio\ModeloDeTarifa;
use App\Modulos\Tarifario\Dominio\MotivoDeRechazo;
use App\Modulos\Tarifario\Infraestructura\CatalogoDeTarifas;

/** Convierte un registro en palabras que entienda la persona: sin códigos internos ni identificadores. */
final class Relato
{
    private const CAMPOS = [
        'nombre' => 'Nombre', 'direccion' => 'Dirección', 'estado' => 'Estado', 'rol' => 'Rol', 'ruc' => 'RUC',
        'tipo_documento' => 'Documento', 'numero_documento' => 'Número', 'razon_social' => 'Razón social', 'ubigeo' => 'Distrito',
        'contacto_nombre' => 'Contacto', 'contacto_telefono' => 'Teléfono', 'contacto_email' => 'Correo', 'condicion_pago_dias' => 'Plazo de pago',
        'nombres' => 'Nombres', 'apellidos' => 'Apellidos', 'telefono' => 'Teléfono', 'conductor' => 'Conductor',
        'origen_ubigeo' => 'Origen', 'destino_ubigeo' => 'Destino', 'km_reales' => 'Kilómetros reales', 'tramo_anexo_ii_id' => 'Tramo oficial',
        'documento' => 'Documento', 'numero' => 'Número', 'categoria' => 'Categoría', 'fecha_emision' => 'Emitido', 'fecha_vencimiento' => 'Vence', 'archivo' => 'Archivo',
        'placa' => 'Placa', 'tipo' => 'Tipo', 'configuracion' => 'Configuración', 'carroceria' => 'Carrocería', 'carga_util_kg' => 'Carga útil',
        'marca' => 'Marca', 'modelo' => 'Modelo', 'anio' => 'Año', 'propio' => 'Propia',
        'convenio' => 'Para', 'tipo_carga' => 'Carga', 'cobro' => 'Se cobra', 'forma' => 'Se cobra', 'precio' => 'Precio sin IGV', 'porcentaje' => 'Porcentaje', 'costo' => 'Costo por km', 'desde' => 'Desde', 'hasta' => 'Hasta',
        'cliente' => 'Cliente', 'ruta' => 'Ruta', 'total' => 'Total con IGV', 'valida_hasta' => 'Válida hasta', 'motivo_bajo_costo' => 'Menor al costo porque', 'motivo_rechazo' => 'Motivo', 'para' => 'Para', 'copia' => 'Copia',
        'tercero' => 'Transportista', 'costo_tercero' => 'Se le paga', 'comprobante' => 'Comprobante del transportista',
        'unidad' => 'Unidad', 'salida' => 'Salida', 'fin' => 'Fin estimado', 'peso' => 'Peso', 'fecha_requerida' => 'La necesita', 'origen' => 'Se recoge en', 'destino' => 'Se entrega en', 'flete' => 'Flete sin IGV', 'cotizacion' => 'Cotización', 'motivo' => 'Motivo',
        'paso' => 'Paso', 'incidencia' => 'Incidencia', 'que' => 'Qué fue', 'cuando' => 'Cuándo', 'lugar' => 'Dónde', 'odometro' => 'Odómetro', 'descripcion' => 'Detalle', 'retomo' => 'Retomó el viaje',
        'remitente' => 'Envía', 'destinatario' => 'Recibe', 'bultos' => 'Bultos', 'prueba' => 'De prueba, sin validez', 'intento' => 'Intento', 'respuesta' => 'Respuesta',
        'documentos' => 'Documentos de la carga', 'remitente_sin_guia' => 'El remitente no está obligado a emitir guía', 'registro_mtc' => 'Registro del MTC', 'evento' => 'Qué cambió', 'motivo_traslado' => 'Motivo del traslado', 'proveedor' => 'Se compró a', 'local_origen' => 'Sale del local', 'local_destino' => 'Llega al local', 'codigo_sunat' => 'Código de SUNAT', 'baja' => 'Baja en SUNAT',
        'guia' => 'Guía', 'guia_excepcion' => 'Sale sin guía porque', 'observacion' => 'Observación', 'responsable' => 'Por causa de', 'costo_total' => 'Costo',
        'logo' => 'Logo', 'correo' => 'Correo', 'condiciones' => 'Condiciones',
        'todas_las_sucursales' => 'Todas las sucursales', 'sucursales' => 'Sucursales',
        'excepciones' => 'Excepciones', 'sesiones_cerradas' => 'Sesiones cerradas', 'segundo_factor' => 'Segundo factor',
        'filas' => 'Filas', 'permiso' => 'Necesitaba',
    ];

    private const ENTIDADES = ['usuario' => 'Usuarios', 'sucursal' => 'Sucursales', 'cliente' => 'Clientes', 'vehiculo' => 'Unidades', 'remolque' => 'Unidades', 'conductor' => 'Conductores', 'ruta' => 'Rutas', 'tarifa' => 'Tarifas', 'recargo' => 'Recargos', 'costo_km' => 'Costo por kilómetro', 'cotizacion' => 'Cotizaciones', 'viaje' => 'Órdenes de viaje', 'solicitud_flete' => 'Solicitudes de flete', 'guia_remision' => 'Guías de remisión', 'tercero_transportista' => 'Transportistas contratados', 'datos_documento' => 'Datos del documento', 'documento_adjunto' => 'Vencimientos', 'log_auditoria' => 'Auditoría', 'tenant' => 'La empresa', 'sesion' => 'Su sesión', 'permiso' => 'Permisos'];

    private const ESTADOS = ['INVITADO' => 'Invitado', 'ACTIVO' => 'Activo', 'SUSPENDIDO' => 'Suspendido', 'INACTIVO' => 'Inactivo'];

    /** @var array<string, string>|null */
    private ?array $roles = null;

    /** @var array<string, string>|null */
    private ?array $sucursales = null;

    /** @var array<string, string> */
    private array $personas = [];

    /** @var array<string, string> */
    private array $clientes = [];

    /** @var array<string, string> */
    private array $conductores = [];

    /** @var array<string, string> */
    private array $rutas = [];

    /** @var array<string, string> */
    private array $distritos = [];

    /** @var array<string, string> */
    private array $tramos = [];

    /** @var array<string, string> */
    private array $placas = [];

    public function __construct(private readonly CatalogoDeUnidades $catalogo, private readonly TramosOficiales $oficiales, private readonly CatalogoDeTarifas $tarifas) {}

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
            $e->entidad === 'cliente' && $e->entidad_id !== null => $this->clientes[$e->entidad_id] ??= Cliente::withTrashed()->whereKey($e->entidad_id)->value('razon_social') ?? 'Otro cliente',
            $e->entidad === 'tercero_transportista' && $e->entidad_id !== null => ($e->valores_despues ?? $e->valores_antes)['razon_social'] ?? 'Otro transportista',
            $e->entidad === 'conductor' && $e->entidad_id !== null => $this->conductores[$e->entidad_id] ??= Conductor::withTrashed()->find($e->entidad_id)?->nombreCompleto() ?? 'Otro conductor',
            $e->entidad === 'ruta' && $e->entidad_id !== null => $this->rutas[$e->entidad_id] ??= Ruta::withTrashed()->whereKey($e->entidad_id)->value('nombre') ?? 'Otra ruta',
            $e->entidad === 'tarifa' && $e->entidad_id !== null => 'Tarifa de '.(($e->valores_despues ?? $e->valores_antes)['nombre'] ?? 'otra ruta'),
            $e->entidad === 'recargo' && $e->entidad_id !== null => 'Recargo: '.(($e->valores_despues ?? $e->valores_antes)['nombre'] ?? 'otro'),
            $e->entidad === 'costo_km' && $e->entidad_id !== null => 'Costo por km de '.(($e->valores_despues ?? $e->valores_antes)['nombre'] ?? 'otra unidad'),
            $e->entidad === 'cotizacion' && $e->entidad_id !== null => $e->accion === 'DESCARTO_COTIZACION' ? 'Borrador de cotización' : 'Cotización '.($e->valores_despues['nombre'] ?? ''),
            $e->entidad === 'viaje' && $e->entidad_id !== null => ($e->valores_despues ?? $e->valores_antes)['nombre'] ?? 'Orden de viaje',
            $e->entidad === 'guia_remision' && $e->entidad_id !== null => 'Guía de la '.mb_strtolower($e->valores_despues['nombre'] ?? 'orden'),
            $e->entidad === 'solicitud_flete' && $e->entidad_id !== null => 'Solicitud '.(($e->valores_despues ?? $e->valores_antes)['nombre'] ?? ''),
            in_array($e->entidad, ['vehiculo', 'remolque'], true) && $e->entidad_id !== null => $this->placas[$e->entidad_id] ??= $this->placa($e->entidad, $e->entidad_id),
            $e->entidad === 'documento_adjunto' && $e->entidad_id !== null => $this->documento($e->valores_despues ?? $e->valores_antes ?? []),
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
            $campo === 'tramo_anexo_ii_id' => $valor === null ? 'sin elegir' : $this->tramos[$valor] ??= $this->oficiales->nombre((string) $valor) ?? 'Otro',
            $campo === 'convenio' => $valor ?? 'todos los clientes',
            $campo === 'tipo_carga' => $valor === null ? 'cualquier carga' : mb_strtolower($this->tarifas->cargas()[$valor] ?? 'otra'),
            $campo === 'hasta' && $valor === null => 'sin fecha final',
            $campo === 'cobro' => mb_strtolower(ModeloDeTarifa::tryFrom((string) $valor)?->nombre() ?? 'de otra forma'),
            $campo === 'forma' => mb_strtolower(FormaDeRecargo::tryFrom((string) $valor)?->nombre() ?? 'de otra forma'),
            $campo === 'porcentaje' => rtrim(rtrim(sprintf('%d.%02d', intdiv((int) $valor, 100), (int) $valor % 100), '0'), '.').' %',
            in_array($campo, ['precio', 'costo', 'costo_total', 'total', 'flete', 'costo_tercero'], true) => Dinero::escrito((int) $valor),
            $campo === 'motivo_rechazo' => mb_strtolower(MotivoDeRechazo::tryFrom((string) $valor)?->nombre() ?? 'otro'),
            is_bool($valor) => $valor ? 'sí' : 'no',
            $valor === null, $valor === [], $valor === '' => 'ninguna',
            $campo === 'rol' => $this->rol((string) $valor),
            $campo === 'estado' => self::ESTADOS[$valor] ?? 'Otro',
            in_array($campo, ['ubigeo', 'origen_ubigeo', 'destino_ubigeo'], true) => $this->distritos[$valor] ??= Ubigeo::find($valor)?->completo() ?? 'Otro',
            $campo === 'documento' => TipoDeDocumento::tryFrom((string) $valor)?->nombre() ?? 'Otro',
            in_array($campo, ['fecha_emision', 'fecha_vencimiento', 'desde', 'hasta', 'valida_hasta', 'fecha_requerida'], true) => implode('/', array_reverse(explode('-', (string) $valor))),
            $campo === 'placa' => Placa::mostrar((string) $valor),
            $campo === 'tipo' => TipoDeUnidad::tryFrom((string) $valor)?->nombre() ?? 'Otro',
            $campo === 'carroceria' => $this->catalogo->carrocerias()[$valor] ?? 'Otra',
            in_array($campo, ['carga_util_kg', 'peso'], true) => number_format((int) $valor).' kg',
            $campo === 'odometro' => number_format((int) $valor).' km',
            $campo === 'km_reales' => number_format((int) $valor).' km',
            $campo === 'condicion_pago_dias' => match ((int) $valor) {
                0 => 'al contado', 1 => '1 día', default => "{$valor} días"
            },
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

    /** «SOAT de V2J-841», «SCTR de Luis Paredes». */
    private function documento(array $valores): string
    {
        return (TipoDeDocumento::tryFrom((string) ($valores['documento'] ?? ''))?->nombre() ?? 'Documento').' de '.($valores['conductor'] ?? Placa::mostrar((string) ($valores['placa'] ?? '')));
    }

    private function placa(string $entidad, string $id): string
    {
        $placa = ($entidad === 'vehiculo' ? Vehiculo::withTrashed() : Remolque::withTrashed())->whereKey($id)->value('placa');

        return $placa === null ? 'Otra unidad' : Placa::mostrar($placa);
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
