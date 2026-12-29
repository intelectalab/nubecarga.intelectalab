<?php

namespace App\Modulos\Auditoria\Infraestructura;

use App\Compartido\Tenencia\PerteneceATenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Solo lectura: quien escribe es Compartido\Auditoria. */
class Evento extends Model
{
    use PerteneceATenant;

    protected $table = 'log_auditoria';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $casts = ['fecha_hora' => 'datetime', 'valores_antes' => 'array', 'valores_despues' => 'array'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class)->withTrashed();
    }

    public function save(array $options = []): bool
    {
        throw new LogicException('La auditoría no se modifica.');
    }
}
