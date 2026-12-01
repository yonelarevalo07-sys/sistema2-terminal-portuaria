<?php

// Genera las claves JWT (RSA), HMAC y SQLCipher que falten para la instalación.
use App\Nucleo\{Claves, Config};

$raiz = dirname(__DIR__);
require $raiz . '/vendor/autoload.php';

try {
    Config::cargar($raiz . '/config/config.registros.php');
    $carpeta = dirname(Config::get('claves.jwt_privada'));
    if (!is_dir($carpeta) && !@mkdir($carpeta, 0700, true) && !is_dir($carpeta)) {
        throw new RuntimeException('No se pudo preparar la carpeta de claves.');
    }
    $creados = Claves::crear($carpeta);
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

if ($creados === []) {
    echo 'Las claves ya existían; no se cambió nada.' . PHP_EOL;
}
foreach ($creados as $nombre) {
    echo "Creada: $nombre" . PHP_EOL;
}
