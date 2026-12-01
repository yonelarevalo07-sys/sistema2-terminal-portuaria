<?php

ini_set('display_errors', '0');
// Avisos y notices se vuelven excepciones: el catch final los registra y responde la página 500.
set_error_handler(function (int $nivel, string $mensaje, string $archivo, int $linea): bool {
    if (!(error_reporting() & $nivel)) {
        return false;
    }
    throw new ErrorException($mensaje, 0, $nivel, $archivo, $linea);
});

use App\Nucleo\Config;
use App\Nucleo\Db;
use App\Nucleo\Enrutador;
use App\Nucleo\ErrorHttp;
use App\Nucleo\Http;
use App\Nucleo\RutaNoEncontrada;

$raiz = dirname(__DIR__);

function responderError(int $codigo): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($codigo);
    if (class_exists(Http::class)) {
        echo Http::paginaError($codigo);
    } else {
        echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Error del sistema</title><h1>Error del sistema</h1><p>Ocurrió un error. Inténtelo de nuevo más tarde.</p></html>';
    }
    exit;
}

function registrarError(Throwable $t): void
{
    $linea = date('c') . ' ' . $t::class . ': ' . $t->getMessage() . ' en ' . $t->getFile() . ':' . $t->getLine()
        . "\n" . $t->getTraceAsString() . "\n";
    $carpeta = class_exists(Config::class) ? Config::get('logs.ruta', dirname(__DIR__) . '/storage/logs') : dirname(__DIR__) . '/storage/logs';
    @file_put_contents($carpeta . '/errores.log', $linea, FILE_APPEND | LOCK_EX);
}

ob_start();
try {
    require $raiz . '/vendor/autoload.php';
    foreach (Http::cabecerasSeguridad() as $nombre => $valor) header("$nombre: $valor");
    header('Cache-Control: no-store');
    \App\Nucleo\Contexto::reiniciar();
    Config::cargar($raiz . '/config/config.registros.php');
    // En producción sin SQLCipher lanza RuntimeException: se registra y se responde 500 genérico.
    Db::conexion();
    Enrutador::cargarModulos($raiz . '/app/Modulos');
    $ruta = Enrutador::resolver(
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'
    );
    if ($ruta['permiso'] !== 'publico') {
        if (\App\Nucleo\Auth::usuario() === null) { header('Location: /login', true, 303); exit; }
        [$modulo, $accion] = explode('.', $ruta['permiso']);
        \App\Nucleo\Permisos::exigir($modulo, $accion);
        \App\Nucleo\Contexto::establecerModulo($modulo);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') \App\Nucleo\Csrf::verificar();
    [$clase, $metodo] = $ruta['accion'];
    (new $clase())->$metodo(...array_values($ruta['params']));
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
} catch (RutaNoEncontrada) {
    responderError(404);
} catch (ErrorHttp $e) {
    // Corte esperado (403 sin permiso, 419 formulario vencido): no es un fallo, no se registra.
    responderError($e->codigo);
} catch (Throwable $t) {
    registrarError($t);
    responderError(500);
}
