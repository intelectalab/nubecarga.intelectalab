<?php

namespace App\Modulos\Auditoria\Dominio;

/** Nombre y grupo de cada acción registrada. Al auditar algo nuevo, se agrega aquí. */
final class Accion
{
    public const GRUPOS = [
        'INGRESOS' => 'Ingresos y salidas',
        'CONTRASENAS' => 'Contraseñas y segundo factor',
        'PERMISOS' => 'Usuarios y permisos',
        'SUCURSALES' => 'Sucursales',
        'CLIENTES' => 'Clientes',
        'UNIDADES' => 'Unidades y remolques',
        'CONDUCTORES' => 'Conductores',
        'RUTAS' => 'Rutas',
        'TARIFAS' => 'Tarifas',
        'DOCUMENTOS' => 'Documentos',
        'SIN_PERMISO' => 'Intentos sin permiso',
        'EXPORTACIONES' => 'Exportaciones',
    ];

    private const NOMBRES = [
        'INGRESO' => 'Ingresó',
        'INGRESO_FALLIDO' => 'Falló al ingresar',
        'INGRESO_EN_PAUSA' => 'Quedó en pausa por intentos fallidos',
        'SALIO' => 'Cerró sesión',
        'SESION_CERRADA_POR_CODIGO_REPETIDO' => 'Sesión cerrada por posible robo',
        'CAMBIO_CONTRASENA' => 'Cambió su contraseña',
        'ACTIVO_SEGUNDO_FACTOR' => 'Activó su segundo factor',
        'DESACTIVO_SEGUNDO_FACTOR' => 'Desactivó su segundo factor',
        'RENOVO_CODIGOS_DE_RESPALDO' => 'Renovó sus códigos de respaldo',
        'SEGUNDO_FACTOR_FALLIDO' => 'Falló una comprobación de seguridad',
        'QUITO_SEGUNDO_FACTOR' => 'Quitó el segundo factor',
        'INVITO' => 'Invitó',
        'REENVIO_INVITACION' => 'Reenvió la invitación',
        'ACEPTO_INVITACION' => 'Aceptó la invitación',
        'MODIFICO' => 'Modificó',
        'CAMBIO_PERMISOS' => 'Cambió permisos',
        'SUSPENDIO' => 'Suspendió',
        'REACTIVO' => 'Reactivó',
        'CERRO_SESIONES' => 'Cerró las sesiones',
        'CREO' => 'Creó',
        'CREO_TARIFA' => 'Registró un precio',
        'CERRO_TARIFA' => 'Cerró la vigencia',
        'ANULO_TARIFA' => 'Anuló una tarifa',
        'REABRIO_TARIFA' => 'Volvió a dejar vigente',
        'SUBIO_DOCUMENTO' => 'Subió',
        'RENOVO_DOCUMENTO' => 'Renovó',
        'ABRIO_DOCUMENTO' => 'Abrió',
        'CONSULTO' => 'Consultó',
        'QUITO' => 'Quitó',
        'DESACTIVO' => 'Desactivó',
        'ACTIVO' => 'Activó',
        'INTENTO_SIN_PERMISO' => 'Intento sin permiso',
        'EXPORTO' => 'Exportó a Excel',
    ];

    private const POR_GRUPO = [
        'INGRESOS' => ['INGRESO', 'INGRESO_FALLIDO', 'INGRESO_EN_PAUSA', 'SALIO', 'SESION_CERRADA_POR_CODIGO_REPETIDO', 'CERRO_SESIONES'],
        'CONTRASENAS' => ['CAMBIO_CONTRASENA', 'ACTIVO_SEGUNDO_FACTOR', 'DESACTIVO_SEGUNDO_FACTOR', 'RENOVO_CODIGOS_DE_RESPALDO', 'SEGUNDO_FACTOR_FALLIDO', 'QUITO_SEGUNDO_FACTOR'],
        'PERMISOS' => ['INVITO', 'REENVIO_INVITACION', 'ACEPTO_INVITACION', 'CAMBIO_PERMISOS', 'SUSPENDIO', 'REACTIVO', 'QUITO_SEGUNDO_FACTOR'],
        'SIN_PERMISO' => ['INTENTO_SIN_PERMISO'],
        'EXPORTACIONES' => ['EXPORTO'],
    ];

    /** Gestionar usuarios y cambiar tarifas son acciones críticas (doc 17). */
    public const CRITICAS = ['INVITO', 'CAMBIO_PERMISOS', 'SUSPENDIO', 'REACTIVO', 'QUITO_SEGUNDO_FACTOR', 'CREO_TARIFA', 'CERRO_TARIFA', 'ANULO_TARIFA', 'REABRIO_TARIFA'];

    public static function nombre(string $codigo): string
    {
        return self::NOMBRES[$codigo] ?? ucfirst(mb_strtolower(str_replace('_', ' ', $codigo)));
    }

    public static function conocida(string $codigo): bool
    {
        return isset(self::NOMBRES[$codigo]);
    }

    /** @return list<string> */
    public static function delGrupo(string $grupo): array
    {
        return self::POR_GRUPO[$grupo] ?? [];
    }
}
