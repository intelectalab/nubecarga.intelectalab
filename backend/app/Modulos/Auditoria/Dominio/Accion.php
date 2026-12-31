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
        'TARIFAS' => 'Tarifas, recargos y costos',
        'COTIZACIONES' => 'Cotizaciones',
        'VIAJES' => 'Solicitudes y órdenes de viaje',
        'GUIAS' => 'Guías de remisión',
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
        'CREO_RECARGO' => 'Registró un recargo',
        'CERRO_RECARGO' => 'Cerró la vigencia',
        'ANULO_RECARGO' => 'Anuló un recargo',
        'REABRIO_RECARGO' => 'Volvió a dejar vigente',
        'CREO_COSTO' => 'Registró un costo',
        'CERRO_COSTO' => 'Cerró la vigencia',
        'ANULO_COSTO' => 'Anuló un costo',
        'REABRIO_COSTO' => 'Volvió a dejar vigente',
        'EMITIO_COTIZACION' => 'Emitió una cotización',
        'DESCARTO_COTIZACION' => 'Descartó un borrador',
        'ENVIO_COTIZACION' => 'Envió una cotización',
        'ACEPTO_COTIZACION' => 'Marcó como aceptada',
        'RECHAZO_COTIZACION' => 'Marcó como rechazada',
        'CREO_SOLICITUD' => 'Registró una solicitud',
        'ANULO_SOLICITUD' => 'Anuló una solicitud',
        'PROGRAMO_VIAJE' => 'Programó una orden',
        'DESCARTO_VIAJE' => 'Descartó un borrador',
        'ANULO_VIAJE' => 'Anuló una orden',
        'REGISTRO_PASO' => 'Registró un paso del viaje',
        'CAMBIO_CONDUCTOR' => 'Cambió de conductor',
        'REGISTRO_INCIDENCIA' => 'Registró una incidencia',
        'RETOMO_VIAJE' => 'Registró que retomó el viaje',
        'CERRO_INCIDENCIA' => 'Cerró una incidencia',
        'ANULO_INCIDENCIA' => 'Anuló una incidencia',
        'SUBIO_EVIDENCIA' => 'Subió una evidencia',
        'ABRIO_EVIDENCIA' => 'Abrió una evidencia',
        'EMITIO_GUIA' => 'Envió una guía de remisión',
        'GUIA_ACEPTADA' => 'Guía aceptada',
        'GUIA_RECHAZADA' => 'Guía rechazada',
        'GUIA_SIN_RESPUESTA' => 'Envío de guía sin respuesta',
        'REINTENTO_GUIA' => 'Volvió a enviar una guía',
        'DESCARGO_GUIA' => 'Descargó guías',
        'ANULO_GUIA' => 'Anuló una guía',
        'PIDE_GUIA_EVENTO' => 'Falta una guía por evento',
        'ANOTO_GUIA_EVENTO' => 'Anotó una guía por evento',
        'DESCARTO_GUIA_EVENTO' => 'La guía por evento no corresponde',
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

    /** Gestionar usuarios, cambiar tarifas y cambiar el costeo son acciones críticas (doc 17). */
    public const CRITICAS = ['INVITO', 'CAMBIO_PERMISOS', 'SUSPENDIO', 'REACTIVO', 'QUITO_SEGUNDO_FACTOR', 'CREO_TARIFA', 'CERRO_TARIFA', 'ANULO_TARIFA', 'REABRIO_TARIFA',
        'CREO_RECARGO', 'CERRO_RECARGO', 'ANULO_RECARGO', 'REABRIO_RECARGO', 'CREO_COSTO', 'CERRO_COSTO', 'ANULO_COSTO', 'REABRIO_COSTO'];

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
