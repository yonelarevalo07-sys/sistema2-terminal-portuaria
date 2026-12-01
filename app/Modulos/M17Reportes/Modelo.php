<?php

namespace App\Modulos\M17Reportes;

use App\Modulos\M01Estiba\Modelo as Estiba;
use App\Modulos\M06Reefer\Reglas as Reefer;
use App\Modulos\M19Precintos\Firma;
use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Config;
use App\Nucleo\Contexto;
use App\Nucleo\Db;
use App\Nucleo\Dinero;
use App\Nucleo\ErrorHttp;
use App\Nucleo\Permisos;
use App\Nucleo\RutaNoEncontrada;
use Dompdf\Dompdf;
use Dompdf\Options;

class Catalogo
{
    /**
     * Diez títulos del documento original con su fuente operativa real (ver docs/DECISIONES.md).
     * 'modulo' controla el permiso de lectura y 'tabla' identifica la fuente primaria de los registros.
     */
    public const TIPOS=[
        1=>['titulo'=>'Plan de Estiba (BAPLIE) y Manifiesto de Carga','modulo'=>'m01','tabla'=>'tbl_2_m1_base'],
        2=>['titulo'=>'Tiempo de Permanencia (Dwell Time) en Patio','modulo'=>'m02','tabla'=>'tbl_2_movimientos'],
        3=>['titulo'=>'Liquidación de Demoras (Demurrage)','modulo'=>'m10','tabla'=>'tbl_2_m10_base'],
        4=>['titulo'=>'Estado Técnico e Histórico de Temperatura Reefer','modulo'=>'m06','tabla'=>'tbl_2_m6_base'],
        5=>['titulo'=>'Rendimiento por Hora-Grúa (STS Productivity)','modulo'=>'m03','tabla'=>'tbl_2_movimientos'],
        6=>['titulo'=>'Incidencias de Seguridad PBIP / ISPS','modulo'=>'m13','tabla'=>'tbl_2_m13_base'],
        7=>['titulo'=>'Movimientos Diario en Puerta de Ingreso (Gate Log)','modulo'=>'m05','tabla'=>'tbl_2_m5_base'],
        8=>['titulo'=>'Factura de Liquidación de Tarifa Naviera y Servicios','modulo'=>'m09','tabla'=>'tbl_2_m9_base'],
        9=>['titulo'=>'Rotación e Inventario de Contenedores Vacíos','modulo'=>'m16','tabla'=>'tbl_2_m16_base'],
        10=>['titulo'=>'Consumo Eléctrico de Tomas Reefer','modulo'=>'m06','tabla'=>'tbl_2_m6_base'],
    ];
    public static function tipo(int $id):array {return self::TIPOS[$id]??throw new \InvalidArgumentException('Tipo de reporte inválido.');}
}

final class Csv
{
    private static function celda(mixed $v): string
    {
        $s = (string) ($v ?? '');
        // Excel y otras hojas no deben ejecutar fórmulas provenientes de descripciones.
        return preg_match('/^[\s\x{FEFF}]*[=+@-]/u', $s) ? "'" . $s : $s;
    }

    /** @return resource Archivo temporal autolimpiable; nunca se guarda en storage. */
    public static function crear(array $informe)
    {
        $tablas = [
            ['titulo' => 'Resumen', 'columnas' => ['Indicador', 'Valor'], 'filas' => $informe['resumen']],
            [
                'titulo' => 'Selección',
                'columnas' => ['Indicador', 'Valor'],
                'filas' => [
                    ['Desde', $informe['filtros']['desde'] ?: 'Todo el histórico'],
                    ['Hasta', $informe['filtros']['hasta'] ?: 'Sin límite de fecha'],
                    ['Visita', (string) ($informe['filtros']['visita_id'] ?? 'Todas')],
                    ['Registros incluidos', (string) $informe['registros']],
                ],
            ],
            ...$informe['tablas'],
            ['titulo' => 'Notas', 'columnas' => ['Texto'], 'filas' => array_map(fn($n) => [$n], $informe['notas'])],
        ];
        $columnas = [];
        $mapas = [];
        foreach ($tablas as $i => $t) {
            $mapas[$i] = [];
            foreach ($t['columnas'] as $j => $c) {
                $nombre = $t['titulo'] . ' · ' . $c;
                if (in_array($nombre, array_keys($mapas[$i]), true)) {
                    $nombre .= ' (' . ($j + 1) . ')';
                }
                $mapas[$i][$nombre] = $j;
                if (!in_array($nombre, $columnas, true)) {
                    $columnas[] = $nombre;
                }
            }
        }
        $f = fopen('php://temp/maxmemory:2097152', 'w+b');
        if ($f === false) {
            throw new \RuntimeException('No se pudo preparar la exportación.');
        }
        try {
            fwrite($f, "﻿");
            fputcsv($f, ['Sección', ...$columnas], ',', '"', '', "\r\n");
            foreach ($tablas as $i => $t) {
                foreach ($t['filas'] as $fila) {
                    $r = [$t['titulo']];
                    foreach ($columnas as $c) {
                        $r[] = isset($mapas[$i][$c]) ? self::celda($fila[$mapas[$i][$c]] ?? '') : '';
                    }
                    if (fputcsv($f, $r, ',', '"', '', "\r\n") === false) {
                        throw new \RuntimeException('No se pudo escribir la exportación.');
                    }
                }
            }
            rewind($f);
            return $f;
        } catch (\Throwable $e) {
            fclose($f);
            throw $e;
        }
    }
}

/** Fechas de calendario de Lima; SQL compara instantes UTC y usa fin exclusivo. */
final class Filtro
{
    public readonly string $desde;
    public readonly string $hasta;
    public readonly ?int $visita;
    public readonly ?string $inicioUtc;
    public readonly ?string $finUtc;

    public function __construct(array $datos = [])
    {
        foreach (['desde', 'hasta', 'visita_id'] as $k) {
            if (isset($datos[$k]) && !is_string($datos[$k]) && !is_int($datos[$k])) {
                throw new \InvalidArgumentException('Revise las fechas y la visita.');
            }
        }
        $this->desde = trim((string) ($datos['desde'] ?? ''));
        $this->hasta = trim((string) ($datos['hasta'] ?? ''));
        $tz = new \DateTimeZone('America/Lima');
        $fechas = [];
        foreach (['desde' => $this->desde, 'hasta' => $this->hasta] as $k => $v) {
            if ($v === '') {
                $fechas[$k] = null;
                continue;
            }
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v, $tz);
            if (!$d || $d->format('Y-m-d') !== $v || $v < '1900-01-01' || $v > '9998-12-31') {
                throw new \InvalidArgumentException('Use fechas válidas con formato año-mes-día.');
            }
            $fechas[$k] = $d;
        }
        if ($this->desde !== '' && $this->hasta !== '' && $this->desde > $this->hasta) {
            throw new \InvalidArgumentException('La fecha Desde no puede ser posterior a Hasta.');
        }
        $utc = new \DateTimeZone('UTC');
        $this->inicioUtc = $fechas['desde']?->setTimezone($utc)->format('Y-m-d H:i:s');
        $this->finUtc = $fechas['hasta']?->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
        $v = trim((string) ($datos['visita_id'] ?? ''));
        if ($v !== '' && (filter_var($v, FILTER_VALIDATE_INT) === false || (int) $v < 1)) {
            throw new \InvalidArgumentException('Seleccione una visita válida.');
        }
        $this->visita = $v === '' ? null : (int) $v;
    }

    public function validarTipo(int $tipo): void
    {
        Catalogo::tipo($tipo);
        if ($this->visita !== null && !in_array($tipo, [1, 5, 6, 8], true)) {
            throw new \InvalidArgumentException('El filtro por visita se aplica a estiba, productividad, PBIP y liquidaciones. Para este reporte use Todas las visitas.');
        }
    }

    public function datos(): array
    {
        return ['desde' => $this->desde, 'hasta' => $this->hasta, 'visita_id' => $this->visita];
    }

    public function sqlFecha(string $expresion): array
    {
        $cond = [];
        $args = [];
        if ($this->inicioUtc !== null) {
            $cond[] = "julianday({$expresion})>=julianday(?)";
            $args[] = $this->inicioUtc;
        }
        if ($this->finUtc !== null) {
            $cond[] = "julianday({$expresion})<julianday(?)";
            $args[] = $this->finUtc;
        }
        return [implode(' AND ', $cond) ?: '1=1', $args];
    }

    public function aceptaFecha(string $fecha): bool
    {
        if ($this->inicioUtc === null && $this->finUtc === null) {
            return true;
        }
        if (trim($fecha) === '') {
            return false;
        }
        try {
            $t = (new \DateTimeImmutable($fecha, new \DateTimeZone('UTC')))->getTimestamp();
        } catch (\Exception) {
            return false;
        }
        return ($this->inicioUtc === null || $t >= strtotime($this->inicioUtc . ' UTC')) && ($this->finUtc === null || $t < strtotime($this->finUtc . ' UTC'));
    }
}

