<?php

use App\Compartido\DatosPrueba;
use App\Nucleo\{Config, Db, Permisos};

return static function (): void {
    Permisos::exigir('admin', 'editar');
    $pdo = Db::conexion();
    $consulta = $pdo->prepare('SELECT 1 FROM tbl_2_m4_config WHERE parametro=?');
    $consulta->execute([DatosPrueba::MARCA_OPERATIVA]);
    if ($consulta->fetchColumn() !== false) {
        return;
    }

    $zona = new DateTimeZone((string) Config::get('zona_horaria', 'America/Lima'));
    $ahora = new DateTimeImmutable('now', $zona);
    $cargarPatios = require __DIR__ . '/patios_practica.php';
    $cargarEstiba = require __DIR__ . '/estiba_practica.php';
    $cargarOperaciones = require __DIR__ . '/operaciones_practica.php';
    $estiba = $cargarEstiba(['fecha' => $ahora->format('Y-m-d')]);
    $operaciones = $cargarOperaciones($ahora);
    $patios = $cargarPatios($ahora);
    $completar = require __DIR__ . '/modulos_practica.php';
    $completar($ahora, $estiba['visitas'][0]['id']);

    if ($estiba['buques'] !== 4 || count($estiba['planes']) !== 4
        || count($patios) !== 7 || $pdo->query('PRAGMA foreign_key_check')->fetch() !== false) {
        throw new RuntimeException('No se pudo completar la carga inicial de buques y patios.');
    }

    $marca = $pdo->prepare('INSERT INTO tbl_2_m4_config(parametro,valor) VALUES (?,?)');
    $marca->execute([
        DatosPrueba::MARCA_OPERATIVA,
        json_encode(compact('patios', 'estiba', 'operaciones'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
    ]);
};
