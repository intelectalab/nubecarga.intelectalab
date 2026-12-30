<?php

namespace App\Modulos\Sitio\Aplicacion;

use App\Modulos\Sitio\Dominio\HojaDeReclamacion;
use App\Modulos\Sitio\Infraestructura\EnviarCopiaDeReclamacion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class RegistrarReclamacion
{
    /** Reemplaza a la firma en el libro virtual. */
    public const CONFORMIDAD = 'Declaro que los datos son verdaderos y acepto recibir la copia de esta hoja y su respuesta en el correo que escribí.';

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, string>
     */
    public function ejecutar(array $datos, ?string $ip): array
    {
        $ahora = now()->startOfSecond();
        $vence = HojaDeReclamacion::vence($ahora);
        $hoja = $datos + ['id' => Str::ulid()->toRfc4122(), 'codigo_libro' => HojaDeReclamacion::LIBRO, 'conformidad_texto' => self::CONFORMIDAD, 'ip' => $ip, 'vence' => $vence->toDateString(), 'created_at' => $ahora];
        $hoja['correlativo'] = DB::transaction(function () use ($hoja): int {
            $n = DB::selectOne('UPDATE reclamacion_contador SET ultimo = ultimo + 1 RETURNING ultimo')->ultimo;
            DB::table('reclamacion')->insert($hoja + ['correlativo' => $n]);

            return $n;
        });

        // La hoja ya está guardada y numerada: si la cola falla, no hay que registrarla otra vez.
        try {
            EnviarCopiaDeReclamacion::dispatch(['created_at' => $ahora->toIso8601String()] + $hoja, false);
            EnviarCopiaDeReclamacion::dispatch(['created_at' => $ahora->toIso8601String()] + $hoja, true);
        } catch (Throwable $e) {
            report($e);
        }

        return ['numero' => HojaDeReclamacion::numero($hoja['correlativo'], $ahora), 'codigo' => HojaDeReclamacion::LIBRO, 'fecha' => $ahora->toIso8601String(), 'vence' => $vence->toDateString()];
    }
}
