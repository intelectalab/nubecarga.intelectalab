<?php

namespace App\Modulos\Superadmin\Dominio;

/** Todo lo que queda anotado en la auditoría del superadmin. */
enum Accion: string
{
    case Ingreso = 'INGRESO';
    case IngresoFallido = 'INGRESO_FALLIDO';
    case Salio = 'SALIO';
    case ActivoCuenta = 'ACTIVO_CUENTA';
    case CreoEmpresa = 'CREO_EMPRESA';
    case SuspendioEmpresa = 'SUSPENDIO_EMPRESA';
    case ReactivoEmpresa = 'REACTIVO_EMPRESA';
    case ReenvioInvitacion = 'REENVIO_INVITACION';
    case RegistroSolicitud = 'REGISTRO_SOLICITUD';
    case CambioEtapa = 'CAMBIO_ETAPA';
    case ArchivoSolicitud = 'ARCHIVO_SOLICITUD';
    case RestauroSolicitud = 'RESTAURO_SOLICITUD';
    case CambioPlan = 'CAMBIO_PLAN';
    case PublicoLegal = 'PUBLICO_LEGAL';
    case DescartoBorrador = 'DESCARTO_BORRADOR';
    case CambioNegocio = 'CAMBIO_NEGOCIO';
    case PublicoArticulo = 'PUBLICO_ARTICULO';
    case CambioArticulo = 'CAMBIO_ARTICULO';
    case RetiroArticulo = 'RETIRO_ARTICULO';
    case ArchivoArticulo = 'ARCHIVO_ARTICULO';
    case RestauroArticulo = 'RESTAURO_ARTICULO';
    case RespondioReclamacion = 'RESPONDIO_RECLAMACION';
    case Exporto = 'EXPORTO';

    public const GRUPOS = ['INGRESOS' => 'Ingresos y salidas', 'EMPRESAS' => 'Empresas', 'SOLICITUDES' => 'Solicitudes', 'PAGINA' => 'Página web', 'RECLAMACIONES' => 'Libro de reclamaciones', 'EXPORTACIONES' => 'Exportaciones'];

    public function nombre(): string
    {
        return match ($this) {
            self::Ingreso => 'Ingresó',
            self::IngresoFallido => 'Falló al ingresar',
            self::Salio => 'Cerró sesión',
            self::ActivoCuenta => 'Activó su cuenta',
            self::CreoEmpresa => 'Creó la empresa',
            self::SuspendioEmpresa => 'Suspendió la empresa',
            self::ReactivoEmpresa => 'Reactivó la empresa',
            self::ReenvioInvitacion => 'Reenvió la invitación',
            self::RegistroSolicitud => 'Registró la solicitud',
            self::CambioEtapa => 'Cambió la etapa',
            self::ArchivoSolicitud => 'Archivó la solicitud',
            self::RestauroSolicitud => 'Restauró la solicitud',
            self::CambioPlan => 'Cambió el plan',
            self::PublicoLegal => 'Publicó el documento',
            self::DescartoBorrador => 'Descartó el borrador',
            self::CambioNegocio => 'Cambió los datos del negocio',
            self::PublicoArticulo => 'Publicó el artículo',
            self::CambioArticulo => 'Cambió el artículo publicado',
            self::RetiroArticulo => 'Quitó el artículo de la página',
            self::ArchivoArticulo => 'Archivó el artículo',
            self::RestauroArticulo => 'Restauró el artículo',
            self::RespondioReclamacion => 'Respondió la hoja de reclamación',
            self::Exporto => 'Exportó a Excel',
        };
    }

    public function grupo(): string
    {
        return match ($this) {
            self::Ingreso, self::IngresoFallido, self::Salio, self::ActivoCuenta => 'INGRESOS',
            self::CreoEmpresa, self::SuspendioEmpresa, self::ReactivoEmpresa, self::ReenvioInvitacion => 'EMPRESAS',
            self::RegistroSolicitud, self::CambioEtapa, self::ArchivoSolicitud, self::RestauroSolicitud => 'SOLICITUDES',
            self::CambioPlan, self::PublicoLegal, self::DescartoBorrador, self::CambioNegocio,
            self::PublicoArticulo, self::CambioArticulo, self::RetiroArticulo, self::ArchivoArticulo, self::RestauroArticulo => 'PAGINA',
            self::RespondioReclamacion => 'RECLAMACIONES',
            self::Exporto => 'EXPORTACIONES',
        };
    }

    /** @return list<string> */
    public static function delGrupo(string $grupo): array
    {
        return array_values(array_map(fn (self $a) => $a->value, array_filter(self::cases(), fn (self $a) => $a->grupo() === $grupo)));
    }
}
