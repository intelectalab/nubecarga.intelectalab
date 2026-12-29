<?php

use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Http\RespuestaDeError;
use App\Compartido\Http\SoloMismoSitio;
use App\Compartido\Tenencia\EmpezarSinTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [EmpezarSinTenant::class, SoloMismoSitio::class]);
        $middleware->redirectGuestsTo(fn () => null);
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Son respuestas esperadas para la persona, no fallas del sistema.
        $exceptions->dontReport(ErrorDeNegocio::class);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(
            fn (Throwable $e, Request $request) => $request->is('api/*') ? RespuestaDeError::desde($e) : null,
        );
    })->create();
