<?php

use App\Modulos\M00Admin\Modelo as Catalogo;
use App\Modulos\M02Patio\Modelo as Patio;
use App\Modulos\M04OperacionesBuque\Modelo as Visitas;
use App\Modulos\M05Gate\{Modelo as Gate, Reglas as ReglasGate};
use App\Nucleo\{Auth, Contexto, Db};

// El cargador ejecuta la semilla una sola vez dentro de su transacción.
return static function (int $usuarioId): void {
    if ((Auth::usuario()['id'] ?? null) !== $usuarioId) {
        throw new LogicException('La cuenta que carga los datos de prueba debe estar autenticada.');
    }

    $pdo = Db::conexion();
    $naviera = Catalogo::crearEnCatalogo('naviera', ['codigo' => 'PRUEBA-NORTE', 'nombre' => 'Prueba · Naviera Norte']);
    Catalogo::crearEnCatalogo('naviera', ['codigo' => 'PRUEBA-SUR', 'nombre' => 'Prueba · Naviera Sur']);
    $buque = Catalogo::crearEnCatalogo('buque', [
        'imo' => '9000120',
        'nombre' => 'Prueba · Buque Horizonte',
        'naviera_id' => (string) $naviera,
        'eslora' => '180',
        'calado' => '7',
    ]);
    Catalogo::crearEnCatalogo('buque', [
        'imo' => '9000132',
        'nombre' => 'Prueba · Buque Costero',
        'naviera_id' => (string) $naviera,
        'eslora' => '155',
        'calado' => '6',
    ]);

    $contenedores = [];
    foreach ([
        ['numero' => 'PRBU0000010', 'tamano' => '20'],
        ['numero' => 'PRBU0000025', 'tamano' => '40'],
        ['numero' => 'PRBU0000030', 'tamano' => '40', 'es_reefer' => '1'],
        ['numero' => 'PRBU0000046', 'tamano' => '20', 'es_hazmat' => '1'],
        ['numero' => 'PRBU0000051', 'tamano' => '20', 'vacio' => '1'],
    ] as $contenedor) {
        $contenedores[] = Catalogo::crearEnCatalogo('contenedor', $contenedor + ['naviera_id' => (string) $naviera]);
    }

    $lima = new DateTimeImmutable('now', new DateTimeZone('America/Lima'));
    $reserva = $pdo->prepare(<<<'SQL'
        SELECT 1
        FROM tbl_2_m4_base v
        JOIN tbl_2_estatus e ON e.id=v.estatus_id AND e.modulo='m04'
        WHERE e.nombre NOT IN ('Cancelada','Zarpó')
          AND json_extract(v.datos_json,'$.muelle')=1
          AND CAST(strftime('%s', json_extract(v.datos_json,'$.eta')) AS INTEGER) < CAST(? AS INTEGER)
          AND CAST(strftime('%s', json_extract(v.datos_json,'$.etd')) AS INTEGER) > CAST(? AS INTEGER)
        LIMIT 1
        SQL);
    Contexto::establecerModulo('m04');
    for ($dias = 1; $dias <= 14; $dias++) {
        $eta = $lima->modify("+$dias days")->setTime(9, 0);
        $etd = $eta->setTime(12, 0);
        $reserva->execute([$etd->getTimestamp(), $eta->getTimestamp()]);
        if ($reserva->fetchColumn()) {
            continue;
        }
        Visitas::guardar(null, [
            'buque_id' => (string) $buque,
            'muelle' => '1',
            'eta' => $eta->format('Y-m-d\TH:i'),
            'etd' => $etd->format('Y-m-d\TH:i'),
            'descripcion' => 'Visita de prueba para practicar la programación y cancelación.',
        ]);
        break;
    }

    Contexto::establecerModulo('m05');
    $horario = (new Gate())->horario();
    $apertura = $horario['hora_apertura'] ?? '';
    if (!ReglasGate::enHorario($apertura, $apertura, $horario['hora_cierre'] ?? '')) {
        return;
    }
    [$hora, $minuto] = explode(':', $apertura);
    $horaPrueba = $lima->modify('-1 day')->setTime((int) $hora, (int) $minuto);
    $gate = new Gate(reloj: static fn(): DateTimeImmutable => $horaPrueba);
    $entrada = ['tipo' => 'entrada', 'carril' => '1', 'chofer' => 'Conductor de prueba'];
    $gate->registrar($entrada + ['contenedor_id' => (string) $contenedores[0], 'placa' => 'PRUEBA-01']);

    $posicion = $pdo->query(<<<'SQL'
        SELECT p.id
        FROM tbl_2_m2_base p
        JOIN tbl_2_estatus e ON e.id=p.estatus_id AND e.modulo='m02'
        WHERE e.nombre='Libre' AND p.contenedor_id IS NULL AND json_extract(p.datos_json,'$.altura')=1
        ORDER BY p.codigo
        LIMIT 1
        SQL)->fetchColumn();
    if ($posicion !== false) {
        $gate->registrar($entrada + ['contenedor_id' => (string) $contenedores[1], 'placa' => 'PRUEBA-02']);
        Contexto::establecerModulo('m02');
        Patio::asignar((int) $posicion, $contenedores[1]);
    }
};
