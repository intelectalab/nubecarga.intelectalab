<?php

return [
    'driver' => 'argon2id',
    'argon' => [
        'memory' => (int) env('ARGON_MEMORIA', 65536),
        'threads' => 1,
        'time' => (int) env('ARGON_TIEMPO', 4),
        'verify' => true,
    ],
    'rehash_on_login' => true,
];
