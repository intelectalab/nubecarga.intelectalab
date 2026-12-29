<?php

namespace App\Compartido\Tenencia;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Primera barrera: filtra toda consulta por la empresa actual y la pone al crear. */
trait PerteneceATenant
{
    protected static function bootPerteneceATenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $consulta): void {
            $consulta->where(
                $consulta->getModel()->qualifyColumn('tenant_id'),
                app(ContextoTenant::class)->idObligatorio(),
            );
        });

        static::creating(function (Model $modelo): void {
            // Se pisa cualquier valor recibido: la empresa solo sale del contexto.
            $modelo->setAttribute('tenant_id', app(ContextoTenant::class)->idObligatorio());
        });

        static::updating(function (Model $modelo): void {
            if ($modelo->isDirty('tenant_id')) {
                throw new LogicException('Un registro no puede cambiar de empresa.');
            }
        });
    }
}
