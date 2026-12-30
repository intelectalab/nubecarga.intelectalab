<?php

namespace App\Modulos\Sitio\Dominio;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/** Reglas del libro de reclamaciones (D.S. 011-2011-PCM y sus cambios de 2014 y 2022). */
final class HojaDeReclamacion
{
    /** Código de identificación de este libro. Si algún día hay un local con su propio libro, llevará otro. */
    public const LIBRO = 'NC-WEB-01';

    public const DIAS_HABILES = 15;

    public const TIPOS = ['RECLAMO' => 'Reclamo', 'QUEJA' => 'Queja'];

    public const DOCUMENTOS = ['DNI' => 'DNI', 'CE' => 'Carné de extranjería', 'PASAPORTE' => 'Pasaporte', 'RUC' => 'RUC'];

    public const BIENES = ['SERVICIO' => 'Servicio', 'PRODUCTO' => 'Producto'];

    public const NOTA = 'La formulación del reclamo no impide acudir a otras vías de solución de controversias ni es requisito previo para interponer una denuncia ante el Indecopi.';

    /** Como en el formato oficial: nueve cifras y el año. */
    public static function numero(int $correlativo, DateTimeInterface $fecha): string
    {
        return sprintf('%09d-%s', $correlativo, CarbonImmutable::instance($fecha)->setTimezone('America/Lima')->format('Y'));
    }

    /** Cuenta de lunes a viernes sin descontar feriados: con feriados de por medio la fecha cae antes del plazo legal, nunca después. */
    public static function vence(DateTimeInterface $registro): CarbonImmutable
    {
        return CarbonImmutable::instance($registro)->setTimezone('America/Lima')->startOfDay()->addWeekdays(self::DIAS_HABILES);
    }

    /** Días hábiles desde hoy hasta la fecha límite; 0 si es hoy. */
    public static function diasQueQuedan(DateTimeInterface $vence): int
    {
        $hoy = CarbonImmutable::now('America/Lima')->startOfDay();

        return (int) $hoy->diffInWeekdays(CarbonImmutable::parse($vence->format('Y-m-d'), 'America/Lima'));
    }

    /** La hoja completa, para los correos y la ficha. @return array<string, string> */
    public static function filas(object $h, string $registrada): array
    {
        return array_filter([
            'Hoja de reclamación' => 'N.° '.self::numero($h->correlativo, CarbonImmutable::parse($registrada)),
            'Código de identificación' => $h->codigo_libro,
            'Fecha y hora' => CarbonImmutable::parse($registrada)->setTimezone('America/Lima')->format('d/m/Y H:i'),
            'Tipo' => self::TIPOS[$h->tipo],
            'Nombre' => $h->nombre,
            'Documento' => self::DOCUMENTOS[$h->documento_tipo].' '.$h->documento_numero,
            'Domicilio' => $h->domicilio,
            'Teléfono' => $h->telefono,
            'Correo' => $h->email,
            'Madre, padre o apoderado' => $h->menor ? implode(', ', array_filter([$h->apoderado_nombre, $h->apoderado_domicilio, $h->apoderado_telefono, $h->apoderado_email])) : null,
            'Bien contratado' => self::BIENES[$h->bien].': '.$h->descripcion,
            'Monto reclamado' => $h->monto_centimos === null ? null : 'S/ '.number_format(intdiv($h->monto_centimos, 100)).'.'.sprintf('%02d', $h->monto_centimos % 100),
            'Detalle' => $h->detalle,
            'Pedido' => $h->pedido,
        ], fn (?string $v) => $v !== null && $v !== '');
    }
}
