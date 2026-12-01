<?php

use App\Modulos\M00Admin\Modelo as Catalogo;
use App\Modulos\M01Estiba\Modelo as Estiba;
use App\Modulos\M04OperacionesBuque\{Manifiesto, Modelo as Visitas, Secuencia};
use App\Nucleo\{Contexto, Db, Permisos};

return static function (array $opciones = []): array {
    Permisos::exigir('admin', 'editar');
    $zona = new DateTimeZone('America/Lima');
    $hoy = isset($opciones['fecha']) ? new DateTimeImmutable($opciones['fecha'], $zona) : new DateTimeImmutable('now', $zona);
    $hoy = $hoy->setTimezone($zona);
    $pdo = Db::conexion();
    $reservas = $pdo->query(<<<'SQL'
        SELECT json_extract(v.datos_json,'$.muelle') AS muelle,
               json_extract(v.datos_json,'$.eta') AS eta,
               json_extract(v.datos_json,'$.etd') AS etd
        FROM tbl_2_m4_base v JOIN tbl_2_estatus e ON e.id=v.estatus_id AND e.modulo='m04'
        WHERE e.nombre NOT IN ('Cancelada','Zarpó')
        SQL)->fetchAll();

    $fechaDisponible = static function (int $muelle, int $desde, int $hora, int $horas) use (&$reservas, $hoy): array {
        for ($dia = $desde; $dia < $desde + 90; $dia++) {
            $eta = $hoy->modify("+$dia days")->setTime($hora, 0);
            $etd = $eta->modify("+$horas hours");
            $ocupado = false;
            foreach ($reservas as $reserva) {
                if ((int) $reserva['muelle'] === $muelle && $reserva['eta'] && $reserva['etd']
                    && $eta->getTimestamp() < strtotime($reserva['etd'])
                    && $etd->getTimestamp() > strtotime($reserva['eta'])) {
                    $ocupado = true;
                    break;
                }
            }
            if (!$ocupado) {
                $reservas[] = ['muelle' => $muelle, 'eta' => $eta->format(DATE_ATOM), 'etd' => $etd->format(DATE_ATOM)];
                return [$eta, $etd];
            }
        }
        throw new DomainException("No se encontró una ventana disponible en el muelle $muelle para la visita de práctica.");
    };

    $imo = static function (string $base): string {
        $suma = 0;
        foreach (str_split($base) as $i => $digito) {
            $suma += (int) $digito * (7 - $i);
        }
        return $base . ($suma % 10);
    };
    $contenedorIso = static function (int $serie): string {
        $base = 'PEXU' . sprintf('%06d', $serie);
        $suma = 0;
        foreach ([27, 15, 36, 32, ...str_split(substr($base, 4))] as $i => $valor) {
            $suma += (int) $valor * (1 << $i);
        }
        return $base . (($suma % 11) % 10);
    };

    $navieras = [
        Catalogo::crearEnCatalogo('naviera', ['codigo' => 'PRAC-MAR', 'nombre' => 'Mar del Pacífico · Práctica']),
        Catalogo::crearEnCatalogo('naviera', ['codigo' => 'PRAC-SUR', 'nombre' => 'Línea Costera del Sur · Práctica']),
    ];
    $buques = [
        ['nombre' => 'Bahía Serena Completo · Práctica', 'base_imo' => '990048', 'naviera' => 0,
            'eslora' => '78', 'calado' => '6.0', 'origen' => 'Callao', 'destino' => 'Arica',
            'muelle' => 2, 'desde' => 14, 'hora' => 8, 'horas' => 12, 'estado_plan' => 'Aprobado',
            'bahias' => 6, 'pares' => 5, 'niveles' => 8, 'descargas' => 0, 'completo' => true],
        ['nombre' => 'Costa del Viento', 'base_imo' => '900523', 'naviera' => 1, 'eslora' => '156', 'calado' => '6.8',
            'origen' => 'Matarani', 'destino' => 'Arica', 'muelle' => 2, 'desde' => 5, 'hora' => 9, 'horas' => 10,
            'estado_plan' => 'Aprobado', 'bahias' => 4, 'pares' => 2, 'niveles' => 2, 'descargas' => 2],
        ['nombre' => 'Marina del Sol', 'base_imo' => '900522', 'naviera' => 1, 'eslora' => '181', 'calado' => '7.5',
            'origen' => 'Paita', 'destino' => 'Guayaquil', 'muelle' => 2, 'desde' => 3, 'hora' => 13, 'horas' => 12,
            'estado_plan' => 'Borrador', 'bahias' => 5, 'pares' => 2, 'niveles' => 2, 'descargas' => 2],
        ['nombre' => 'Cóndor del Pacífico', 'base_imo' => '900521', 'naviera' => 0, 'eslora' => '222', 'calado' => '8.2',
            'origen' => 'Callao', 'destino' => 'San Antonio', 'muelle' => 1, 'desde' => 1, 'hora' => 7, 'horas' => 14,
            'estado_plan' => 'Aprobado', 'bahias' => 8, 'pares' => 3, 'niveles' => 3, 'descargas' => 4],
    ];
    $totalContenedores = 0;
    $nuevaUnidad = static function (int $naviera, bool $vacio = false) use ($contenedorIso, &$totalContenedores): int {
        $serie = ++$totalContenedores;
        return Catalogo::crearEnCatalogo('contenedor', [
            'numero' => $contenedorIso($serie),
            'tamano' => $serie % 4 === 0 ? '20' : '40',
            'naviera_id' => (string) $naviera,
            'es_reefer' => $serie % 13 === 0 ? '1' : '0',
            'vacio' => $vacio ? '1' : '0',
        ]);
    };
    $visitas = [];
    $planes = [];

    foreach ($buques as $nave) {
        $naviera = $navieras[$nave['naviera']];
        $buque = Catalogo::crearEnCatalogo('buque', [
            'imo' => $imo($nave['base_imo']),
            'nombre' => $nave['nombre'],
            'naviera_id' => (string) $naviera,
            'eslora' => $nave['eslora'],
            'calado' => $nave['calado'],
        ]);
        [$eta, $etd] = $fechaDisponible($nave['muelle'], $nave['desde'], $nave['hora'], $nave['horas']);
        Contexto::establecerModulo('m04');
        $visita = Visitas::guardar(null, [
            'buque_id' => (string) $buque,
            'muelle' => (string) $nave['muelle'],
            'eta' => $eta->format('Y-m-d\TH:i'),
            'etd' => $etd->format('Y-m-d\TH:i'),
            'descripcion' => "Práctica · Escala de línea regular {$nave['origen']}–Bahía Serena–{$nave['destino']}.",
        ]);
        $visitaDatos = Visitas::obtener($visita);
        $visitas[] = ['id' => $visita, 'codigo' => $visitaDatos['codigo'], 'buque' => $nave['nombre'],
            'muelle' => $nave['muelle'], 'eta' => $eta->format(DATE_ATOM), 'etd' => $etd->format(DATE_ATOM)];

        $limites = Estiba::limites((float) $nave['eslora']);
        $bahias = min($nave['bahias'], $limites['bahias']);
        $primeraBahia = intdiv($limites['bahias'] - $bahias, 2) + 1;
        $pares = min($nave['pares'], intdiv($limites['filas'], 2));
        $niveles = min($nave['niveles'], $limites['niveles']);
        $pesoLimite = min($limites['peso_max_contenedor_t'], $limites['peso_max_bahia_t'] / (2 * $pares * $niveles));
        $celdas = [];
        for ($indice = 0; $indice < $bahias; $indice++) {
            $borde = $indice === 0 || $indice === $bahias - 1;
            for ($par = 0; $par < $pares; $par++) {
                $filaBabor = intdiv($limites['filas'], 2) - $par;
                $filaEstribor = $limites['filas'] + 1 - $filaBabor;
                $maxNivel = ($nave['completo'] ?? false) ? $niveles : max(1, $niveles - (int) ($borde || $par === 2) - (int) ($borde && $par === 2));
                for ($nivel = 1; $nivel <= $maxNivel; $nivel++) {
                    $peso = round($pesoLimite * (0.64 + 0.04 * (($indice + $par * 3 + $nivel * 5) % 9)), 3);
                    $vacio = $nivel > 1 && ($indice + $par + $nivel) % 7 === 0;
                    if ($vacio) {
                        $peso = round($peso * 0.27, 3);
                    }
                    foreach ([$filaBabor, $filaEstribor] as $fila) {
                        $celdas[] = [$primeraBahia + $indice, $fila, $nivel, $nuevaUnidad($naviera, $vacio), $peso];
                    }
                }
            }
        }
        $descargas = [];
        for ($i = 0; $i < $nave['descargas']; $i++) {
            $descargas[] = $nuevaUnidad($naviera);
        }
        $transitos = array_column($celdas, 3);
        if ($nave['estado_plan'] === 'Borrador') {
            // Partida adicional sin celda para continuar la planificación desde Estiba.
            for ($i = 0; $i < 6; $i++) {
                $transitos[] = $nuevaUnidad($naviera);
            }
        }

        $revisionManifiesto = 0;
        foreach (array_chunk([...$transitos, ...$descargas], 200) as $lote) {
            Manifiesto::agregarVarios($visita, $lote, $revisionManifiesto);
            $revisionManifiesto += count($lote);
        }
        Manifiesto::confirmar($visita, count($transitos) + count($descargas));
        foreach ($descargas as $orden => $contenedor) {
            Secuencia::agregar($visita, $contenedor, 'descarga', $orden);
        }

        Contexto::establecerModulo('m01');
        $plan = Estiba::crear($visita, "Práctica · Estiba de salida de {$nave['nombre']} hacia {$nave['destino']}.");
        foreach ($celdas as $revision => [$bahia, $fila, $nivel, $contenedor, $peso]) {
            Estiba::asignar($plan, $revision, $bahia, $fila, $nivel, $contenedor, $peso);
        }
        if ($nave['estado_plan'] === 'Aprobado') {
            Estiba::aprobar($plan, count($celdas));
        }
        $datos3d = Estiba::datos3d($plan);
        if (count($datos3d['celdas']) !== count($celdas) || !$datos3d['estabilidad']['dentro_limite']) {
            throw new RuntimeException('El plan de práctica no aparece completo y estable en el modelo 3D.');
        }
        $planes[] = [
            'id' => $plan,
            'codigo' => $datos3d['plan']['codigo'],
            'estado' => $datos3d['plan']['estado'],
            'buque' => $nave['nombre'],
            'celdas' => count($datos3d['celdas']),
            'desvio_m' => $datos3d['estabilidad']['cg_transversal_m'],
            'url' => '/m01/' . $plan,
        ];
    }

    Contexto::establecerModulo('admin');
    return ['navieras' => count($navieras), 'buques' => count($buques), 'contenedores' => $totalContenedores,
        'visitas' => array_reverse($visitas), 'planes' => array_reverse($planes)];
};