/**
 * Datos calculados de cada reporte. Cada método devuelve un informe normalizado:
 * ['registros'=>int,'resumen'=>[[etiqueta,valor]...],'notas'=>[texto...],'tablas'=>[['titulo','columnas','filas']...]].
 * Las métricas salen de registros reales; si una medición falta, se informa como faltante y no se estima.
 */
class Fuentes
{
    public static function informe(int $tipo, ?int $limite, array $datos = []): array
    {
        if ($limite !== null && ($limite < 1 || $limite > 1000)) {
            throw new \InvalidArgumentException('El límite debe estar entre 1 y 1000 filas.');
        }
        $filtro = new Filtro($datos);
        $filtro->validarTipo($tipo);
        $informe = match ($tipo) {
            1 => self::estiba($limite, $filtro),
            2 => self::permanenciaPatio($limite, null, $filtro),
            3 => self::demoras($limite, $filtro),
            4 => self::reeferTemperatura($limite, $filtro),
            5 => self::productividadSts($limite, $filtro),
            6 => self::pbip($limite, $filtro),
            7 => self::gate($limite, $filtro),
            8 => self::liquidacion($limite, $filtro),
            9 => self::vacios($limite, $filtro),
            10 => self::consumoReefer($limite, $filtro),
            default => throw new \InvalidArgumentException('Tipo de reporte inválido.'),
        };
        $informe['filtros'] = $filtro->datos();
        $campos = [
            1 => 'aprobación o creación del plan',
            2 => 'inicio de la estadía en patio',
            3 => 'facturación o creación del cobro',
            4 => 'fecha de cada lectura de temperatura (o conexión si no tiene lecturas)',
            5 => 'fecha real de cada maniobra',
            6 => 'creación del control o incidente',
            7 => 'fecha del paso Gate',
            8 => 'emisión o creación de la liquidación',
            9 => 'ingreso del vacío',
            10 => 'inicio de la conexión Reefer',
        ];
        $informe['notas'][] = 'Fechas según ' . $campos[$tipo] . ', en America/Lima. Desde y Hasta incluyen todo el día seleccionado.';
        if ($filtro->desde !== '' || $filtro->hasta !== '' || $filtro->visita !== null) {
            $informe['notas'][] = 'Selección solicitada: desde ' . ($filtro->desde ?: 'el inicio del histórico') . ' hasta ' . ($filtro->hasta ?: 'la fecha más reciente') . ' · visita ' . ($filtro->visita ?? 'Todas') . '.';
        }
        return $informe;
    }

    private static function json(?string $j): array
    {
        return $j ? json_decode($j, true, 512, JSON_THROW_ON_ERROR) : [];
    }

    private static function num(float $v, int $dec = 2): string
    {
        return number_format($v, $dec, ',', ' ');
    }

    private static function ts(string $fecha): int
    {
        return (new \DateTimeImmutable($fecha, new \DateTimeZone('UTC')))->getTimestamp();
    }

    private static function local(int $ts): string
    {
        return (new \DateTimeImmutable('@' . $ts))->setTimezone(new \DateTimeZone('America/Lima'))->format('Y-m-d H:i');
    }

