<?php

declare(strict_types=1);

use App\Nucleo\{Auth, Config, Contexto, Db};

require 'vendor/autoload.php';
Config::cargar('config/config.registros.php');
if (PHP_SAPI !== 'cli' || Config::get('entorno') !== 'desarrollo' || !is_file('.instalacion-pruebas-web')) {
    throw new RuntimeException('Este fixture necesita la instalación temporal de la prueba web.');
}
$p = Db::conexion();

function autenticarAdministracion(PDO $pdo, string $modulo): void
{
    $usuario = (int) $pdo->query('SELECT id FROM tbl_2_usuarios WHERE rol_id=1 AND activo=1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($usuario < 1) {
        throw new RuntimeException('Falta la cuenta administradora de la instalación de prueba.');
    }
    $_COOKIE[Config::get('cookies.sesion', Auth::COOKIE)] = Auth::emitirToken(['id' => $usuario]);
    Auth::reiniciar();
    Contexto::establecerModulo($modulo);
}

if (($argv[1] ?? '') === 'entrada-antigua') {
    $entrada = (int) ($argv[2] ?? 0);
    $fecha = (new DateTimeImmutable('now', new DateTimeZone('America/Lima')))->modify('-7 days')->format(DATE_ATOM);
    Db::transaccion(function () use ($p, $entrada, $fecha): void {
        $paso = $p->prepare("UPDATE tbl_2_m5_base SET datos_json=json_set(datos_json,'$.fecha_hora',?) WHERE id=?");
        $paso->execute([$fecha, $entrada]);
        $movimiento = $p->prepare(
            "UPDATE tbl_2_movimientos SET detalle_json=json_set(detalle_json,'$.fecha_hora',?)
             WHERE modulo='m05' AND tipo_evento='gate_entrada' AND CAST(json_extract(detalle_json,'$.gate_id') AS INTEGER)=?"
        );
        $movimiento->execute([$fecha, $entrada]);
        if ($paso->rowCount() !== 1 || $movimiento->rowCount() !== 1) {
            throw new RuntimeException('No se encontró el paso de entrada que acaba de crear el navegador.');
        }
    });
    exit;
}

if (in_array($argv[1] ?? '', ['estiba-lote', 'manifiesto-lote'], true)) {
    $dia = $argv[1] === 'manifiesto-lote' ? '2026-12-26' : '2026-12-25';
    autenticarAdministracion($p, 'm04');
    $buque = (int) $p->query('SELECT id FROM tbl_2_buques ORDER BY id LIMIT 1')->fetchColumn();
    $visita = \App\Modulos\M04OperacionesBuque\Modelo::guardar(null, [
        'buque_id' => (string) $buque, 'muelle' => '2', 'eta' => $dia . 'T08:00',
        'etd' => $dia . 'T20:00', 'descripcion' => 'Prueba web de asignación múltiple de estiba',
    ]);
    $ids = [];
    foreach ([1, 2] as $indice => $numero) {
        $p->prepare("INSERT INTO tbl_2_contenedores(numero,tipo,tamano) VALUES(?,'Dry',20)")
            ->execute([($argv[1] === 'manifiesto-lote' ? 'MLYU' : 'SLYU') . sprintf('%07d', $numero)]);
        $id = (int) $p->lastInsertId();
        if ($argv[1] === 'estiba-lote') {
            \App\Modulos\M04OperacionesBuque\Manifiesto::agregar($visita, $id, $indice);
        }
        $ids[] = $id;
    }
    if ($argv[1] === 'estiba-lote') {
        \App\Modulos\M04OperacionesBuque\Manifiesto::confirmar($visita, 2);
    }
    Contexto::establecerModulo('m01');
    $plan = \App\Modulos\M01Estiba\Modelo::crear($visita, 'Plan de prueba de lotes');
    echo json_encode(['plan' => $plan, 'contenedores' => $ids, 'visita' => $visita], JSON_THROW_ON_ERROR);
    exit;
}

if (($argv[1] ?? '') === 'entrada-lote') {
    autenticarAdministracion($p, 'm05');
    $gate = new \App\Modulos\M05Gate\Modelo(
        new \App\Modulos\M05Gate\ControlesSalida(),
        fn() => new DateTimeImmutable('today 10:00', new DateTimeZone('America/Lima'))
    );
    $ids = [];
    foreach ([1, 2] as $numero) {
        $p->prepare("INSERT INTO tbl_2_contenedores(numero,tipo,tamano) VALUES(?,'Dry',20)")
            ->execute(['BLYU' . sprintf('%07d', $numero)]);
        $id = (int) $p->lastInsertId();
        $gate->registrar(['contenedor_id' => (string) $id, 'tipo' => 'entrada', 'placa' => 'LOTE-01', 'carril' => '1', 'chofer' => 'Prueba de lote']);
        $ids[] = $id;
    }
    echo json_encode($ids, JSON_THROW_ON_ERROR);
    exit;
}

$p->exec("UPDATE tbl_2_m5_config SET valor='00:00' WHERE parametro='hora_apertura'");
$p->exec("UPDATE tbl_2_m5_config SET valor='23:59' WHERE parametro='hora_cierre'");
$p->exec("INSERT INTO tbl_2_navieras(codigo,nombre) VALUES('QA-NAVIERA','Naviera de prueba')");
$naviera = (int) $p->lastInsertId();
$p->prepare("INSERT INTO tbl_2_buques(imo,nombre,naviera_id,eslora,calado) VALUES('9000120','Buque de prueba',?,180,7)")
    ->execute([$naviera]);
$p->prepare("INSERT INTO tbl_2_contenedores(numero,tipo,tamano,naviera_id) VALUES('QATU0000019','Dry',20,?)")
    ->execute([$naviera]);
$contenedor = $p->query(
    "SELECT id,numero,naviera_id FROM tbl_2_contenedores WHERE numero='QATU0000019'"
)->fetch();
$posicion = $p->query(
    "SELECT id,codigo FROM tbl_2_m2_base WHERE codigo='H-01-01-1' AND contenedor_id IS NULL"
)->fetch();
$visita = $p->prepare(
    "INSERT INTO tbl_2_m4_base(codigo,descripcion,estatus_id,buque_id,datos_json)
     SELECT 'QA-ZARPE','Visita histórica de prueba',
       (SELECT id FROM tbl_2_estatus WHERE modulo='m04' AND nombre='Zarpó'),id,?
     FROM tbl_2_buques WHERE naviera_id=? LIMIT 1"
);
$visita->execute([
    json_encode(['ata' => '2026-01-01T08:00:00-05:00', 'atd' => '2026-01-01T18:00:00-05:00'], JSON_THROW_ON_ERROR),
    $contenedor['naviera_id'],
]);
if ($visita->rowCount() !== 1 || !$posicion) {
    throw new RuntimeException('No se pudo preparar la visita o posición de prueba.');
}
echo json_encode(['contenedor' => $contenedor, 'posicion' => $posicion, 'visita' => (int) $p->lastInsertId()], JSON_THROW_ON_ERROR);
