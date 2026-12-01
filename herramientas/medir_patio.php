<?php

// Prueba local: nunca carga config/config.php ni abre la base instalada.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/vendor/autoload.php';
use App\Nucleo\{Auth, Claves, Config, Contexto, Db, Migrador, Roles};
use App\Modulos\M02Patio\Modelo as Patio;
use App\Modulos\M17Reportes\Modelo as Reportes;
$carpeta = sys_get_temp_dir() . '/sistema2-perf-' . bin2hex(random_bytes(6));
mkdir($carpeta, 0700);
$resultado = null;
try {
    Claves::crear($carpeta);
    Config::establecer([
        'entorno' => 'desarrollo',
        'db' => ['ruta' => ':memory:'],
        'claves' => ['jwt_privada' => $carpeta . '/jwt_privada.pem', 'jwt_publica' => $carpeta . '/jwt_publica.pem'],
    ]);
    Migrador::ejecutar(dirname(__DIR__) . '/database/migraciones');
    Roles::sembrar();
    Db::conexion()->exec("INSERT INTO tbl_2_usuarios(id,nombre,email,password_hash,rol_id) VALUES(1,'Prueba','prueba@localhost.test','x',1)");
    $_COOKIE['tpbs_sesion'] = Auth::emitirToken(['id' => 1]);
    $t = hrtime(true);
    \Tests\Soporte\PatioLleno::poblar();
    $preparacion = (hrtime(true) - $t) / 1000000.0;
    $ms = [];
    $bytes = 0;
    for ($i = 0; $i < 5; $i++) {
        $t = hrtime(true);
        $datos = Patio::posicionesOcupadas();
        $json = json_encode($datos, JSON_THROW_ON_ERROR);
        $ms[] = (hrtime(true) - $t) / 1000000.0;
        $bytes = strlen($json);
        if (count($datos) !== 8000) {
            throw new RuntimeException('Faltan contenedores.');
        }
        unset($datos, $json);
    }
    Contexto::establecerModulo('m17');
    $t = hrtime(true);
    $f = Reportes::exportar(7);
    $exportacion = (hrtime(true) - $t) / 1000000.0;
    $csvBytes = fstat($f)['size'];
    $filas = 0;
    while (($r = fgetcsv($f, 0, ',', '"', '')) !== false) {
        if (($r[0] ?? '') === 'Pasos por la puerta') {
            $filas++;
        }
    }
    fclose($f);
    if ($filas !== 8000) {
        throw new RuntimeException('El CSV omite registros.');
    }
    $resultado = [
        'origen' => 'SQLite en memoria; datos sintéticos; base instalada intacta',
        'contenedores' => 8000,
        'preparacion_ms' => round($preparacion, 2),
        'api_serializada_ms' => array_map(fn($v) => round($v, 2), $ms),
        'api_bytes' => $bytes,
        'csv_ms' => round($exportacion, 2),
        'csv_filas_datos' => $filas,
        'csv_bytes' => $csvBytes,
        'memoria_pico_mb' => round(memory_get_peak_usage(true) / 1048576, 2),
    ];
} finally {
    Db::reiniciar();
    Auth::reiniciar();
    Config::establecer([]);
    unset($_COOKIE['tpbs_sesion']);
    foreach (glob($carpeta . '/*') as $archivo) {
        unlink($archivo);
    }
    rmdir($carpeta);
}
echo json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
