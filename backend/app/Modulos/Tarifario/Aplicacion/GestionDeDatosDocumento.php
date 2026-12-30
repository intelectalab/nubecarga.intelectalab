<?php

namespace App\Modulos\Tarifario\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Tarifario\Infraestructura\LogoDeEmpresa;
use App\Modulos\Tarifario\Infraestructura\Modelos\DatosDocumento;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Lo que cambia aquí sale en las cotizaciones nuevas; las emitidas conservan lo que tenían. */
final class GestionDeDatosDocumento
{
    public function __construct(private readonly LogoDeEmpresa $logos, private readonly Auditoria $auditoria, private readonly ContextoTenant $contexto) {}

    /** @param array<string, ?string> $textos ya validados: los de DatosDocumento::TEXTOS */
    public function guardar(array $textos, ?UploadedFile $logo, bool $quitarLogo, Request $request): void
    {
        $nuevo = $logo === null ? null : $this->logos->guardar($logo);
        try {
            DB::transaction(function () use ($textos, $nuevo, $quitarLogo, $request): void {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['datos-documento:'.$this->contexto->idObligatorio()]);
                $propios = DatosDocumento::first() ?? new DatosDocumento;
                $antes = $this->foto($propios);
                $logoDeAntes = $propios->logo_s3;
                $propios->fill($textos + ['logo_s3' => $nuevo ?? ($quitarLogo ? null : $logoDeAntes)])->save();
                $despues = ['logo' => $nuevo !== null && $logoDeAntes !== null ? 'otra imagen' : $this->foto($propios)['logo']] + $this->foto($propios);
                if ($antes !== $despues) {
                    $this->auditoria->registrar('MODIFICO', 'datos_documento', $propios->id, $request->user()->id, $antes, $despues, $request);
                }
            });
        } catch (Throwable $e) {
            if ($nuevo !== null) {
                $this->logos->descartar($nuevo);
            }
            throw $e;
        }
    }

    private function foto(DatosDocumento $d): array
    {
        return ['logo' => $d->logo_s3 === null ? null : 'con imagen', 'direccion' => $d->direccion, 'telefono' => $d->telefono, 'correo' => $d->correo, 'condiciones' => $d->condiciones];
    }
}
