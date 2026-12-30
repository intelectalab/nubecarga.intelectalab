<?php

namespace App\Modulos\Tarifario\Infraestructura\Correos;

use App\Modulos\Acceso\Infraestructura\Correos\CorreoDeCambio;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Arr;
use ReflectionClass;

final class CambioDeTarifas extends Mailable
{
    /** Uno y varios, por entidad de la auditoría. */
    public const NOMBRES = ['tarifa' => ['tarifa', 'tarifas'], 'recargo' => ['recargo', 'recargos'], 'costo_km' => ['costo por kilómetro', 'costos por kilómetro']];

    /** @param array<string, int> $cuantos entidad => cuántos cambió */
    public function __construct(public readonly string $nombre, public readonly string $empresa, public readonly string $quien, public readonly array $cuantos) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Cambio en el tarifario de {$this->empresa}");
    }

    public function content(): Content
    {
        $partes = [];
        foreach (self::NOMBRES as $entidad => [$uno, $varios]) {
            if ($n = $this->cuantos[$entidad] ?? 0) {
                $partes[] = $n === 1 ? "1 {$uno}" : "{$n} {$varios}";
            }
        }

        return new Content(view: 'tarifario::cambio', text: 'tarifario::cambio-texto', with: [
            'que' => "{$this->quien} cambió ".(Arr::join($partes, ', ', ' y ') ?: 'precios').'.',
            // El mismo marco y logo de los demás correos.
            'logo' => dirname((new ReflectionClass(CorreoDeCambio::class))->getFileName()).'/logo.png',
        ]);
    }
}
