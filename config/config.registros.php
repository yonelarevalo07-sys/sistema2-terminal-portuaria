<?php

$storage = dirname(__DIR__) . '/storage/registros';
$claves = $storage . '/claves';

return [
    'entorno' => 'desarrollo',
    'registros_propios' => true,
    'zona_horaria' => 'America/Lima',
    'db' => [
        'ruta' => $storage . '/app_data.sqlite',
        'clave' => $claves . '/sqlcipher.key',
    ],
    'claves' => [
        'jwt_privada' => $claves . '/jwt_privada.pem',
        'jwt_publica' => $claves . '/jwt_publica.pem',
        'hmac' => $claves . '/hmac.key',
    ],
    'cookies' => [
        'sesion' => 'tpbs_registros_sesion',
        'csrf' => 'tpbs_registros_csrf',
    ],
    'tickets' => ['ruta' => $storage . '/tickets'],
    'reportes' => ['ruta' => $storage . '/reportes'],
    'logs' => ['ruta' => $storage . '/logs'],
    'url_base' => 'http://127.0.0.1:18766',
];
