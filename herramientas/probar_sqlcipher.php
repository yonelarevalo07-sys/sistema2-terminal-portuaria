<?php

declare(strict_types=1);

use App\Nucleo\Config;
use App\Nucleo\Db;
use App\Nucleo\Migrador;

require __DIR__.'/../app/Nucleo/Config.php';
require __DIR__.'/../app/Nucleo/Db.php';
require __DIR__.'/../app/Nucleo/Migrador.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$directorio = sys_get_temp_dir().'/sistema2-cipher-'.bin2hex(random_bytes(12));
if (!mkdir($directorio, 0700)) {
    throw new RuntimeException('No se pudo crear el directorio temporal.');
}
$ruta = $directorio.'/prueba.sqlite';
$archivoClave = $directorio.'/prueba.key';
$clave = bin2hex(random_bytes(32));

function escribirClave(string $ruta, string $valor): void
{
    if (file_put_contents($ruta, $valor, LOCK_EX) !== strlen($valor)) {
        throw new RuntimeException('No se pudo guardar la clave temporal.');
    }
}

function verificar(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
    echo $mensaje, PHP_EOL;
}

function debeRechazar(string $mensajeDb): void
{
    Db::reiniciar();
    try {
        Db::conexion();
    } catch (RuntimeException $error) {
        if (str_contains($error->getMessage(), $mensajeDb)) {
            return;
        }
        throw $error;
    }
    throw new RuntimeException('La conexión se abrió cuando debía rechazarse.');
}

try {
    if (PHP_OS_FAMILY !== 'Linux' || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        throw new RuntimeException('Se requiere Linux y PDO SQLite enlazado a SQLCipher.');
    }
    $version = (new PDO('sqlite::memory:'))->query('PRAGMA cipher_version')->fetchColumn();
    if ($version === false) {
        throw new RuntimeException('PDO SQLite no está enlazado a SQLCipher.');
    }
    Config::establecer(['entorno' => 'produccion', 'db' => ['ruta' => $ruta, 'clave' => $archivoClave]]);
    escribirClave($archivoClave, $clave);
    Migrador::ejecutar(__DIR__.'/../database/migraciones');
    $tablas = Db::conexion()->query(
        "SELECT count(*) FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'"
    )->fetchColumn();
    verificar((int) $tablas === 70, 'Migraciones: 70 tablas del proyecto en la base cifrada.');
    Db::conexion()->exec("CREATE TABLE comprobacion (marca TEXT); INSERT INTO comprobacion VALUES ('cifrado activo')");
    Db::reiniciar();
    verificar(Db::cifrada() && Db::conexion()->query('SELECT marca FROM comprobacion')->fetchColumn() === 'cifrado activo',
        'Clave correcta: abrió la base y leyó el registro.');
    Db::reiniciar();
    verificar(file_get_contents($ruta, false, null, 0, 16) !== "SQLite format 3\0",
        'Cabecera: el archivo no usa el formato SQLite en claro.');

    escribirClave($archivoClave, bin2hex(random_bytes(32)));
    debeRechazar('No se pudo abrir la base de datos');
    echo "Clave incorrecta: conexión rechazada.\n";
    unlink($archivoClave);
    debeRechazar('SQLCipher es obligatorio en producción');
    echo "Sin clave: conexión rechazada en producción.\n";

    escribirClave($archivoClave, $clave);
    verificar(Db::conexion()->query('SELECT marca FROM comprobacion')->fetchColumn() === 'cifrado activo',
        "SQLCipher $version: la base se reabrió después de los rechazos.");
} finally {
    Db::reiniciar();
    foreach ([$archivoClave, $ruta, $ruta.'-wal', $ruta.'-shm', $ruta.'-journal'] as $archivo) {
        if (is_file($archivo)) {
            unlink($archivo);
        }
    }
    rmdir($directorio);
}
