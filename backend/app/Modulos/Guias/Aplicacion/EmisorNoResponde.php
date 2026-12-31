<?php

namespace App\Modulos\Guias\Aplicacion;

use RuntimeException;

/** No se pudo llegar al emisor. No es un rechazo: se vuelve a intentar. */
final class EmisorNoResponde extends RuntimeException {}
