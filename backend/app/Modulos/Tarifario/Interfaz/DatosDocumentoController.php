<?php

namespace App\Modulos\Tarifario\Interfaz;

use App\Modulos\Tarifario\Aplicacion\GestionDeDatosDocumento;
use App\Modulos\Tarifario\Infraestructura\LogoDeEmpresa;
use App\Modulos\Tarifario\Infraestructura\Modelos\DatosDocumento;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/** Logo, dirección y condiciones que salen en las cotizaciones. Solo para el administrador. */
final class DatosDocumentoController
{
    public function __construct(private readonly GestionDeDatosDocumento $gestion) {}

    public function ver(Request $request, LogoDeEmpresa $logos): JsonResponse
    {
        $propios = DatosDocumento::first() ?? new DatosDocumento;
        $empresa = $request->user()->tenant;

        return $this->datos(array_combine(DatosDocumento::TEXTOS, array_map(fn (string $c) => $propios->$c, DatosDocumento::TEXTOS)) + [
            'logo' => $logos->incrustado($propios->logo_s3), 'empresa' => $empresa->nombre(), 'ruc' => $empresa->ruc,
        ]);
    }

    public function guardar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'direccion' => ['nullable', 'string', 'max:250'],
            'telefono' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\/ .-]+$/'],
            'correo' => ['bail', 'nullable', 'string', 'max:254', 'email:rfc,filter'],
            'condiciones' => ['nullable', 'string', 'max:2000'],
            'quitar_logo' => ['nullable', 'boolean'],
            'logo' => ['nullable', function (string $campo, mixed $valor, Closure $falla): void {
                $problema = $valor instanceof UploadedFile ? LogoDeEmpresa::problema($valor) : 'Elija la imagen del logo.';
                if ($problema !== null) {
                    $falla($problema);
                }
            }],
        ], [
            'telefono.regex' => 'Escriba solo números, espacios y los signos + ( ) / - .',
            'correo.email' => 'Escriba un correo válido, por ejemplo ventas@empresa.pe.',
        ], ['direccion' => 'la dirección', 'telefono' => 'el teléfono', 'correo' => 'el correo', 'condiciones' => 'las condiciones']);
        $textos = [];
        foreach (DatosDocumento::TEXTOS as $campo) {
            $textos[$campo] = trim($datos[$campo] ?? '') ?: null;
        }
        $this->gestion->guardar($textos, $request->file('logo'), (bool) ($datos['quitar_logo'] ?? false), $request);

        return $this->datos((object) []);
    }

    private function datos(array|object $datos): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []]);
    }
}