    private static function base(string $tabla, string $modulo, ?int $limite, string $extra = '', string $join = '', ?Filtro $filtro = null, bool $temperaturas = false): array
    {
        // Los identificadores provienen de llamadas internas fijas, nunca del cliente.
        $filtro ??= new Filtro();
        $fecha = match ($modulo) {
            'm01' => "COALESCE(json_extract(b.datos_json,'\$.aprobado_en'),b.created_at)",
            'm06' => "json_extract(b.datos_json,'\$.conectado_en')",
            'm05' => "COALESCE(json_extract(b.datos_json,'\$.fecha_hora'),b.created_at)",
            'm09' => "COALESCE(json_extract(b.datos_json,'\$.emitida_en'),b.created_at)",
            'm10' => "COALESCE(json_extract(b.datos_json,'\$.facturado_en'),b.created_at)",
            'm16' => "json_extract(b.datos_json,'\$.fecha_ingreso')",
            default => 'b.created_at',
        };
        [$cond, $args] = $filtro->sqlFecha($fecha);
        if ($temperaturas) {
            [$lectura, $la] = $filtro->sqlFecha("json_extract(l.value,'\$.fecha_hora')");
            $cond = "(EXISTS(SELECT 1 FROM json_each(b.datos_json,'\$.lecturas') l WHERE {$lectura}) OR (COALESCE(json_array_length(b.datos_json,'\$.lecturas'),0)=0 AND {$cond}))";
            $args = array_merge($la, $args);
        }
        if ($filtro->visita !== null) {
            $cond .= " AND CAST(json_extract(b.datos_json,'\$.visita_id') AS INTEGER)=?";
            $args[] = $filtro->visita;
        }
        $sql = "SELECT b.*,e.nombre AS estado,COUNT(*) OVER() AS _disponibles{$extra} FROM {$tabla} b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo=? {$join} WHERE {$cond} ORDER BY b.id DESC";
        $s = Db::conexion()->prepare($sql . ($limite === null ? '' : ' LIMIT ?'));
        $args = array_merge([$modulo], $args);
        if ($limite !== null) {
            $args[] = $limite;
        }
        foreach ($args as $i => $v) {
            $s->bindValue($i + 1, $v, is_int($v) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $s->execute();
        $filas = $s->fetchAll();
        $total = (int) ($filas[0]['_disponibles'] ?? 0);
        return [
            'total' => $total,
            'filas' => array_map(
                function ($f) {
                    $f['datos'] = self::json($f['datos_json']);
                    unset($f['datos_json'], $f['_disponibles']);
                    return $f;
                },
                $filas
            ),
        ];
    }

    /** Acota cada tabla, sin ocultar ni la selección de origen ni sus detalles omitidos. */
    private static function acotar(array $informe, ?int $limite, ?int $disponibles = null): array
    {
        $incluidos = $informe['registros'];
        $disponibles ??= $incluidos;
        $omitidos = max(0, $disponibles - $incluidos);
        $informe['alcance'] = ['disponibles' => $disponibles, 'incluidos' => $incluidos, 'omitidos' => $omitidos];
        if ($omitidos) {
            $informe['notas'][] = "Selección parcial: se incluyen los {$incluidos} registros de origen más recientes de {$disponibles} disponibles; {$omitidos} registros omitidos. Los indicadores y las tablas corresponden únicamente a esta selección, no al total de la operación.";
        }
        foreach ($informe['tablas'] as &$tabla) {
            $total = count($tabla['filas']);
            if ($limite !== null) {
                $tabla['filas'] = array_slice($tabla['filas'], 0, $limite);
            }
            $n = count($tabla['filas']);
            $tabla['alcance'] = ['disponibles' => $total, 'incluidas' => $n, 'omitidas' => $total - $n];
            if ($total > $n) {
                $informe['notas'][] = 'Detalle «' . $tabla['titulo'] . '»: se muestran ' . $n . ' de ' . $total . ' filas; ' . ($total - $n) . ' filas omitidas. Los indicadores incluyen todas las filas de la selección de origen.';
            }
        }
        unset($tabla);
        return $informe;
    }

    /** 1. Plan de estiba (posiciones tipo BAPLIE: bahía-fila-nivel) con estabilidad y estado del manifiesto. */
    public static function estiba(?int $limite, ?Filtro $filtro = null): array
    {
        ['filas' => $seleccion, 'total' => $disponibles] = self::base('tbl_2_m1_base', 'm01', $limite, '', '', $filtro);
        $planes = Estiba::filasReporte(null, array_column($seleccion, 'id'));
        $resumen = [];
        $celdas = [];
        $comparaciones = [];
        $notas = [];
        foreach ($planes as $p) {
            $e = $p['estabilidad'];
            $m = $p['manifiesto'];
            $resumen[] = [
                $p['plan']['codigo'],
                $p['plan']['buque'],
                $p['visita'],
                $p['plan']['estado'],
                (string) count($p['celdas']),
                self::num($e['peso_total_t'], 3) . ' t',
                self::num($e['cg_transversal_m'], 3) . ' m (' . $e['lado'] . ')',
                $e['dentro_limite'] ? 'Sí' : 'No',
                $e['bahias_excedidas'] ? implode(', ', $e['bahias_excedidas']) : 'Ninguna',
                $m ? $m['estado'] . ' · ' . count($m['contenedores']) . ' declarados' : 'Sin manifiesto',
                $p['evaluacion']['referencia']['etiqueta'],
            ];
            $v = $p['evaluacion'];
            if ($v['referencia']['origen'] !== 'actual' && (!$v['referencia']['configuracion_historica_completa'] || $v['referencia']['configuracion_cambio'])) {
                $notas[] = $p['plan']['codigo'] . ': ' . $v['aviso'];
            }
            if ($v['comparar']) {
                $a = $v['actual']['estabilidad'];
                $l = $v['actual']['limites'];
                $comparaciones[] = [
                    $p['plan']['codigo'],
                    self::num($a['cg_transversal_m'], 3) . ' m',
                    self::num($l['desvio_max_centro_m'], 3) . ' m',
                    self::num($l['peso_max_bahia_t'], 3) . ' t',
                    $a['bahias_excedidas'] ? implode(', ', $a['bahias_excedidas']) : 'Ninguna',
                    $v['actual']['motivos'] ? implode(' ', $v['actual']['motivos']) : 'Cumple las reglas de estabilidad actuales',
                ];
            }
            foreach ($p['celdas'] as $c) {
                $celdas[] = [
                    $p['plan']['codigo'],
                    sprintf('%02d%02d%02d', $c['bahia'], $c['fila'], $c['nivel']),
                    $c['numero'],
                    $c['tamano'] ? $c['tamano'] . '′' : '—',
                    $c['tipo'],
                    self::num($c['peso_t'], 3) . ' t',
                    ['carga' => 'Carga', 'transito' => 'Tránsito'][$c['origen']] ?? 'Fuera de la visita',
                ];
            }
        }
        return self::acotar(
            [
                'registros' => count($planes),
                'resumen' => [
                    ['Planes incluidos', (string) count($planes)],
                    ['Planes aprobados', (string) count(array_filter($planes, fn($p) => $p['plan']['estado'] === 'Aprobado'))],
                    ['Contenedores estibados', (string) array_sum(array_map(fn($p) => count($p['celdas']), $planes))],
                ],
                'notas' => array_merge(
                    ['Posición BAPLIE = bahía (2 dígitos), fila (2) y nivel (2). El centro de gravedad transversal es el promedio de los brazos de fila ponderado por peso; negativo es babor. La columna Referencia identifica si se conserva la aprobación o se usa la configuración actual. Los recálculos actuales se presentan por separado y no reemplazan resultados aprobados.'],
                    $notas
                ),
                'tablas' => [
                    [
                        'titulo' => 'Planes y estabilidad',
                        'columnas' => [
                            'Plan',
                            'Buque',
                            'Visita',
                            'Estado',
                            'Cont.',
                            'Peso',
                            'CG transversal',
                            'Dentro de límite',
                            'Bahías excedidas',
                            'Manifiesto',
                            'Referencia',
                        ],
                        'filas' => $resumen,
                    ],
                    [
                        'titulo' => 'Posiciones de estiba',
                        'columnas' => ['Plan', 'Posición', 'Contenedor', 'Tamaño', 'Tipo', 'Peso', 'Origen'],
                        'filas' => $celdas,
                    ],
                    [
                        'titulo' => 'Recálculo con configuración actual (comparación)',
                        'columnas' => [
                            'Plan',
                            'CG actual',
                            'Límite transversal actual',
                            'Máximo por bahía actual',
                            'Bahías excedidas actuales',
                            'Validación actual',
                        ],
                        'filas' => $comparaciones,
                    ],
                ],
            ],
            $limite,
            $disponibles
        );
    }

    /**
     * Estadías en posiciones de patio a partir de tbl_2_movimientos M02: empiezan con patio_asignado,
     * continúan con patio_movido y terminan con patio_liberado. Una estadía abierta se mide hasta $ahora.
     */
    public static function estadiasPatio(?int $ahora = null): array
    {
        $ahora ??= time();
        $s = Db::conexion()->query("SELECT m.contenedor_id,c.numero,m.tipo_evento,m.detalle_json,m.created_at FROM tbl_2_movimientos m JOIN tbl_2_contenedores c ON c.id=m.contenedor_id WHERE m.modulo='m02' AND m.tipo_evento IN ('patio_asignado','patio_movido','patio_liberado') ORDER BY m.contenedor_id,m.id");
        $abiertas = [];
        $r = [];
        $codigo = fn(array $d) => isset($d['bloque']) ? sprintf('%s-%02d-%02d-%d', $d['bloque'], $d['fila'], $d['columna'], $d['altura']) : '—';
        foreach ($s as $f) {
            $d = self::json($f['detalle_json']);
            $c = (int) $f['contenedor_id'];
            $t = self::ts($f['created_at']);
            if ($f['tipo_evento'] === 'patio_asignado') {
                $abiertas[$c] = [
                    'contenedor' => $f['numero'],
                    'inicio' => $t,
                    'posicion_inicial' => $codigo($d),
                    'posicion' => $codigo($d),
                    'movimientos' => 0,
                ];
            } elseif ($f['tipo_evento'] === 'patio_movido' && isset($abiertas[$c])) {
                $abiertas[$c]['posicion'] = $codigo($d['destino'] ?? []);
                $abiertas[$c]['movimientos']++;
            } elseif ($f['tipo_evento'] === 'patio_liberado' && isset($abiertas[$c])) {
                $r[] = $abiertas[$c] + ['fin' => $t, 'abierta' => false];
                unset($abiertas[$c]);
            }
        }
        foreach ($abiertas as $a) {
            $r[] = $a + ['fin' => $ahora, 'abierta' => true];
        }
        foreach ($r as &$x) {
            $x['horas'] = round(max(0, $x['fin'] - $x['inicio']) / 3600, 2);
        }
        unset($x);
        usort($r, fn($a, $b) => $b['inicio'] <=> $a['inicio']);
        return $r;
    }

    /** 2. Permanencia exclusiva en posiciones de patio (M02). */
    public static function permanenciaPatio(?int $limite, ?int $ahora = null, ?Filtro $filtro = null): array
    {
        $filtro ??= new Filtro();
        $todas = array_values(array_filter(self::estadiasPatio($ahora), fn($e) => $filtro->aceptaFecha(gmdate(DATE_ATOM, $e['inicio']))));
        $cerradas = array_filter($todas, fn($e) => !$e['abierta']);
        $horas = array_column($cerradas, 'horas');
        $filas = array_map(
            fn($e) => [
                $e['contenedor'],
                $e['posicion_inicial'],
                $e['posicion'],
                self::local($e['inicio']),
                $e['abierta'] ? 'En patio' : self::local($e['fin']),
                (string) $e['movimientos'],
                self::num($e['horas']),
                self::num($e['horas'] / 24),
            ],
            $todas
        );
        return self::acotar(
            [
                'registros' => count($todas),
                'resumen' => [
                    ['Estadías registradas', (string) count($todas)],
                    ['Contenedores en patio ahora', (string) (count($todas) - count($cerradas))],
                    ['Permanencia media (cerradas)', $horas ? self::num(array_sum($horas) / count($horas)) . ' h' : 'Sin estadías cerradas'],
                    ['Permanencia máxima (cerradas)', $horas ? self::num(max($horas)) . ' h' : '—'],
                ],
                'notas' => ['Se mide desde la asignación a una posición de patio hasta su liberación; los cambios de posición no interrumpen la estadía. Las estadías abiertas se miden hasta la generación del reporte y no entran en la media.'],
                'tablas' => [[
                    'titulo' => 'Estadías en patio',
                    'columnas' => ['Contenedor', 'Posición inicial', 'Posición final/actual', 'Inicio (Lima)', 'Fin (Lima)', 'Cambios', 'Horas', 'Días'],
                    'filas' => $filas,
                ]],
            ],
            $limite
        );
    }

    /** 3. Liquidación de almacenamiento y demoras calculada por M10. */
    public static function demoras(?int $limite, ?Filtro $filtro = null): array
    {
        ['filas' => $rows, 'total' => $disponibles] = self::base(
            'tbl_2_m10_base',
            'm10',
            $limite,
            ',c.numero,n.nombre AS naviera',
            'JOIN tbl_2_contenedores c ON c.id=b.contenedor_id JOIN tbl_2_navieras n ON n.id=b.naviera_id',
            $filtro
        );
        $total = array_sum(array_map(fn($f) => $f['estado'] !== 'Anulado' ? (int) ($f['datos']['total_centavos'] ?? 0) : 0, $rows));
        return self::acotar(
            [
                'registros' => count($rows),
                'resumen' => [['Cobros', (string) count($rows)], ['Importe vigente (sin anulados)', Dinero::usd($total)]],
                'notas' => [],
                'tablas' => [[
                    'titulo' => 'Cobros de almacenamiento',
                    'columnas' => ['Código', 'Contenedor', 'Naviera', 'Estado', 'Días totales', 'Días cobrables', 'Importe'],
                    'filas' => array_map(
                        fn($f) => [
                            $f['codigo'],
                            $f['numero'],
                            $f['naviera'],
                            $f['estado'],
                            (string) ($f['datos']['dias_totales'] ?? '—'),
                            (string) ($f['datos']['dias_cobrables'] ?? '—'),
                            Dinero::usd((int) ($f['datos']['total_centavos'] ?? 0)),
                        ],
                        $rows
                    ),
                ]],
            ],
            $limite,
            $disponibles
        );
    }

    private static function margenReefer(): float
    {
        $v = Db::conexion()->query("SELECT valor FROM tbl_2_m6_config WHERE parametro='margen_alarma_c'")->fetchColumn();
        return is_numeric($v) ? (float) $v : 2.0;
    }

    /** 4. Histórico de temperaturas: cada lectura con fecha, valor, desviación y alarma. */
    public static function reeferTemperatura(?int $limite, ?Filtro $filtro = null): array
    {
        ['filas' => $rows, 'total' => $disponibles] = self::base('tbl_2_m6_base', 'm06', $limite, ',c.numero', 'JOIN tbl_2_contenedores c ON c.id=b.contenedor_id', $filtro, true);
        $margen = self::margenReefer();
        $lecturas = [];
        $fuera = 0;
        $sin = [];
        $total = 0;
        foreach ($rows as $f) {
            $obj = (float) $f['datos']['temp_objetivo'];
            $ls = $f['datos']['lecturas'] ?? [];
            if (!$ls) {
                $sin[] = [$f['codigo'], $f['numero'], (string) $f['datos']['toma'], self::num($obj, 1) . ' °C', $f['estado']];
            }
            foreach ($ls as $l) {
                if ($filtro && !$filtro->aceptaFecha((string) ($l['fecha_hora'] ?? ''))) {
                    continue;
                }
                $total++;
                $dev = (float) $l['temp'] - $obj;
                $alarma = abs($dev) > $margen;
                if ($alarma) {
                    $fuera++;
                }
                $lecturas[] = [
                    $f['codigo'],
                    $f['numero'],
                    (string) $f['datos']['toma'],
                    self::num($obj, 1) . ' °C',
                    $l['fecha_hora'],
                    self::num((float) $l['temp'], 2) . ' °C',
                    ($dev >= 0 ? '+' : '') . self::num($dev, 2) . ' °C',
                    $alarma ? 'Fuera de margen' : 'Normal',
                ];
            }
        }
        return self::acotar(
            [
                'registros' => count($rows),
                'resumen' => [
                    ['Conexiones', (string) count($rows)],
                    ['Lecturas registradas', (string) $total],
                    ['Lecturas fuera de margen', (string) $fuera],
                    ['Margen de alarma', '±' . self::num($margen, 1) . ' °C'],
                ],
                'notas' => [],
                'tablas' => [
                    [
                        'titulo' => 'Histórico de temperatura',
                        'columnas' => ['Conexión', 'Contenedor', 'Toma', 'Objetivo', 'Fecha y hora', 'Temperatura', 'Desviación', 'Estado'],
                        'filas' => $lecturas,
                    ],
                    [
                        'titulo' => 'Conexiones sin lecturas',
                        'columnas' => ['Conexión', 'Contenedor', 'Toma', 'Objetivo', 'Estado'],
                        'filas' => $sin,
                    ],
                ],
            ],
            $limite,
            $disponibles
        );
    }

    /**
     * Productividad STS desde las maniobras M04 confirmadas con grúa. Horas-grúa = intervalo entre el primer
     * y el último movimiento de esa grúa en la visita; productividad = movimientos / horas-grúa.
     */
    public static function productividad(?Filtro $filtro = null): array
    {
        $filtro ??= new Filtro();
        [$cond, $args] = $filtro->sqlFecha("COALESCE(json_extract(m.detalle_json,'\$.fecha_real'),m.created_at)");
        if ($filtro->visita !== null) {
            $cond .= " AND CAST(json_extract(m.detalle_json,'\$.visita_id') AS INTEGER)=?";
            $args[] = $filtro->visita;
        }
        $s = Db::conexion()->prepare("SELECT m.detalle_json,m.created_at,g.codigo AS grua,v.codigo AS visita FROM tbl_2_movimientos m LEFT JOIN tbl_2_m3_base g ON g.id=CAST(json_extract(m.detalle_json,'\$.maquina_id') AS INTEGER) LEFT JOIN tbl_2_m4_base v ON v.id=CAST(json_extract(m.detalle_json,'\$.visita_id') AS INTEGER) WHERE m.modulo='m04' AND m.tipo_evento IN ('buque_carga','buque_descarga') AND CAST(json_extract(m.detalle_json,'\$.presencia_version') AS INTEGER)=1 AND {$cond} ORDER BY m.id");
        $s->execute($args);
        $grupos = [];
        $sinGrua = 0;
        foreach ($s as $f) {
            $d = self::json($f['detalle_json']);
            if (empty($d['maquina_id']) || $f['grua'] === null) {
                $sinGrua++;
                continue;
            }
            $t = isset($d['fecha_real']) ? (new \DateTimeImmutable($d['fecha_real']))->getTimestamp() : self::ts($f['created_at']);
            $k = $f['grua'] . '|' . ($d['visita_id'] ?? 'sin-visita');
            $grupos[$k] ??= [
                'grua' => $f['grua'],
                'visita' => $f['visita'] ?? 'Sin cabecera · ID ' . ($d['visita_id'] ?? '—'),
                'movimientos' => 0,
                'inicio' => $t,
                'fin' => $t,
            ];
            $g =& $grupos[$k];
            $g['movimientos']++;
            $g['inicio'] = min($g['inicio'], $t);
            $g['fin'] = max($g['fin'], $t);
            unset($g);
        }
        foreach ($grupos as &$g) {
            $g['horas'] = ($g['fin'] - $g['inicio']) / 3600;
            $g['productividad'] = $g['movimientos'] >= 2 && $g['horas'] > 0 ? round($g['movimientos'] / $g['horas'], 2) : null;
        }
        unset($g);
        $porGrua = [];
        foreach ($grupos as $g) {
            $p =& $porGrua[$g['grua']];
            $p ??= ['movimientos' => 0, 'horas' => 0.0];
            if ($g['productividad'] !== null) {
                $p['movimientos'] += $g['movimientos'];
                $p['horas'] += $g['horas'];
            }
            unset($p);
        }
        return ['grupos' => array_values($grupos), 'por_grua' => $porGrua, 'sin_grua' => $sinGrua];
    }

    /** 5. Rendimiento por hora-grúa STS. */
    public static function productividadSts(?int $limite, ?Filtro $filtro = null): array
    {
        $p = self::productividad($filtro);
        $meta = Db::conexion()->query("SELECT valor FROM tbl_2_m4_config WHERE parametro='movimientos_por_hora_esperados'")->fetchColumn();
        $filas = array_map(
            fn($g) => [
                $g['grua'],
                $g['visita'],
                (string) $g['movimientos'],
                self::local($g['inicio']),
                self::local($g['fin']),
                self::num($g['horas'], 2),
                $g['productividad'] === null ? 'Insuficiente (menos de 2 movimientos o 0 h)' : self::num($g['productividad'], 2) . ' mov/h',
            ],
            $p['grupos']
        );
        $totales = [];
        foreach ($p['por_grua'] as $grua => $t) {
            $totales[] = [
                $grua,
                (string) $t['movimientos'],
                self::num($t['horas'], 2),
                $t['horas'] > 0 ? self::num($t['movimientos'] / $t['horas'], 2) . ' mov/h' : 'Insuficiente',
            ];
        }
        $insuficientes = array_filter($p['grupos'], fn($g) => $g['productividad'] === null);
        return self::acotar(
            [
                'registros' => count($p['grupos']),
                'resumen' => [
                    ['Maniobras con grúa', (string) array_sum(array_column($p['grupos'], 'movimientos'))],
                    ['Maniobras sin grúa registrada', (string) $p['sin_grua']],
                    ['Meta configurada (M04)', is_numeric($meta) ? $meta . ' mov/h' : '—'],
                    ['Maniobras sin intervalo calculable', (string) array_sum(array_column($insuficientes, 'movimientos'))],
                    ['Visitas-grúa sin intervalo calculable', (string) count($insuficientes)],
                ],
                'notas' => ['Horas-grúa = intervalo entre el primer y el último movimiento de la grúa en cada visita, con la hora real de confirmación. Productividad = movimientos / horas-grúa. Los totales usan únicamente movimientos y horas de visitas con al menos dos movimientos y un intervalo positivo; las visitas insuficientes se cuentan aparte. Las maniobras sin grúa asociada no se atribuyen a ninguna STS.'],
                'tablas' => [
                    [
                        'titulo' => 'Productividad por grúa y visita',
                        'columnas' => ['Grúa', 'Visita', 'Movimientos', 'Primer movimiento', 'Último movimiento', 'Horas-grúa', 'Productividad'],
                        'filas' => $filas,
                    ],
                    [
                        'titulo' => 'Totales por grúa (visitas con productividad calculable)',
                        'columnas' => ['Grúa', 'Movimientos', 'Horas-grúa', 'Productividad'],
                        'filas' => $totales,
                    ],
                ],
            ],
            $limite
        );
    }

    /** 6. Controles e incidentes PBIP con su nivel de protección. */
    public static function pbip(?int $limite, ?Filtro $filtro = null): array
    {
        ['filas' => $rows, 'total' => $disponibles] = self::base(
            'tbl_2_m13_base',
            'm13',
            $limite,
            ',v.codigo AS visita',
            'LEFT JOIN tbl_2_m4_base v ON v.id=CAST(json_extract(b.datos_json,\'$.visita_id\') AS INTEGER)',
            $filtro
        );
        $vigente = Db::conexion()->query("SELECT valor FROM tbl_2_m13_config WHERE parametro='nivel_proteccion_vigente'")->fetchColumn();
        $inc = count(array_filter($rows, fn($f) => ($f['datos']['tipo'] ?? '') === 'incidente'));
        return self::acotar(
            [
                'registros' => count($rows),
                'resumen' => [
                    ['Nivel de protección vigente', (string) ($vigente ?: '—')],
                    ['Controles', (string) (count($rows) - $inc)],
                    ['Incidentes', (string) $inc],
                ],
                'notas' => [],
                'tablas' => [[
                    'titulo' => 'Controles e incidentes',
                    'columnas' => ['Código', 'Tipo', 'Visita', 'Nivel de protección', 'Resultado', 'Estado', 'Descripción'],
                    'filas' => array_map(
                        fn($f) => [
                            $f['codigo'],
                            ucfirst((string) ($f['datos']['tipo'] ?? '—')),
                            $f['visita'] ?? '—',
                            isset($f['datos']['nivel_proteccion']) ? 'Nivel ' . (int) $f['datos']['nivel_proteccion'] : '—',
                            ucfirst((string) ($f['datos']['resultado'] ?? '—')),
                            $f['estado'],
                            (string) ($f['datos']['descripcion'] ?? ''),
                        ],
                        $rows
                    ),
                ]],
            ],
            $limite,
            $disponibles
        );
    }

    /** 7. Registro de pasos Gate. */
    public static function gate(?int $limite, ?Filtro $filtro = null): array
    {
        ['filas' => $rows, 'total' => $disponibles] = self::base('tbl_2_m5_base', 'm05', $limite, ',c.numero', 'JOIN tbl_2_contenedores c ON c.id=b.contenedor_id', $filtro);
        $ent = count(array_filter($rows, fn($f) => ($f['datos']['tipo'] ?? '') === 'entrada' && $f['estado'] === 'Registrado'));
        return self::acotar(
            [
                'registros' => count($rows),
                'resumen' => [
                    ['Pasos', (string) count($rows)],
                    ['Entradas vigentes', (string) $ent],
                    [
                        'Salidas vigentes',
                        (string) count(array_filter($rows, fn($f) => ($f['datos']['tipo'] ?? '') === 'salida' && $f['estado'] === 'Registrado')),
                    ],
                ],
                'notas' => [],
                'tablas' => [[
                    'titulo' => 'Pasos por la puerta',
                    'columnas' => ['Código', 'Contenedor', 'Paso', 'Placa', 'Fecha y hora', 'Estado'],
                    'filas' => array_map(
                        fn($f) => [
                            $f['codigo'],
                            $f['numero'],
                            ucfirst((string) ($f['datos']['tipo'] ?? '—')),
                            (string) ($f['datos']['placa'] ?? '—'),
                            (string) ($f['datos']['fecha_hora'] ?? '—'),
                            $f['estado'],
                        ],
                        $rows
                    ),
                ]],
            ],
            $limite,
            $disponibles
        );
    }

    /** 8. Liquidación a la naviera: todas las partidas que M09 calcula por visita. */
    public static function liquidacion(?int $limite, ?Filtro $filtro = null): array
    {
        ['filas' => $rows, 'total' => $disponibles] = self::base(
            'tbl_2_m9_base',
            'm09',
            $limite,
            ',n.nombre AS naviera,v.codigo AS visita',
            'JOIN tbl_2_navieras n ON n.id=b.naviera_id LEFT JOIN tbl_2_m4_base v ON v.id=CAST(json_extract(b.datos_json,\'$.visita_id\') AS INTEGER)',
            $filtro
        );
        $cab = [];
        $det = [];
        $vigente = 0;
        foreach ($rows as $f) {
            $cab[] = [
                $f['codigo'],
                $f['naviera'],
                $f['visita'] ?? '—',
                $f['estado'],
                (string) ($f['datos']['ata'] ?? '—'),
                (string) ($f['datos']['atd'] ?? '—'),
                Dinero::usd((int) ($f['datos']['total_centavos'] ?? 0)),
            ];
            if ($f['estado'] !== 'Anulada') {
                $vigente += (int) ($f['datos']['total_centavos'] ?? 0);
            }
            foreach ($f['datos']['conceptos'] ?? [] as $c) {
                $det[] = [
                    $f['codigo'],
                    $c['concepto'],
                    (string) $c['cantidad'],
                    $c['unidad'],
                    Dinero::usd((int) $c['tarifa_centavos']),
                    Dinero::usd((int) $c['subtotal_centavos']),
                ];
            }
        }
        return self::acotar(
            [
                'registros' => count($rows),
                'resumen' => [['Liquidaciones', (string) count($rows)], ['Importe vigente (sin anuladas)', Dinero::usd($vigente)]],
                'notas' => ['La factura incluye muellaje, movimientos, practicaje y remolque, más los cargos de almacenamiento y energía Reefer vinculados expresamente en M09. Cada cargo solo se incorpora a una factura emitida vigente; las facturas antiguas conservan sus conceptos originales.'],
                'tablas' => [
                    ['titulo' => 'Liquidaciones', 'columnas' => ['Código', 'Naviera', 'Visita', 'Estado', 'ATA', 'ATD', 'Total'], 'filas' => $cab],
                    [
                        'titulo' => 'Partidas',
                        'columnas' => ['Liquidación', 'Concepto', 'Cantidad', 'Unidad', 'Tarifa', 'Subtotal'],
                        'filas' => $det,
                    ],
                ],
            ],
            $limite,
            $disponibles
        );
    }

    /** 9. Inventario y rotación de vacíos. */
    public static function vacios(?int $limite, ?Filtro $filtro = null): array
    {
        ['filas' => $rows, 'total' => $disponibles] = self::base(
            'tbl_2_m16_base',
            'm16',
            $limite,
            ',c.numero,n.nombre AS naviera',
            'JOIN tbl_2_contenedores c ON c.id=b.contenedor_id LEFT JOIN tbl_2_navieras n ON n.id=CAST(json_extract(b.datos_json,\'$.naviera_id\') AS INTEGER)',
            $filtro
        );
        $stock = [];
        foreach ($rows as $f) {
            if ($f['estado'] === 'En stock') {
                $stock[$f['naviera'] ?? '—'] = ($stock[$f['naviera'] ?? '—'] ?? 0) + 1;
            }
        }
        $dias = [];
        foreach ($rows as $f) {
            if (!empty($f['datos']['fecha_entrega'])) {
                $dias[] = ((new \DateTimeImmutable($f['datos']['fecha_entrega']))->getTimestamp() - (new \DateTimeImmutable($f['datos']['fecha_ingreso']))->getTimestamp()) / 86400;
            }
        }
        return self::acotar(
            [
                'registros' => count($rows),
                'resumen' => [
                    ['Registros', (string) count($rows)],
                    ['En stock', (string) array_sum($stock)],
                    ['Rotación media (entregados)', $dias ? self::num(array_sum($dias) / count($dias)) . ' días' : 'Sin entregas'],
                ],
                'notas' => [],
                'tablas' => [
                    [
                        'titulo' => 'Stock por naviera',
                        'columnas' => ['Naviera', 'En stock'],
                        'filas' => array_map(fn($k, $v) => [$k, (string) $v], array_keys($stock), $stock),
                    ],
                    [
                        'titulo' => 'Vacíos',
                        'columnas' => ['Código', 'Contenedor', 'Naviera', 'Condición', 'Ingreso', 'Entrega', 'Estado'],
                        'filas' => array_map(
                            fn($f) => [
                                $f['codigo'],
                                $f['numero'],
                                $f['naviera'] ?? '—',
                                (string) ($f['datos']['condicion'] ?? '—'),
                                (string) ($f['datos']['fecha_ingreso'] ?? '—'),
                                (string) ($f['datos']['fecha_entrega'] ?? '—'),
                                $f['estado'],
                            ],
                            $rows
                        ),
                    ],
                ],
            ],
            $limite,
            $disponibles
        );
    }

    /** 10. Consumo eléctrico por toma a partir de lecturas del medidor (kWh acumulados). */
    public static function consumoReefer(?int $limite, ?Filtro $filtro = null): array
    {
        ['filas' => $rows, 'total' => $disponibles] = self::base('tbl_2_m6_base', 'm06', $limite, ',c.numero', 'JOIN tbl_2_contenedores c ON c.id=b.contenedor_id', $filtro);
        $totales = ['completa' => 0.0, 'parcial' => 0.0, 'en_curso' => 0.0];
        $cuentas = ['completa' => 0, 'parcial' => 0, 'en_curso' => 0, 'sin_medicion' => 0];
        $filas = [];
        $etiquetas = ['completa' => 'Completa', 'parcial' => 'Parcial', 'en_curso' => 'En curso', 'sin_medicion' => 'Sin medición'];
        foreach ($rows as $f) {
            $d = $f['datos'];
            $m = $d['medidor'] ?? [];
            $medicion = Reefer::medicion($d);
            $kwh = $medicion['kwh'];
            $estado = $medicion['estado'];
            $cuentas[$estado]++;
            if ($kwh !== null) {
                $totales[$estado] += $kwh;
            }
            $fin = $d['desconectado_en'] ?? null;
            $h = $fin ? ((new \DateTimeImmutable($fin))->getTimestamp() - (new \DateTimeImmutable($d['conectado_en']))->getTimestamp()) / 3600 : null;
            $filas[] = [
                $f['codigo'],
                $f['numero'],
                (string) $d['toma'],
                (string) $d['conectado_en'],
                $fin ?? 'Conectado',
                $h === null ? '—' : self::num($h),
                $m ? self::num((float) reset($m)['kwh'], 3) : '—',
                $m ? self::num((float) end($m)['kwh'], 3) : '—',
                $kwh === null ? 'Sin medición' : self::num($kwh, 3) . ' kWh',
                $etiquetas[$estado],
            ];
        }
        return self::acotar(
            [
                'registros' => count($rows),
                'resumen' => [
                    ['Conexiones', (string) count($rows)],
                    ['Medición completa', (string) $cuentas['completa']],
                    ['Medición parcial (cerradas)', (string) $cuentas['parcial']],
                    ['Medición en curso', (string) $cuentas['en_curso']],
                    ['Sin medición', (string) $cuentas['sin_medicion']],
                    ['Consumo completo', self::num($totales['completa'], 3) . ' kWh'],
                    ['Consumo parcial (cerradas)', self::num($totales['parcial'], 3) . ' kWh'],
                    ['Consumo en curso', self::num($totales['en_curso'], 3) . ' kWh'],
                ],
                'notas' => ['Consumo completo: conexión cerrada con lecturas tomadas al conectar y desconectar. Parcial: conexión cerrada con al menos dos lecturas, pero sin cubrir ambos extremos. En curso: conexión todavía abierta con al menos dos lecturas. Los tres consumos se muestran por separado; ninguno se estima. Con menos de dos lecturas se indica «Sin medición». Las columnas Lectura inicial/final muestran la primera y la última lectura disponibles, no necesariamente los extremos de la conexión.'],
                'tablas' => [[
                    'titulo' => 'Consumo por conexión',
                    'columnas' => [
                        'Conexión',
                        'Contenedor',
                        'Toma',
                        'Conexión',
                        'Desconexión',
                        'Horas de conexión',
                        'Lectura inicial',
                        'Lectura final',
                        'Consumo medido',
                        'Cobertura',
                    ],
                    'filas' => $filas,
                ]],
            ],
            $limite,
            $disponibles
        );
    }
}

class Pdf
{
    private static function h(mixed $v): string
    {
        return htmlspecialchars(is_scalar($v) || $v === null ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** HTML del reporte a partir del informe normalizado de Fuentes. Todo dato pasa por h(). */
    public static function html(int $tipo, string $codigo, array $informe, string $fecha): string
    {
        $def = Catalogo::tipo($tipo);
        $html = '<!doctype html><html><head><meta charset="UTF-8"><style>@page{margin:30px 32px 42px}body{font-family:DejaVu Sans,sans-serif;color:#183847;font-size:8.5px}h1{font-size:17px;color:#102f3d;margin:4px 0 8px}h2{font-size:11px;color:#143947;margin:14px 0 6px}.meta{border-bottom:2px solid #3aa99d;padding-bottom:10px;margin-bottom:12px}.eyebrow{color:#328679;font-size:8px;letter-spacing:1px}.note{background:#ecf5f4;padding:7px;margin:6px 0 10px}.kpi{width:100%;border-collapse:separate;border-spacing:6px 0;margin:0 -6px 6px}.kpi td{background:#f4f8f8;border:1px solid #cad8d9;padding:6px}.kpi b{display:block;font-size:11px;color:#102f3d}table.data{border-collapse:collapse;width:100%;table-layout:fixed}table.data th{background:#143947;color:white;text-align:left}table.data td,table.data th{border:1px solid #cad8d9;padding:4px;overflow-wrap:break-word}table.data tr:nth-child(even) td{background:#f4f8f8}.foot{position:fixed;bottom:-28px;font-size:8px;color:#4f6970}</style></head><body>';
        $html .= '<div class="meta"><div class="eyebrow">BAHÍA SERENA · REPORTE OPERATIVO ' . self::h((string) $tipo) . ' · FUENTE ' . self::h(strtoupper($def['modulo'])) . '</div><h1>' . self::h($def['titulo']) . '</h1><div>' . self::h($codigo) . ' · Generado ' . self::h($fecha) . ' · ' . (int) $informe['registros'] . ' registros de origen</div></div>';
        if (isset($informe['alcance'])) {
            $a = $informe['alcance'];
            $html .= '<p>Alcance: ' . (int) $a['incluidos'] . ' de ' . (int) $a['disponibles'] . ' registros de origen incluidos · ' . (int) $a['omitidos'] . ' omitidos.</p>';
        }
        if ($informe['resumen']) {
            $html .= '<table class="kpi">';
            foreach (array_chunk($informe['resumen'], 4) as $grupo) {
                $html .= '<tr>';
                foreach ($grupo as [$k, $v]) {
                    $html .= '<td style="width:25%">' . self::h($k) . '<b>' . self::h($v) . '</b></td>';
                }
                for ($n = count($grupo); $n < 4; $n++) {
                    $html .= '<td></td>';
                }
                $html .= '</tr>';
            }
            $html .= '</table>';
        }
        foreach ($informe['notas'] as $n) {
            $html .= '<p class="note">' . self::h($n) . '</p>';
        }
        foreach ($informe['tablas'] as $t) {
            $html .= '<h2>' . self::h($t['titulo']) . '</h2><table class="data"><thead><tr>';
            foreach ($t['columnas'] as $c) {
                $html .= '<th>' . self::h($c) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($t['filas'] as $f) {
                $html .= '<tr>';
                foreach ($f as $v) {
                    $html .= '<td>' . self::h($v) . '</td>';
                }
                $html .= '</tr>';
            }
            if (!$t['filas']) {
                $html .= '<tr><td colspan="' . count($t['columnas']) . '">Sin registros.</td></tr>';
            }
            $html .= '</tbody></table>';
        }
        return $html . '<div class="foot">' . self::h($codigo) . ' · Verifique la autenticidad en el módulo M17 con el archivo PDF original.</div></body></html>';
    }

    public static function crear(int $tipo, string $codigo, array $informe, string $fecha): string
    {
        $opciones = new Options();
        $opciones->set('isRemoteEnabled', false);
        $opciones->set('isJavascriptEnabled', false);
        $opciones->set('isPhpEnabled', false);
        $opciones->set('chroot', realpath(__DIR__ . '/../../..'));
        $pdf = new Dompdf($opciones);
        $pdf->loadHtml(self::html($tipo, $codigo, $informe, $fecha), 'UTF-8');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();
        return $pdf->output();
    }
}

class Modelo
{
    private static function ruta(): string
    {
        return (string) Config::get('reportes.ruta', __DIR__ . '/../../../storage/reportes');
    }

    private static function carpeta(): string
    {
        $ruta = self::ruta();
        if (!is_dir($ruta) && !mkdir($ruta, 0770, true) && !is_dir($ruta)) {
            throw new \RuntimeException('No se pudo crear la carpeta de reportes.');
        }
        return $ruta;
    }

    /** Informe calculado de la fuente operativa del tipo, limitado por max_filas. */
    private static function fuente(int $tipo, array $filtros = [], bool $completo = false): array
    {
        $def = Catalogo::tipo($tipo);
        $s = Db::conexion()->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?");
        $s->execute([$def['tabla']]);
        if (!$s->fetchColumn()) {
            throw new \DomainException('La tabla de origen de este reporte no está disponible.');
        }
        $limite = Db::conexion()->query("SELECT valor FROM tbl_2_m17_config WHERE parametro='max_filas'")->fetchColumn();
        if (filter_var($limite, FILTER_VALIDATE_INT) === false || (int) $limite < 1 || (int) $limite > 1000) {
            throw new \RuntimeException('Límite de reporte inválido.');
        }
        return Fuentes::informe($tipo, $completo ? null : (int) $limite, $filtros);
    }

    public static function generar(int $tipo, array $filtros = []): int
    {
        Permisos::exigir('m17', 'crear');
        if (Contexto::modulo() !== 'm17') {
            throw new \LogicException('Contexto de reportes incorrecto.');
        }
        $def = Catalogo::tipo($tipo);
        Permisos::exigir($def['modulo'], 'ver');
        $informe = self::fuente($tipo, $filtros);
        $codigo = 'PDF-' . strtoupper(bin2hex(random_bytes(6)));
        $fecha = (new \DateTimeImmutable('now', new \DateTimeZone((string) Config::get('zona_horaria', 'America/Lima'))))->format(DATE_ATOM);
        $bytes = Pdf::crear($tipo, $codigo, $informe, $fecha);
        $hash = hash('sha256', $bytes);
        $firma = Firma::calcular($hash);
        $nombre = $codigo . '.pdf';
        $archivo = self::carpeta() . DIRECTORY_SEPARATOR . $nombre;
        if (file_put_contents($archivo, $bytes, LOCK_EX) !== strlen($bytes)) {
            @unlink($archivo);
            throw new \RuntimeException('No se pudo guardar el PDF.');
        }
        try {
            return Db::transaccion(function () use ($tipo, $def, $codigo, $fecha, $informe, $hash, $firma, $nombre): int {
                $p = Db::conexion();
                $datos = [
                    'tipo' => $tipo,
                    'modulo_origen' => $def['modulo'],
                    'generado_en' => $fecha,
                    'filas' => (int) $informe['registros'],
                    'resumen' => $informe['resumen'],
                    'alcance' => $informe['alcance'],
                    'notas' => $informe['notas'],
                    'filtros' => $informe['filtros'],
                ];
                $p->prepare("INSERT INTO tbl_2_m17_base(codigo,descripcion,estatus_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m17' AND nombre='Generado'),?)")->execute([$codigo, $def['titulo'], json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
                $id = (int) $p->lastInsertId();
                $p->prepare('INSERT INTO rel_2_m17_entidad(m17_id,usuario_id) VALUES(?,?)')->execute([$id, Auth::usuario()['id']]);
                $p->prepare('INSERT INTO tbl_2_m17_pdf_log(reporte_id,nombre_archivo,hash_sha256,firma_hmac,usuario_id) VALUES(?,?,?,?,?)')->execute([$id, $nombre, $hash, $firma, Auth::usuario()['id']]);
                Auditoria::registrar('generar_pdf', 'tbl_2_m17_base', $id, null, ['codigo' => $codigo, 'tipo' => $tipo, 'hash_sha256' => $hash]);
                return $id;
            });
        } catch (\Throwable $e) {
            @unlink($archivo);
            throw $e;
        }
    }

    public static function obtener(int $id): array
    {
        Permisos::exigir('m17', 'ver');
        $s = Db::conexion()->prepare("SELECT b.*,e.nombre AS estado,l.nombre_archivo,l.hash_sha256,l.firma_hmac,l.created_at AS pdf_creado FROM tbl_2_m17_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m17' JOIN tbl_2_m17_pdf_log l ON l.reporte_id=b.id WHERE b.id=?");
        $s->execute([$id]);
        $f = $s->fetch();
        if (!$f) {
            throw new RutaNoEncontrada('Reporte inexistente.');
        }
        $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($f['datos_json']);
        // Cada reporte conserva el permiso de su fuente: quien no ve el módulo de origen no consulta ni descarga sus datos.
        $origen = $f['datos']['modulo_origen'] ?? null;
        if (!is_string($origen) || !in_array($origen, self::modulosVisibles(), true)) {
            throw new ErrorHttp(403);
        }
        return $f;
    }

    /** Exporta todos los registros de la selección; no crea un PDF ni modifica reportes anteriores. */
    public static function exportar(int $tipo, array $filtros = [])
    {
        Permisos::exigir('m17', 'ver');
        $def = Catalogo::tipo($tipo);
        Permisos::exigir($def['modulo'], 'ver');
        return Db::transaccion(function () use ($tipo, $filtros) {
            $informe = self::fuente($tipo, $filtros, true);
            $csv = Csv::crear($informe);
            try {
                Auditoria::registrar(
                    'exportar_csv',
                    'tbl_2_m17_base',
                    0,
                    null,
                    ['tipo' => $tipo, 'filtros' => $informe['filtros'], 'registros' => $informe['registros']]
                );
            } catch (\Throwable $e) {
                fclose($csv);
                throw $e;
            }
            return $csv;
        });
    }

    /** Solo visitas vinculadas a fuentes que el rol puede leer. */
    public static function visitasFiltro(): array
    {
        Permisos::exigir('m17', 'ver');
        $partes = [];
        foreach (['m01' => 'tbl_2_m1_base', 'm13' => 'tbl_2_m13_base', 'm09' => 'tbl_2_m9_base'] as $m => $t) {
            if (Permisos::puede($m, 'ver')) {
                $partes[] = "SELECT CAST(json_extract(datos_json,'\$.visita_id') AS INTEGER) AS id FROM {$t}";
            }
        }
        if (Permisos::puede('m03', 'ver')) {
            $partes[] = "SELECT CAST(json_extract(detalle_json,'\$.visita_id') AS INTEGER) AS id FROM tbl_2_movimientos WHERE modulo='m04' AND tipo_evento IN ('buque_carga','buque_descarga') AND json_extract(detalle_json,'\$.presencia_version')=1";
        }
        if (!$partes) {
            return [];
        }
        return Db::conexion()->query('SELECT v.id,v.codigo FROM tbl_2_m4_base v WHERE v.id IN (' . implode(' UNION ', $partes) . ') ORDER BY v.id DESC')->fetchAll();
    }

    /** Módulos de origen del catálogo que el usuario actual puede ver. */
    public static function modulosVisibles(): array
    {
        return array_values(array_filter(array_unique(array_column(Catalogo::TIPOS, 'modulo')), fn($m) => Permisos::puede($m, 'ver')));
    }

    /** Tipos que el usuario actual puede generar: m17.crear más el permiso de lectura de la fuente. */
    public static function tiposGenerables(): array
    {
        if (!Permisos::puede('m17', 'crear')) {
            return [];
        }
        return array_keys(array_filter(Catalogo::TIPOS, fn($d) => Permisos::puede($d['modulo'], 'ver')));
    }

    public static function listar(int $pagina = 1): array
    {
        Permisos::exigir('m17', 'ver');
        $modulos = self::modulosVisibles();
        if (!$modulos) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($modulos), '?'));
        $s = Db::conexion()->prepare("SELECT id FROM tbl_2_m17_base WHERE json_extract(datos_json,'\$.modulo_origen') IN ({$marcas}) ORDER BY id DESC LIMIT 21 OFFSET ?");
        foreach ($modulos as $i => $m) {
            $s->bindValue($i + 1, $m);
        }
        $s->bindValue(count($modulos) + 1, (max(1, $pagina) - 1) * 20, \PDO::PARAM_INT);
        $s->execute();
        return array_map(fn($id) => self::obtener((int) $id), $s->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function archivo(int $id): string
    {
        $f = self::obtener($id);
        $nombre = $f['nombre_archivo'];
        if (!preg_match('/^PDF-[A-F0-9]{12}\.pdf$/D', $nombre)) {
            throw new \RuntimeException('Nombre de PDF inválido.');
        }
        $ruta = self::ruta() . DIRECTORY_SEPARATOR . $nombre;
        if (!is_file($ruta)) {
            throw new RutaNoEncontrada('PDF no disponible.');
        }
        if (!hash_equals($f['hash_sha256'], hash_file('sha256', $ruta)) || !hash_equals($f['firma_hmac'], Firma::calcular($f['hash_sha256']))) {
            throw new \DomainException('El PDF almacenado fue alterado.');
        }
        return $ruta;
    }

    public static function verificar(string $ruta): string
    {
        Permisos::exigir('m17', 'ver');
        if (!is_file($ruta) || filesize($ruta) > 10 * 1024 * 1024 || filesize($ruta) < 5) {
            return 'Alterado';
        }
        $f = fopen($ruta, 'rb');
        $cabecera = fread($f, 5);
        fclose($f);
        if ($cabecera !== '%PDF-') {
            return 'Alterado';
        }
        $hash = hash_file('sha256', $ruta);
        $s = Db::conexion()->prepare('SELECT hash_sha256,firma_hmac FROM tbl_2_m17_pdf_log WHERE hash_sha256=?');
        $s->execute([$hash]);
        foreach ($s->fetchAll() as $fila) {
            if (hash_equals($fila['hash_sha256'], $hash) && hash_equals($fila['firma_hmac'], Firma::calcular($hash))) {
                return 'Auténtico';
            }
        }
        return 'Alterado';
    }
}
