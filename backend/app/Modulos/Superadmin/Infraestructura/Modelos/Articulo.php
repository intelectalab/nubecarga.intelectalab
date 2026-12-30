<?php

namespace App\Modulos\Superadmin\Infraestructura\Modelos;

use App\Modulos\Sitio\Dominio\Categoria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Articulo extends Model
{
    use EnPlataforma, SoftDeletes;

    protected $table = 'blog_articulo';

    protected $guarded = [];

    protected $casts = ['categoria' => Categoria::class, 'publicado_at' => 'datetime'];

    /** BORRADOR, PROGRAMADO, PUBLICADO o ARCHIVADO, según cómo esté hoy. */
    public function situacion(): string
    {
        return match (true) {
            $this->trashed() => 'ARCHIVADO',
            $this->estado === 'PUBLICADO' && $this->publicado_at->isFuture() => 'PROGRAMADO',
            default => $this->estado,
        };
    }
}
