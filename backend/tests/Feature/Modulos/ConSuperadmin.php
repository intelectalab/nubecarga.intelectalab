<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Acceso\Dominio\CodigoTemporal;
use App\Modulos\Superadmin\Aplicacion\Cuentas;
use App\Modulos\Superadmin\Interfaz\SesionController;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\ConEmpresas;

/** Una persona del equipo de NubeCarga que ya ingresó, con sus tablas limpias. */
trait ConSuperadmin
{
    use ConEmpresas {
        setUp as conEmpresa;
    }

    private const CORREO = 'equipo@nubecarga.test';

    private const FRASE = 'puente largo sobre el Rímac';

    protected function setUp(): void
    {
        $this->conEmpresa();
        cache()->flush();
        $dueno = DB::connection('pgsql_dueno');
        $dueno->table('plan_version')->where('version', '>', 1)->delete();
        $dueno->table('dato_negocio')->update(['razon_social' => 'GRUPO DE SOLUCIONES CREATIVAS', 'ruc' => '20607431117', 'direccion' => null, 'correo' => null, 'whatsapp' => null, 'correo_avisos' => null]);
        $dueno->table('reclamacion_contador')->update(['ultimo' => 0]);
        foreach (['empresa_plan', 'reclamacion', 'blog_articulo', 'documento_legal', 'solicitud_nota', 'solicitud_demo', 'superadmin_auditoria', 'superadmin_sesion', 'superadmin_usuario'] as $tabla) {
            $dueno->table($tabla)->delete();
        }
    }

    private function enlace(string $nombre = 'Persona del Equipo'): string
    {
        return Str::after($this->app->make(Cuentas::class)->preparar($nombre, self::CORREO), '#');
    }

    private function codigo(int $despues = 0): string
    {
        return $this->codigoDe(self::CORREO, $despues);
    }

    private function codigoDe(string $correo, int $despues = 0): string
    {
        $secreto = decrypt($this->plataforma()->table('superadmin_usuario')->where('email', $correo)->value('secreto'), false);

        return CodigoTemporal::calcular($secreto, CodigoTemporal::paso(now()->getTimestamp()) + $despues);
    }

    private function plataforma(): Connection
    {
        return DB::connection('pgsql_plataforma');
    }

    /** Activa la cuenta e ingresa de verdad. */
    private function entrar(): void
    {
        $this->pedir('POST', '/superadmin/activacion', ['enlace' => $this->enlace(), 'clave' => self::FRASE, 'codigo' => $this->codigo()])->assertOk();
        $this->travel(1)->minutes();
        $this->ingresar()->assertOk();
    }

    private function ingresar(string $correo = self::CORREO): TestResponse
    {
        $r = $this->pedir('POST', '/superadmin/ingreso', ['correo' => $correo, 'clave' => self::FRASE])->assertOk();
        $this->withUnencryptedCookie(SesionController::PENDIENTE, $r->getCookie(SesionController::PENDIENTE, false)->getValue());
        $r = $this->pedir('POST', '/superadmin/ingreso/codigo', ['codigo' => $this->codigoDe($correo)]);
        if ($r->isOk()) {
            $this->withUnencryptedCookie(SesionController::COOKIE, $r->getCookie(SesionController::COOKIE, false)->getValue());
        }

        return $r;
    }
}
