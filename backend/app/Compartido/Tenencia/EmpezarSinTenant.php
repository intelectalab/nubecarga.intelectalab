<?php

namespace App\Compartido\Tenencia;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Ninguna petición hereda la empresa de la anterior. La fija después la sesión. */
final class EmpezarSinTenant
{
    public function __construct(private readonly ContextoTenant $contexto) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->contexto->limpiar();

        return $next($request);
    }

    public function terminate(): void
    {
        $this->contexto->limpiar();
    }
}
