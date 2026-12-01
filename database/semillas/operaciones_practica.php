<?php

declare(strict_types=1);

use App\Modulos\M00Admin\Modelo as Catalogo;
use App\Modulos\M02Patio\Modelo as Patio;
use App\Modulos\M03Maquinas\Modelo as Maquinas;
use App\Modulos\M05Gate\{Modelo as Gate, Reglas as ReglasGate};
use App\Modulos\M06Reefer\Modelo as Reefer;
use App\Modulos\M07Hazmat\Modelo as Hazmat;
use App\Modulos\M08Cfs\Modelo as Cfs;
use App\Modulos\M10Demoras\Modelo as Demoras;
use App\Modulos\M11Mantenimiento\Modelo as Mantenimiento;
use App\Modulos\M12Eir\Modelo as Eir;
use App\Modulos\M16Vacios\Modelo as Vacios;
use App\Modulos\M19Precintos\Modelo as Precintos;
use App\Nucleo\{Config, Contexto, Db, Permisos};

return static function (DateTimeImmutable $ahora): array {
    Permisos::exigir('admin', 'editar');
    $pdo = Db::conexion();
    $lima = $ahora->setTimezone(new DateTimeZone((string) Config::get('zona_horaria', 'America/Lima')));
    $base = (new Gate())->horario();
    $apertura = $base['hora_apertura'] ?? '';
    $cierre = $base['hora_cierre'] ?? '';
    if (!ReglasGate::enHorario($apertura, $apertura, $cierre)) {
        throw new DomainException('El horario de Gate no permite registrar los ingresos de práctica.');
    }
    [$horas, $minutos] = array_map('intval', explode(':', $apertura));
    [$horaCierre, $minutoCierre] = array_map('intval', explode(':', $cierre));
    $duracion = ($horaCierre * 60 + $minutoCierre) - ($horas * 60 + $minutos);
    $contexto = Contexto::modulo();
    try {
        $naviera = Catalogo::crearEnCatalogo('naviera', ['codigo' => 'PRACT-PT', 'nombre' => 'Costa Azul Logística · Práctica']);
        $catalogo = [
            ['numero' => 'PRCU6100010', 'tamano' => '40', 'es_reefer' => '1'],
            ['numero' => 'PRCU6100025', 'tamano' => '40', 'es_reefer' => '1'],
            ['numero' => 'PRCU6100030', 'tamano' => '20', 'es_hazmat' => '1'],
            ['numero' => 'PRCU6100046', 'tamano' => '20', 'vacio' => '1'],
            ['numero' => 'PRCU6100051', 'tamano' => '40', 'vacio' => '1'],
            ['numero' => 'PRCU6100067', 'tamano' => '20'],
            ['numero' => 'PRCU6100072', 'tamano' => '40'],
            ['numero' => 'PRCU6100088', 'tamano' => '20'],
            ['numero' => 'PRCU6100093', 'tamano' => '40'],
        ];
        $contenedores = [];
        foreach ($catalogo as $fila) {
            $contenedores[] = Catalogo::crearEnCatalogo('contenedor', $fila + ['naviera_id' => (string) $naviera]);
        }

        Contexto::establecerModulo('m05');
        $ingresos = [];
        foreach ($contenedores as $i => $contenedor) {
            $dias = in_array($i, [6, 8], true) ? 8 : 1 + ($i % 4);
            $desfase = min(130 + 22 * $i, $duracion - 1);
            $fecha = $lima->modify("-$dias days")->setTime($horas, $minutos)->modify("+$desfase minutes");
            $gate = new Gate(reloj: static fn (): DateTimeImmutable => $fecha);
            $ingresos[] = $gate->registrar([
                'contenedor_id' => (string) $contenedor,
                'tipo' => 'entrada',
                'placa' => sprintf('PRA-%03d', 701 + $i),
                'carril' => (string) (1 + $i % 3),
                'chofer' => 'Conductor de práctica ' . (1 + $i),
            ]);
        }

        $posiciones = $pdo->query(<<<'SQL'
            SELECT p.id,p.codigo FROM tbl_2_m2_base p
            JOIN tbl_2_estatus e ON e.id=p.estatus_id AND e.modulo='m02'
            WHERE e.nombre='Libre' AND p.contenedor_id IS NULL
              AND json_extract(p.datos_json,'$.bloque')='C'
              AND json_extract(p.datos_json,'$.altura')=1
            ORDER BY p.codigo
            SQL)->fetchAll();
        Contexto::establecerModulo('m07');
        $declaracion = Hazmat::declarar($contenedores[2], 3, '1203', 'C');
        $ubicaciones = [];
        Contexto::establecerModulo('m02');
        foreach (array_reverse($posiciones, true) as $clave => $p) {
            if (Patio::adyacentes((int) $p['id']) !== []) {
                continue;
            }
            Patio::asignar((int) $p['id'], $contenedores[2]);
            $ubicaciones[] = $p['codigo'];
            unset($posiciones[$clave]);
            Contexto::establecerModulo('m07');
            Hazmat::ubicar($declaracion);
            break;
        }
        Contexto::establecerModulo('m02');
        foreach (array_slice(array_values($posiciones), 0, 5) as $n => $p) {
            Patio::asignar((int) $p['id'], $contenedores[[0, 1, 3, 4, 5][$n]]);
            $ubicaciones[] = $p['codigo'];
        }

        Contexto::establecerModulo('m06');
        $ocupadas = $pdo->query(<<<'SQL'
            SELECT CAST(json_extract(b.datos_json,'$.toma') AS INTEGER) FROM tbl_2_m6_base b
            JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m06' AND e.nombre='Conectado'
            SQL)->fetchAll(PDO::FETCH_COLUMN);
        $tomas = array_values(array_diff(range(1, 300), $ocupadas));
        $conexiones = [];
        foreach (array_slice($tomas, 0, 2) as $i => $toma) {
            $conexion = Reefer::conectar($contenedores[$i], $toma, -18, 2400.0 + 101.5 * $i);
            Reefer::lectura($conexion, $i === 0 ? -17.8 : -16.9);
            Reefer::lecturaMedidor($conexion, 2405.2 + 101.5 * $i);
            $conexiones[] = $conexion;
        }

        Contexto::establecerModulo('m16');
        $stock = [Vacios::registrar($contenedores[3], 'apto'), Vacios::registrar($contenedores[4], 'no_apto')];
        Contexto::establecerModulo('m08');
        $cfs = Cfs::crear($contenedores[5], 'vaciado', [
            ['descripcion' => 'Cajas de repuestos · Práctica', 'cantidad' => 24, 'peso_kg' => '18.4'],
            ['descripcion' => 'Bultos de material de embalaje · Práctica', 'cantidad' => 12, 'peso_kg' => '9.2'],
        ]);

        Contexto::establecerModulo('m12');
        $eir = [];
        foreach ([0, 6, 8] as $i) {
            $abierto = $i === 8;
            $tipoDanado = Eir::tipos()[0] ?? null;
            $eir[] = Eir::guardar(null, [
                'contenedor_id' => (string) $contenedores[$i],
                'momento' => $i === 6 ? 'salida' : 'entrada',
                'descripcion' => $abierto ? 'Práctica · Inspección en revisión de panel lateral.' : 'Práctica · Inspección sin daños detectados.',
                'estado' => $abierto ? 'Abierto' : 'Cerrado',
                'sin_danos' => $abierto && $tipoDanado !== null ? '0' : '1',
                'danos' => $abierto && $tipoDanado !== null ? [['tipo' => $tipoDanado, 'ubicacion' => 'Panel lateral', 'gravedad' => 'leve']] : [],
            ]);
        }
        Contexto::establecerModulo('m19');
        $precintos = [];
        foreach ([6, 8] as $i) {
            $precintos[] = Precintos::emitir($contenedores[$i], 'PRA-' . $catalogo[$i]['numero']);
        }
        Contexto::establecerModulo('m10');
        $demoras = [Demoras::crear($ingresos[6]), Demoras::crear($ingresos[8])];

        Contexto::establecerModulo('m03');
        $equipoActual = array_column(Maquinas::todas(), 'datos');
        $maquinas = [];
        $mantenimiento = null;
        foreach ([
            ['STS', 1, -120, -46, 1240], ['STS', 2, -40, -46, 780],
            ['RTG', 3, 33, 28, 625], ['RTG', 7, 33, 98, 1120],
            ['AGV', 7, 0, -24, 415], ['AGV', 8, 25, -24, 310], ['AGV', 9, 50, -24, 680],
        ] as [$tipo, $numero, $x, $z, $horasUso]) {
            $delTipo = array_filter($equipoActual, static fn (array $m): bool => $m['tipo'] === $tipo);
            $ocupado = array_filter($equipoActual, static fn (array $m): bool => abs($m['posicion']['x'] - $x) < 8 && abs($m['posicion']['z'] - $z) < 8);
            if (count($delTipo) >= Maquinas::LIMITES[$tipo] || in_array($numero, array_map('intval', array_column($delTipo, 'numero')), true) || $ocupado !== []) {
                continue;
            }
            $id = Maquinas::crear($tipo, $numero, $x, $z);
            Maquinas::actualizar($id, $horasUso, $x, $z);
            $maquinas[] = $id;
            $equipoActual[] = ['tipo' => $tipo, 'numero' => $numero, 'posicion' => ['x' => $x, 'z' => $z]];
            if ($tipo === 'RTG' && $numero === 7) {
                Contexto::establecerModulo('m11');
                $mantenimiento = Mantenimiento::abrir($id, 'preventivo', 'Práctica · Revisión periódica del sistema de izaje e inspección de frenos.');
                Mantenimiento::avanzar($mantenimiento);
                Contexto::establecerModulo('m03');
            }
        }

        return [
            'navieras' => 1, 'contenedores' => count($contenedores), 'ingresos_gate' => count($ingresos),
            'ubicaciones_patio' => $ubicaciones, 'reefer' => count($conexiones), 'hazmat' => 1,
            'stock_vacios' => count($stock), 'cfs' => 1, 'eir' => count($eir), 'precintos' => count($precintos),
            'demoras' => count($demoras), 'maquinaria' => count($maquinas), 'mantenimiento' => $mantenimiento === null ? 0 : 1,
        ];
    } finally {
        Contexto::establecerModulo($contexto);
    }
};
