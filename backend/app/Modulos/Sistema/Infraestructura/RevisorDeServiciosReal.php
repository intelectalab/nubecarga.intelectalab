<?php

namespace App\Modulos\Sistema\Infraestructura;

use App\Modulos\Sistema\Aplicacion\RevisorDeServicios;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class RevisorDeServiciosReal implements RevisorDeServicios
{
    public function revisar(): array
    {
        return [
            'base_de_datos' => $this->responde(fn () => DB::select('SELECT 1')),
            'redis' => $this->responde(fn () => Redis::connection()->ping()),
            'almacenamiento' => $this->responde(fn () => Storage::disk('s3')->getClient()->headBucket([
                'Bucket' => config('filesystems.disks.s3.bucket'),
            ])),
        ];
    }

    private function responde(callable $prueba): bool
    {
        try {
            $prueba();

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
