<?php

// Aplica todas las migraciones de database/migraciones (son repetibles). Uso: php database/migrar.php

use App\Nucleo\Config;
use App\Nucleo\Migrador;

$raiz = dirname(__DIR__);
require $raiz . '/vendor/autoload.php';
Config::cargar($raiz . '/config/config.registros.php');

try {
    Migrador::ejecutar(__DIR__ . '/migraciones', function (string $nombre): void {
        echo "Aplicada: $nombre\n";
    });
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
