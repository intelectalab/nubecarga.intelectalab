<?php

namespace App\Modulos\Guias\Dominio;

/** Lo que sustenta la carga. Los códigos son los del catálogo 61 de SUNAT (R.S. 108-2026, anexo I). */
enum DocumentoRelacionado: string
{
    case GuiaRemitente = '09';
    case Factura = '01';
    case Boleta = '03';
    case LiquidacionDeCompra = '04';
    case Dam = '50';
    case DeclaracionSimplificada = '52';
    case CitaDelPuerto = '92';
    case ManifiestoDeCarga = '91';
    case ConstanciaDeDetraccion = '80';
    case Scop = '81';

    public const MAXIMO = 50;

    public function nombre(): string
    {
        return match ($this) {
            self::GuiaRemitente => 'Guía del remitente',
            self::Factura => 'Factura',
            self::Boleta => 'Boleta de venta',
            self::LiquidacionDeCompra => 'Liquidación de compra',
            self::Dam => 'Declaración de aduanas (DAM)',
            self::DeclaracionSimplificada => 'Declaración simplificada (DS)',
            self::CitaDelPuerto => 'Cita u orden de entrega del puerto',
            self::ManifiestoDeCarga => 'Manifiesto de carga',
            self::ConstanciaDeDetraccion => 'Constancia de detracción',
            self::Scop => 'Autorización SCOP (combustibles)',
        };
    }

    /** Los que prueban de dónde sale la carga cuando el remitente no emite su guía. La cita y el manifiesto no bastan. */
    public function sustentaLaCarga(): bool
    {
        return ! in_array($this, [self::GuiaRemitente, self::CitaDelPuerto, self::ManifiestoDeCarga], true);
    }

    /** Las que llevan serie y número: «T001-123». */
    public function llevaSerie(): bool
    {
        return in_array($this, [self::GuiaRemitente, self::Factura, self::Boleta, self::LiquidacionDeCompra], true);
    }

    /** Qué está mal en el número, o null. */
    public function problema(string $numero): ?string
    {
        return match (true) {
            $this->llevaSerie() => preg_match('/^[A-Z0-9]{4}-\d{1,8}$/', $numero) ? null : 'Escriba la serie y el número, por ejemplo T001-1234.',
            default => preg_match('/^[A-Z0-9][A-Z0-9\/-]{2,29}$/', $numero) ? null : 'Escriba el número del documento, sin espacios.',
        };
    }
}
