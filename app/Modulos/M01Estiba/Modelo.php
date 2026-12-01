<?php

namespace App\Modulos\M01Estiba;

use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Contexto;
use App\Nucleo\Db;
use App\Nucleo\Permisos;
use App\Nucleo\Presencia;
use App\Nucleo\RutaNoEncontrada;

/**
 * Cálculo operativo de estiba y estabilidad, sin base de datos.
 * Una celda es ['bahia'=>int,'fila'=>int,'nivel'=>int,'contenedor_id'=>int,'peso_t'=>float].
 * Las filas se numeran de babor (1) a estribor (N); el eje del buque queda en (N+1)/2.
 */
class Reglas
{
    /** Bahías disponibles según la eslora; al menos 1 y como máximo 40. */
    public static function bahiasDeBuque(float $eslora, float $metrosPorBahia): int
    {
        if ($eslora <= 0 || $metrosPorBahia <= 0) {
            return 1;
        }
        return max(1, min(40, (int) floor($eslora / $metrosPorBahia)));
    }

    public static function clave(int $bahia, int $fila, int $nivel): string
    {
        return $bahia . '-' . $fila . '-' . $nivel;
    }

    /** Distancia transversal de una fila al eje del buque, en metros (negativo = babor). */
    public static function brazoFila(int $fila, int $filas, float $anchoFila): float
    {
        return ($fila - ($filas + 1) / 2) * $anchoFila;
    }

    /** Errores de coordenadas y peso de una celda frente a los límites del buque. */
    public static function validarCelda(array $c, array $lim): array
    {
        $e = [];
        foreach (['bahia' => $lim['bahias'], 'fila' => $lim['filas'], 'nivel' => $lim['niveles']] as $campo => $max) {
            $v = $c[$campo] ?? null;
            if (!is_int($v) || $v < 1 || $v > $max) {
                $e[] = "La {$campo} debe estar entre 1 y {$max}.";
            }
        }
        $peso = $c['peso_t'] ?? null;
        if (!is_float($peso) && !is_int($peso) || !is_finite((float) $peso) || (float) $peso <= 0 || (float) $peso > $lim['peso_max_contenedor_t']) {
            $e[] = 'El peso debe ser mayor que 0 y hasta ' . self::numero($lim['peso_max_contenedor_t']) . ' t.';
        }
        if (!is_int($c['contenedor_id'] ?? null) || $c['contenedor_id'] < 1) {
            $e[] = 'Seleccione un contenedor válido.';
        }
        return $e;
    }

    /**
     * Asignaciones contradictorias: dos contenedores en una celda, un contenedor en dos celdas
     * o un contenedor apoyado sobre una celda vacía.
     */
    public static function contradicciones(array $celdas): array
    {
        $e = [];
        $ocupadas = [];
        $contenedores = [];
        foreach ($celdas as $c) {
            $k = self::clave($c['bahia'], $c['fila'], $c['nivel']);
            if (isset($ocupadas[$k])) {
                $e[] = "La celda {$k} tiene más de un contenedor.";
            }
            $ocupadas[$k] = true;
            if (isset($contenedores[$c['contenedor_id']])) {
                $e[] = 'El contenedor ' . $c['contenedor_id'] . ' está asignado a más de una celda.';
            }
            $contenedores[$c['contenedor_id']] = true;
        }
        foreach ($celdas as $c) {
            if ($c['nivel'] > 1 && !isset($ocupadas[self::clave($c['bahia'], $c['fila'], $c['nivel'] - 1)])) {
                $e[] = 'La celda ' . self::clave($c['bahia'], $c['fila'], $c['nivel']) . ' no tiene un contenedor de apoyo debajo.';
            }
        }
        return array_values(array_unique($e));
    }

    public static function celdaOcupada(array $celdas, int $bahia, int $fila, int $nivel): bool
    {
        foreach ($celdas as $c) {
            if ($c['bahia'] === $bahia && $c['fila'] === $fila && $c['nivel'] === $nivel) {
                return true;
            }
        }
        return false;
    }

    public static function tieneEncima(array $celdas, int $bahia, int $fila, int $nivel): bool
    {
        foreach ($celdas as $c) {
            if ($c['bahia'] === $bahia && $c['fila'] === $fila && $c['nivel'] > $nivel) {
                return true;
            }
        }
        return false;
    }

    /** Toneladas por bahía, ordenadas por número de bahía. */
    public static function pesosPorBahia(array $celdas): array
    {
        $p = [];
        foreach ($celdas as $c) {
            $p[$c['bahia']] = round(($p[$c['bahia']] ?? 0) + (float) $c['peso_t'], 3);
        }
        ksort($p);
        return $p;
    }

    public static function bahiasExcedidas(array $celdas, float $max): array
    {
        return array_keys(array_filter(self::pesosPorBahia($celdas), fn($t) => $t > $max + 1.0E-9));
    }

    /** Centro de gravedad transversal: brazo de cada fila ponderado por peso. Sin peso, 0 (en el eje). */
    public static function centroTransversal(array $celdas, int $filas, float $anchoFila): float
    {
        $peso = 0.0;
        $momento = 0.0;
        foreach ($celdas as $c) {
            $peso += (float) $c['peso_t'];
            $momento += (float) $c['peso_t'] * self::brazoFila($c['fila'], $filas, $anchoFila);
        }
        return $peso > 0 ? round($momento / $peso, 3) : 0.0;
    }

    public static function pesoTotal(array $celdas): float
    {
        return round(array_sum(array_map(fn($c) => (float) $c['peso_t'], $celdas)), 3);
    }

    /** Resumen de estabilidad que se muestra en pantalla, en la API 3D y en el reporte. */
    public static function estabilidad(array $celdas, array $lim): array
    {
        $cg = self::centroTransversal($celdas, $lim['filas'], $lim['ancho_fila_m']);
        $excedidas = self::bahiasExcedidas($celdas, $lim['peso_max_bahia_t']);
        return [
            'peso_total_t' => self::pesoTotal($celdas),
            'cg_transversal_m' => $cg,
            'desvio_max_m' => $lim['desvio_max_centro_m'],
            'dentro_limite' => abs($cg) <= $lim['desvio_max_centro_m'] + 1.0E-9,
            'lado' => abs($cg) < 1.0E-9 ? 'eje' : ($cg < 0 ? 'babor' : 'estribor'),
            'pesos_bahia' => self::pesosPorBahia($celdas),
            'bahias_excedidas' => $excedidas,
            'peso_max_bahia_t' => $lim['peso_max_bahia_t'],
        ];
    }

    /** Motivos que impiden aprobar el plan. Vacío significa que el cálculo operativo lo admite. */
    public static function motivosNoAprobar(array $celdas, array $lim): array
    {
        if (!$celdas) {
            return ['El plan no tiene contenedores asignados.'];
        }
        $m = self::contradicciones($celdas);
        foreach ($celdas as $c) {
            foreach (self::validarCelda($c, $lim) as $e) {
                $m[] = 'Celda ' . self::clave((int) $c['bahia'], (int) $c['fila'], (int) $c['nivel']) . ': ' . $e;
            }
        }
        foreach (self::bahiasExcedidas($celdas, $lim['peso_max_bahia_t']) as $b) {
            $m[] = "La bahía {$b} supera " . self::numero($lim['peso_max_bahia_t']) . ' t.';
        }
        $cg = self::centroTransversal($celdas, $lim['filas'], $lim['ancho_fila_m']);
        if (abs($cg) > $lim['desvio_max_centro_m'] + 1.0E-9) {
            $m[] = 'El centro de gravedad transversal está a ' . self::numero(abs($cg)) . ' m del eje; el máximo es ' . self::numero($lim['desvio_max_centro_m']) . ' m.';
        }
        return array_values(array_unique($m));
    }

    public static function numero(float $v): string
    {
        return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.');
    }

    /** Convierte el peso del formulario (t, hasta tres decimales) en número. */
    public static function peso(mixed $v): float
    {
        if (!is_string($v) && !is_int($v) && !is_float($v)) {
            throw new \InvalidArgumentException('Indique el peso en toneladas.');
        }
        $v = str_replace(',', '.', trim((string) $v));
        if (!preg_match('/^\d{1,3}(\.\d{1,3})?$/D', $v)) {
            throw new \InvalidArgumentException('El peso debe tener hasta tres decimales, en toneladas.');
        }
        return (float) $v;
    }
}

/**
 * Planes de estiba por visita. Único lugar con SQL de M01.
 * El plan describe la carga que queda a bordo al zarpar: cargas de la secuencia M04
 * y contenedores en tránsito del manifiesto que no se descargan en esta escala.
 */
class Modelo
{
    private const ESTADOS_VISITA_PLAN = ['Programada', 'Atracada'];

    private static function contexto(): void
    {
        if (Contexto::modulo() !== 'm01') {
            throw new \LogicException('Contexto de estiba incorrecto.');
        }
    }

    private static function ahora(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('America/Lima')))->format(DATE_ATOM);
    }

    private static function json(array $d): string
    {
        return json_encode($d, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /** Límites vigentes del buque del plan y de la configuración M01. */
    public static function limites(?float $eslora = null): array
    {
        $c = Db::conexion()->query('SELECT parametro,valor FROM tbl_2_m1_config')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $num = function (string $k, float $min, float $max) use ($c): float {
            $v = $c[$k] ?? null;
            if (!is_numeric($v) || (float) $v < $min || (float) $v > $max) {
                throw new \RuntimeException("Configuración M01 inválida: {$k}.");
            }
            return (float) $v;
        };
        $lim = [
            'peso_max_bahia_t' => $num('peso_max_bahia_t', 1, 5000),
            'desvio_max_centro_m' => $num('desvio_max_centro_m', 0.01, 20),
            'filas' => (int) $num('filas_por_bahia', 2, 24),
            'niveles' => (int) $num('niveles_max', 1, 12),
            'ancho_fila_m' => $num('ancho_fila_m', 1, 5),
            'eslora_por_bahia_m' => $num('eslora_por_bahia_m', 5, 50),
            'peso_max_contenedor_t' => $num('peso_max_contenedor_t', 1, 60),
        ];
        $lim['bahias'] = Reglas::bahiasDeBuque((float) ($eslora ?? 0), $lim['eslora_por_bahia_m']);
        return $lim;
    }

    public static function configuracion(): array
    {
        Permisos::exigir('m01', 'ver');
        return Db::conexion()->query("SELECT parametro,valor,version FROM tbl_2_m1_config\n             WHERE parametro <> 'exigir_plan_para_operar' ORDER BY parametro")->fetchAll();
    }

    /** Cambia un parámetro y sube su versión, con auditoría. */
    public static function configurar(string $parametro, string $valor): void
    {
        Permisos::exigir('m01', 'editar');
        self::contexto();
        $rangos = ['peso_max_bahia_t' => [1, 5000], 'desvio_max_centro_m' => [0.01, 20], 'peso_max_contenedor_t' => [1, 60]];
        if (!isset($rangos[$parametro])) {
            throw new \InvalidArgumentException('Parámetro no editable.');
        }
        $valor = str_replace(',', '.', trim($valor));
        if (!is_numeric($valor) || (float) $valor < $rangos[$parametro][0] || (float) $valor > $rangos[$parametro][1]) {
            throw new \InvalidArgumentException('Valor fuera de rango.');
        }
        Db::transaccion(function () use ($parametro, $valor) {
            $p = Db::conexion();
            $s = $p->prepare('SELECT * FROM tbl_2_m1_config WHERE parametro=?');
            $s->execute([$parametro]);
            $antes = $s->fetch();
            if (!$antes) {
                throw new \RuntimeException('Parámetro inexistente.');
            }
            if ($antes['valor'] === $valor) {
                return;
            }
            $p->prepare('UPDATE tbl_2_m1_config SET valor=?,version=version+1 WHERE parametro=?')->execute([$valor, $parametro]);
            $s->execute([$parametro]);
            Auditoria::registrar('configurar_estiba', 'tbl_2_m1_config', (int) $antes['id'], $antes, $s->fetch());
        });
    }

    private static function buscar(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT b.*,e.nombre AS estado,u.nombre AS buque,u.eslora,u.imo FROM tbl_2_m1_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m01' JOIN tbl_2_buques u ON u.id=b.buque_id WHERE b.id=?");
        $s->execute([$id]);
        $f = $s->fetch();
        if (!$f) {
            throw new RutaNoEncontrada('Plan de estiba inexistente.');
        }
        $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($f['datos_json']);
        $f['datos']['celdas'] = array_map(
            fn($c) => [
                'bahia' => (int) $c['bahia'],
                'fila' => (int) $c['fila'],
                'nivel' => (int) $c['nivel'],
                'contenedor_id' => (int) $c['contenedor_id'],
                'peso_t' => (float) $c['peso_t'],
            ],
            $f['datos']['celdas'] ?? []
        );
        return $f;
    }

    public static function obtener(int $id): array
    {
        Permisos::exigir('m01', 'ver');
        return self::buscar($id);
    }

    public static function historial(int $id): array
    {
        Permisos::exigir('m01', 'ver');
        $s = Db::conexion()->prepare("SELECT a.accion,a.created_at,u.nombre AS usuario FROM tbl_2_auditoria a LEFT JOIN tbl_2_usuarios u ON u.id=a.usuario_id WHERE a.tabla='tbl_2_m1_base' AND a.registro_id=? ORDER BY a.id DESC LIMIT 50");
        $s->execute([$id]);
        return $s->fetchAll();
    }

    public static function listar(int $pagina = 1, string $estado = ''): array
    {
        Permisos::exigir('m01', 'ver');
        $sql = "SELECT b.id FROM tbl_2_m1_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m01'" . ($estado !== '' ? ' WHERE e.nombre=?' : '') . ' ORDER BY b.id DESC LIMIT 21 OFFSET ?';
        $s = Db::conexion()->prepare($sql);
        $i = 1;
        if ($estado !== '') {
            $s->bindValue($i++, $estado);
        }
        $s->bindValue($i, (max(1, $pagina) - 1) * 20, \PDO::PARAM_INT);
        $s->execute();
        return array_map(fn($id) => self::buscar((int) $id), $s->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Visita M04 con su estado, sin depender del permiso m04 del planificador. */
    private static function visita(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT v.id,v.codigo,v.buque_id,v.datos_json,e.nombre AS estado,u.nombre AS buque,u.eslora FROM tbl_2_m4_base v JOIN tbl_2_estatus e ON e.id=v.estatus_id AND e.modulo='m04' JOIN tbl_2_buques u ON u.id=v.buque_id WHERE v.id=?");
        $s->execute([$id]);
        $f = $s->fetch();
        if (!$f) {
            throw new \InvalidArgumentException('Visita inexistente.');
        }
        $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($f['datos_json']);
        return $f;
    }

    /** Visitas en las que todavía se puede preparar un plan. */
    public static function visitasPlanificables(): array
    {
        Permisos::exigir('m01', 'ver');
        $s = Db::conexion()->query("SELECT v.id,v.codigo,u.nombre AS buque,e.nombre AS estado FROM tbl_2_m4_base v JOIN tbl_2_estatus e ON e.id=v.estatus_id AND e.modulo='m04' JOIN tbl_2_buques u ON u.id=v.buque_id WHERE e.nombre IN ('Programada','Atracada') ORDER BY v.id DESC LIMIT 200");
        return $s->fetchAll();
    }

    /** Plan no cerrado de una visita, si existe. */
    public static function planActivoDeVisita(int $visita): ?array
    {
        $s = Db::conexion()->prepare("SELECT b.id FROM tbl_2_m1_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m01' WHERE e.nombre IN ('Borrador','Aprobado') AND CAST(json_extract(b.datos_json,'\$.visita_id') AS INTEGER)=? ORDER BY b.id DESC LIMIT 1");
        $s->execute([$visita]);
        $id = $s->fetchColumn();
        return $id === false ? null : self::buscar((int) $id);
    }

    /**
     * Contenedores que pueden ir en el plan de la visita, con su origen:
     * 'carga' (maniobra de carga de la secuencia) o 'transito' (manifiesto sin descarga en esta escala).
     */
    public static function elegibles(array $visita): array
    {
        $descargas = [];
        $r = [];
        foreach ($visita['datos']['secuencia'] ?? [] as $p) {
            if ($p['operacion'] === 'descarga') {
                $descargas[(int) $p['contenedor_id']] = true;
            } elseif ($p['operacion'] === 'carga') {
                $r[(int) $p['contenedor_id']] = 'carga';
            }
        }
        foreach ($visita['datos']['manifiesto']['contenedores'] ?? [] as $c) {
            if (!isset($descargas[(int) $c]) && !isset($r[(int) $c])) {
                $r[(int) $c] = 'transito';
            }
        }
        return $r;
    }

    /** Valida que un contenedor pueda viajar en el plan de esa visita sin contradicciones con M04 y presencia. */
    private static function exigirElegible(array $visita, int $contenedor, int $planId): string
    {
        $elegibles = self::elegibles($visita);
        foreach ($visita['datos']['secuencia'] ?? [] as $p) {
            if ($p['operacion'] === 'descarga' && (int) $p['contenedor_id'] === $contenedor) {
                throw new \DomainException('El contenedor se descarga en esta escala; no puede quedar en el plan de salida.');
            }
        }
        if (!isset($elegibles[$contenedor])) {
            throw new \DomainException('El contenedor no figura como carga de la secuencia ni como tránsito del manifiesto de esta visita.');
        }
        $p = Presencia::estado($contenedor);
        if ($p['ubicacion'] === 'buque' && (int) $p['buque_id'] !== (int) $visita['buque_id']) {
            throw new \DomainException('El contenedor figura a bordo de otro buque.');
        }
        $s = Db::conexion()->prepare("SELECT b.codigo FROM tbl_2_m1_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m01', json_each(b.datos_json,'\$.celdas') c WHERE e.nombre IN ('Borrador','Aprobado') AND b.id<>? AND CAST(json_extract(c.value,'\$.contenedor_id') AS INTEGER)=? LIMIT 1");
        $s->execute([$planId, $contenedor]);
        $otro = $s->fetchColumn();
        if ($otro !== false) {
            throw new \DomainException('El contenedor ya está en otro plan de estiba activo (' . $otro . ').');
        }
        return $elegibles[$contenedor];
    }

    public static function crear(int $visitaId, string $descripcion): int
    {
        Permisos::exigir('m01', 'crear');
        self::contexto();
        $descripcion = trim($descripcion);
        if ($visitaId < 1) {
            throw new \InvalidArgumentException('Seleccione una visita.');
        }
        if (mb_strlen($descripcion) < 3 || mb_strlen($descripcion) > 500) {
            throw new \InvalidArgumentException('La descripción debe tener entre 3 y 500 caracteres.');
        }
        return Db::transaccion(function () use ($visitaId, $descripcion): int {
            $p = Db::conexion();
            $v = self::visita($visitaId);
            if (!in_array($v['estado'], self::ESTADOS_VISITA_PLAN, true)) {
                throw new \DomainException('El plan se prepara con la visita Programada o Atracada.');
            }
            if (self::planActivoDeVisita($visitaId)) {
                throw new \DomainException('La visita ya tiene un plan de estiba activo. Ciérrelo antes de crear otro.');
            }
            $datos = ['visita_id' => $visitaId, 'revision' => 0, 'celdas' => []];
            $p->prepare("INSERT INTO tbl_2_m1_base(codigo,descripcion,estatus_id,buque_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m01' AND nombre='Borrador'),?,?)")->execute(['EST-' . strtoupper(bin2hex(random_bytes(5))), $descripcion, (int) $v['buque_id'], self::json($datos)]);
            $id = (int) $p->lastInsertId();
            $p->prepare('INSERT OR IGNORE INTO rel_2_m1_entidad(m1_id,usuario_id) VALUES(?,?)')->execute([$id, Auth::usuario()['id']]);
            Auditoria::registrar('crear_plan_estiba', 'tbl_2_m1_base', $id, null, self::buscar($id));
            return $id;
        });
    }

    /** Cambio de celdas en borrador con protección de revisión. */
    private static function editar(int $id, int $revision, string $accion, callable $cambio): void
    {
        Permisos::exigir('m01', 'editar');
        self::contexto();
        Db::transaccion(function () use ($id, $revision, $accion, $cambio) {
            $antes = self::buscar($id);
            $datos = $antes['datos'];
            if ($antes['estado'] !== 'Borrador') {
                throw new \DomainException('Solo se modifica un plan en Borrador. Un plan aprobado o cerrado es inmutable.');
            }
            if ((int) ($datos['revision'] ?? 0) !== $revision) {
                throw new \DomainException('El plan cambió en otra sesión. Recargue la página.');
            }
            $v = self::visita((int) $datos['visita_id']);
            if (!in_array($v['estado'], self::ESTADOS_VISITA_PLAN, true)) {
                throw new \DomainException('La visita ya no admite cambios de estiba.');
            }
            $lim = self::limites((float) $antes['eslora']);
            $celdas = $datos['celdas'];
            $cambio($celdas, $v, $lim);
            if ($e = Reglas::contradicciones($celdas)) {
                throw new \DomainException($e[0]);
            }
            $datos['celdas'] = array_values($celdas);
            $datos['revision'] = $revision + 1;
            Db::conexion()->prepare('UPDATE tbl_2_m1_base SET datos_json=? WHERE id=?')->execute([self::json($datos), $id]);
            Db::conexion()->prepare('INSERT OR IGNORE INTO rel_2_m1_entidad(m1_id,usuario_id) VALUES(?,?)')->execute([$id, Auth::usuario()['id']]);
            Auditoria::registrar($accion, 'tbl_2_m1_base', $id, $antes, self::buscar($id));
        });
    }

    public static function asignar(int $id, int $revision, int $bahia, int $fila, int $nivel, int $contenedor, float $peso): void
    {
        self::editar(
            $id,
            $revision,
            'asignar_celda_estiba',
            function (array &$celdas, array $v, array $lim) use ($id, $bahia, $fila, $nivel, $contenedor, $peso) {
                $c = ['bahia' => $bahia, 'fila' => $fila, 'nivel' => $nivel, 'contenedor_id' => $contenedor, 'peso_t' => $peso];
                if ($e = Reglas::validarCelda($c, $lim)) {
                    throw new \InvalidArgumentException($e[0]);
                }
                $s = Db::conexion()->prepare('SELECT id FROM tbl_2_contenedores WHERE id=?');
                $s->execute([$contenedor]);
                if (!$s->fetch()) {
                    throw new \InvalidArgumentException('Contenedor inexistente.');
                }
                if (Reglas::celdaOcupada($celdas, $bahia, $fila, $nivel)) {
                    throw new \DomainException('La celda ya tiene un contenedor.');
                }
                foreach ($celdas as $x) {
                    if ($x['contenedor_id'] === $contenedor) {
                        throw new \DomainException('El contenedor ya tiene una celda en este plan.');
                    }
                }
                if ($nivel > 1 && !Reglas::celdaOcupada($celdas, $bahia, $fila, $nivel - 1)) {
                    throw new \DomainException('El nivel inferior de esa fila está vacío; el contenedor no tendría apoyo.');
                }
                self::exigirElegible($v, $contenedor, $id);
                $celdas[] = $c;
                if (in_array($bahia, Reglas::bahiasExcedidas($celdas, $lim['peso_max_bahia_t']), true)) {
                    throw new \DomainException('La bahía ' . $bahia . ' superaría el peso máximo de ' . Reglas::numero($lim['peso_max_bahia_t']) . ' t.');
                }
            }
        );
    }

    /** Distribuye un lote en celdas libres y confirma todos sus cambios juntos. */
    public static function asignarVarios(int $id, int $revision, array $contenedores, float $peso): void
    {
        Permisos::exigir('m01', 'editar');
        self::contexto();
        if (!$contenedores || count($contenedores) > 200) {
            throw new \InvalidArgumentException('Seleccione entre 1 y 200 contenedores.');
        }
        $ids = [];
        foreach ($contenedores as $valor) {
            if ((!is_string($valor) && !is_int($valor))
                || filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                throw new \InvalidArgumentException('Seleccione contenedores válidos.');
            }
            $contenedor = (int) $valor;
            if (isset($ids[$contenedor])) {
                throw new \InvalidArgumentException('No repita un contenedor en el lote.');
            }
            $ids[$contenedor] = $contenedor;
        }
        Db::transaccion(function () use ($id, $revision, $ids, $peso): void {
            $plan = self::buscar($id);
            if ($plan['estado'] !== 'Borrador') {
                throw new \DomainException('La asignación múltiple requiere un plan en Borrador.');
            }
            if ((int) $plan['datos']['revision'] !== $revision) {
                throw new \DomainException('El plan cambió en otra sesión. Recargue la página.');
            }
            $lim = self::limites((float) $plan['eslora']);
            if ($errores = Reglas::validarCelda(
                ['bahia' => 1, 'fila' => 1, 'nivel' => 1, 'contenedor_id' => reset($ids), 'peso_t' => $peso],
                $lim
            )) {
                throw new \InvalidArgumentException($errores[0]);
            }
            $celdas = $plan['datos']['celdas'];
            $ocupadas = [];
            $pesosBahia = Reglas::pesosPorBahia($celdas);
            $pesoTotal = Reglas::pesoTotal($celdas);
            $momento = 0.0;
            foreach ($celdas as $celda) {
                $ocupadas[Reglas::clave($celda['bahia'], $celda['fila'], $celda['nivel'])] = true;
                $momento += $celda['peso_t'] * Reglas::brazoFila($celda['fila'], $lim['filas'], $lim['ancho_fila_m']);
            }
            foreach ($ids as $contenedor) {
                $destino = null;
                $mejor = null;
                for ($nivel = 1; $nivel <= $lim['niveles']; $nivel++) {
                    for ($bahia = 1; $bahia <= $lim['bahias']; $bahia++) {
                        $pesoBahia = $pesosBahia[$bahia] ?? 0.0;
                        if ($pesoBahia + $peso > $lim['peso_max_bahia_t'] + 1.0E-9) {
                            continue;
                        }
                        for ($fila = 1; $fila <= $lim['filas']; $fila++) {
                            if (isset($ocupadas[Reglas::clave($bahia, $fila, $nivel)])
                                || ($nivel > 1 && !isset($ocupadas[Reglas::clave($bahia, $fila, $nivel - 1)]))) {
                                continue;
                            }
                            $brazo = Reglas::brazoFila($fila, $lim['filas'], $lim['ancho_fila_m']);
                            $centro = abs(($momento + $peso * $brazo) / ($pesoTotal + $peso));
                            $puntaje = [$nivel, $centro, $pesoBahia, $bahia, $fila];
                            if ($mejor === null || ($puntaje <=> $mejor) < 0) {
                                $mejor = $puntaje;
                                $destino = ['bahia' => $bahia, 'fila' => $fila, 'nivel' => $nivel,
                                    'contenedor_id' => $contenedor, 'peso_t' => $peso];
                            }
                        }
                    }
                }
                if ($destino === null) {
                    throw new \DomainException('No hay celdas libres con soporte y peso admisible para completar el lote.');
                }
                // Reutiliza la validación de elegibilidad, la revisión y la auditoría de la asignación individual.
                self::asignar($id, $revision++, $destino['bahia'], $destino['fila'], $destino['nivel'], $contenedor, $peso);
                $celdas[] = $destino;
                $ocupadas[Reglas::clave($destino['bahia'], $destino['fila'], $destino['nivel'])] = true;
                $pesosBahia[$destino['bahia']] = ($pesosBahia[$destino['bahia']] ?? 0.0) + $peso;
                $momento += $peso * Reglas::brazoFila($destino['fila'], $lim['filas'], $lim['ancho_fila_m']);
                $pesoTotal += $peso;
            }
            if ($motivos = Reglas::motivosNoAprobar($celdas, $lim)) {
                throw new \DomainException('La distribución del lote no cumple la estabilidad: ' . $motivos[0]);
            }
        });
    }

    public static function retirar(int $id, int $revision, int $bahia, int $fila, int $nivel): void
    {
        self::editar(
            $id,
            $revision,
            'retirar_celda_estiba',
            function (array &$celdas) use ($bahia, $fila, $nivel) {
                if (!Reglas::celdaOcupada($celdas, $bahia, $fila, $nivel)) {
                    throw new \DomainException('La celda está vacía.');
                }
                if (Reglas::tieneEncima($celdas, $bahia, $fila, $nivel)) {
                    throw new \DomainException('Retire primero el contenedor que está encima.');
                }
                $celdas = array_values(array_filter($celdas, fn($c) => !($c['bahia'] === $bahia && $c['fila'] === $fila && $c['nivel'] === $nivel)));
            }
        );
    }

    /** Motivos de M01 y de integración con M04 que impiden aprobar. */
    public static function motivosNoAprobar(array $plan): array
    {
        $lim = self::limites((float) $plan['eslora']);
        $celdas = $plan['datos']['celdas'];
        $m = Reglas::motivosNoAprobar($celdas, $lim);
        $v = self::visita((int) $plan['datos']['visita_id']);
        $elegibles = self::elegibles($v);
        $enPlan = array_column($celdas, 'contenedor_id');
        // Una visita que solo descarga también necesita plan: su salida puede estar vacía.
        if (!$elegibles && !$celdas) {
            $m = array_values(array_filter($m, fn($e) => $e !== 'El plan no tiene contenedores asignados.'));
        }
        foreach ($elegibles as $c => $origen) {
            if (!in_array($c, $enPlan, true)) {
                $m[] = $origen === 'carga' ? 'La carga ' . self::numero($c) . ' de la secuencia no tiene celda asignada.' : 'El contenedor en tránsito ' . self::numero($c) . ' del manifiesto no tiene celda asignada.';
            }
        }
        foreach ($enPlan as $c) {
            if (!isset($elegibles[$c])) {
                $m[] = 'El contenedor ' . self::numero($c) . ' ya no es carga ni tránsito de la visita.';
            }
        }
        return $m;
    }

    public static function aprobar(int $id, int $revision): void
    {
        Permisos::exigir('m01', 'editar');
        self::contexto();
        Db::transaccion(function () use ($id, $revision) {
            $antes = self::buscar($id);
            $datos = $antes['datos'];
            if ($antes['estado'] !== 'Borrador') {
                throw new \DomainException('Solo se aprueba un plan en Borrador.');
            }
            if ((int) ($datos['revision'] ?? 0) !== $revision) {
                throw new \DomainException('El plan cambió en otra sesión. Recargue la página.');
            }
            $v = self::visita((int) $datos['visita_id']);
            if (!in_array($v['estado'], self::ESTADOS_VISITA_PLAN, true)) {
                throw new \DomainException('La visita ya no admite aprobar un plan de estiba.');
            }
            foreach ($datos['celdas'] as $c) {
                self::exigirElegible($v, $c['contenedor_id'], $id);
            }
            if ($m = self::motivosNoAprobar($antes)) {
                throw new \DomainException('No se puede aprobar: ' . $m[0]);
            }
            $lim = self::limites((float) $antes['eslora']);
            $datos['estabilidad_aprobada'] = Reglas::estabilidad($datos['celdas'], $lim);
            // Se guarda dentro de la misma transacción y auditoría que la aprobación.
            $datos['configuracion_aprobada'] = [
                'modelo_version' => 1,
                'limites' => $lim,
                'eslora_m' => (float) $antes['eslora'],
                'versiones' => self::versionesConfiguracion(),
            ];
            $datos['aprobado_por'] = (int) Auth::usuario()['id'];
            $datos['aprobado_en'] = self::ahora();
            $datos['revision'] = $revision + 1;
            Db::conexion()->prepare("UPDATE tbl_2_m1_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m01' AND nombre='Aprobado'),datos_json=? WHERE id=?")->execute([self::json($datos), $id]);
            Auditoria::registrar('aprobar_plan_estiba', 'tbl_2_m1_base', $id, $antes, self::buscar($id));
        });
    }

    /** Cierre manual antes de operar: descarta un borrador o libera un plan aprobado para rehacerlo. */
    public static function cerrar(int $id, string $motivo): void
    {
        Permisos::exigir('m01', 'editar');
        self::contexto();
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 500) {
            throw new \InvalidArgumentException('Indique un motivo de cierre de 5 a 500 caracteres.');
        }
        Db::transaccion(function () use ($id, $motivo) {
            $antes = self::buscar($id);
            $v = self::visita((int) $antes['datos']['visita_id']);
            if (!in_array($v['estado'], self::ESTADOS_VISITA_PLAN, true)) {
                throw new \DomainException('No se puede cerrar manualmente el plan con la visita ' . $v['estado'] . '. Mientras esté Operando, el plan se conserva hasta el zarpe.');
            }
            self::cerrarInterno($antes, $motivo);
        });
    }

    private static function cerrarInterno(array $antes, string $motivo): void
    {
        if ($antes['estado'] === 'Cerrado') {
            throw new \DomainException('El plan ya está cerrado.');
        }
        $datos = $antes['datos'];
        $datos['cerrado_por'] = Auth::usuario()['id'] ?? null;
        $datos['cerrado_en'] = self::ahora();
        $datos['motivo_cierre'] = $motivo;
        $datos['estado_al_cerrar'] = $antes['estado'];
        Db::conexion()->prepare("UPDATE tbl_2_m1_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m01' AND nombre='Cerrado'),datos_json=? WHERE id=?")->execute([self::json($datos), $antes['id']]);
        Auditoria::registrar('cerrar_plan_estiba', 'tbl_2_m1_base', (int) $antes['id'], $antes, self::buscar((int) $antes['id']));
    }

    // ---- Integración con M04. Se llaman dentro de la transacción del servicio M04, que ya exigió sus permisos. ----
    /** Bloquea cambios de manifiesto o secuencia que contradigan un plan aprobado o un borrador con celdas. */
    public static function exigirCambioCompatible(int $visita, int $contenedor, string $cambio): void
    {
        $plan = self::planActivoDeVisita($visita);
        if (!$plan) {
            return;
        }
        $enPlan = in_array($contenedor, array_column($plan['datos']['celdas'], 'contenedor_id'), true);
        if ($plan['estado'] === 'Aprobado' && (in_array($cambio, ['agregar_carga', 'agregar_manifiesto', 'retirar_descarga'], true) || $enPlan && in_array($cambio, ['retirar_carga', 'agregar_descarga', 'retirar_manifiesto'], true))) {
            throw new \DomainException('El plan de estiba aprobado ' . $plan['codigo'] . ' debe rehacerse para cambiar la carga de salida. Ciérrelo en M01 antes de cambiar la secuencia o el manifiesto.');
        }
        if ($plan['estado'] === 'Borrador' && $enPlan && in_array($cambio, ['retirar_carga', 'agregar_descarga', 'retirar_manifiesto'], true)) {
            throw new \DomainException('El contenedor tiene una celda en el plan de estiba ' . $plan['codigo'] . '. Retírelo primero del plan.');
        }
    }

    public static function exigirListoParaOperar(int $visita): void
    {
        $plan = self::planActivoDeVisita($visita);
        if ($plan === null) {
            throw new \DomainException('La visita exige un plan de estiba aprobado en M01 antes de operar.');
        }
        if ($plan['estado'] !== 'Aprobado') {
            throw new \DomainException('El plan de estiba ' . $plan['codigo'] . ' sigue en Borrador. Apruébelo en M01 antes de operar.');
        }
        $motivos = self::motivosNoAprobar($plan);
        if ($motivos) {
            throw new \DomainException('El plan de estiba aprobado ya no coincide con la visita: ' . $motivos[0]);
        }
    }

    /** Al zarpar o cancelar la visita, el plan activo queda cerrado en la misma transacción. */
    public static function cerrarPorVisita(int $visita, string $estadoVisita): void
    {
        $plan = self::planActivoDeVisita($visita);
        if (!$plan) {
            return;
        }
        self::cerrarInterno(
            $plan,
            $estadoVisita === 'Zarpó' ? 'Cierre automático por zarpe de la visita.' : 'Cierre automático por cancelación de la visita.'
        );
    }

    // ---- Lectura para vistas, API 3D y reportes ----
    private static function versionesConfiguracion(): array
    {
        return array_map(
            'intval',
            Db::conexion()->query("SELECT parametro,version FROM tbl_2_m1_config WHERE parametro <> 'exigir_plan_para_operar'")->fetchAll(\PDO::FETCH_KEY_PAIR)
        );
    }

    /** Una única referencia de cálculo para pantalla, geometría 3D y PDF. Nunca escribe históricos. */
    public static function evaluacion(array $plan): array
    {
        Permisos::exigir('m01', 'ver');
        $d = $plan['datos'];
        $lim = self::limites((float) $plan['eslora']);
        $actual = Reglas::estabilidad($d['celdas'], $lim);
        $guardado = $d['estabilidad_aprobada'] ?? null;
        $aprobado = $plan['estado'] === 'Aprobado' || ($d['estado_al_cerrar'] ?? null) === 'Aprobado' || isset($d['aprobado_en']);
        $hayResultado = $aprobado && is_array($guardado) && !array_diff_key($actual, $guardado);
        $config = $d['configuracion_aprobada'] ?? [];
        $historico = $config['limites'] ?? [];
        $completo = $hayResultado && is_array($historico) && !array_diff_key($lim, $historico) && isset($config['eslora_m'], $config['versiones']) && is_array($config['versiones']);
        $cambio = null;
        $referencia = $lim;
        $eslora = (float) $plan['eslora'];
        if ($hayResultado) {
            if ($completo) {
                $referencia = $historico;
                $eslora = (float) $config['eslora_m'];
                // Los planes anteriores pueden conservar la política retirada en su aprobación.
                $excluir = ['exigir_plan_para_operar' => true];
                $cambio = $lim != array_diff_key($historico, $excluir) || self::versionesConfiguracion() != array_diff_key($config['versiones'], $excluir) || $eslora != (float) $plan['eslora'];
                $etiqueta = 'Aprobación conservada';
                $aviso = 'Se muestran el resultado y la geometría guardados al aprobar el plan.';
                if ($cambio) {
                    $aviso .= ' La configuración o el buque cambiaron después; el recálculo actual se muestra por separado y no sustituye la aprobación.';
                }
            } else {
                // Estos dos límites sí forman parte del resultado antiguo. No se infiere el resto.
                $referencia['desvio_max_centro_m'] = $guardado['desvio_max_m'];
                $referencia['peso_max_bahia_t'] = $guardado['peso_max_bahia_t'];
                $etiqueta = 'Aprobación sin configuración histórica';
                $aviso = 'Se conserva el resultado de aprobación, pero este plan no conserva la configuración completa usada entonces. La geometría 3D usa las dimensiones actuales; no representa una reconstrucción histórica.';
            }
            $origen = 'aprobacion';
        } elseif ($aprobado) {
            $origen = 'actual_sin_historico';
            $etiqueta = 'Recálculo actual sin histórico';
            $aviso = 'Este plan no conserva el resultado de estabilidad de su aprobación. Se muestra un recálculo con la configuración actual, sin atribuirlo a la aprobación histórica.';
        } else {
            $origen = 'actual';
            $etiqueta = 'Configuración actual';
            $cambio = false;
            $aviso = 'Cálculo con la configuración actual de un plan sin aprobación conservada.';
        }
        return [
            'estabilidad' => $hayResultado ? $guardado : $actual,
            'limites' => $referencia,
            'eslora_m' => $eslora,
            'referencia' => [
                'origen' => $origen,
                'etiqueta' => $etiqueta,
                'configuracion_historica_completa' => $completo,
                'configuracion_cambio' => $cambio,
            ],
            'aviso' => $aviso,
            'comparar' => $hayResultado && (!$completo || $cambio || $actual != $guardado),
            'actual' => [
                'estabilidad' => $actual,
                'limites' => $lim,
                'eslora_m' => (float) $plan['eslora'],
                'motivos' => Reglas::motivosNoAprobar($d['celdas'], $lim),
            ],
        ];
    }

    private static function numero(int $contenedor): string
    {
        $s = Db::conexion()->prepare('SELECT numero FROM tbl_2_contenedores WHERE id=?');
        $s->execute([$contenedor]);
        return (string) ($s->fetchColumn() ?: '#' . $contenedor);
    }

    /** Celdas con número, tipo y origen del contenedor, ordenadas por bahía, fila y nivel. */
    public static function celdasDescritas(array $plan): array
    {
        $celdas = $plan['datos']['celdas'];
        if (!$celdas) {
            return [];
        }
        $ids = array_column($celdas, 'contenedor_id');
        $s = Db::conexion()->prepare('SELECT id,numero,tamano,es_reefer,es_hazmat,vacio FROM tbl_2_contenedores WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $s->execute($ids);
        $info = [];
        foreach ($s as $f) {
            $info[(int) $f['id']] = $f;
        }
        $origen = [];
        try {
            $origen = self::elegibles(self::visita((int) $plan['datos']['visita_id']));
        } catch (\InvalidArgumentException) {
        }
        $r = array_map(
            function ($c) use ($info, $origen) {
                $i = $info[$c['contenedor_id']] ?? null;
                return $c + [
                    'numero' => $i['numero'] ?? '#' . $c['contenedor_id'],
                    'tamano' => isset($i['tamano']) ? (int) $i['tamano'] : null,
                    'tipo' => !$i ? 'normal' : ($i['es_hazmat'] ? 'hazmat' : ($i['es_reefer'] ? 'reefer' : ($i['vacio'] ? 'vacio' : 'normal'))),
                    'origen' => $origen[$c['contenedor_id']] ?? 'fuera_de_visita',
                ];
            },
            $celdas
        );
        usort($r, fn($a, $b) => [$a['bahia'], $a['fila'], $a['nivel']] <=> [$b['bahia'], $b['fila'], $b['nivel']]);
        return $r;
    }

    /** Contenedores elegibles todavía sin celda, para el formulario. */
    public static function pendientesDeEstiba(array $plan): array
    {
        Permisos::exigir('m01', 'ver');
        try {
            $v = self::visita((int) $plan['datos']['visita_id']);
        } catch (\InvalidArgumentException) {
            return [];
        }
        $elegibles = self::elegibles($v);
        foreach ($plan['datos']['celdas'] as $c) {
            unset($elegibles[$c['contenedor_id']]);
        }
        if (!$elegibles) {
            return [];
        }
        $s = Db::conexion()->prepare('SELECT id,numero,tamano FROM tbl_2_contenedores WHERE id IN (' . implode(',', array_fill(0, count($elegibles), '?')) . ') ORDER BY numero');
        $s->execute(array_keys($elegibles));
        return array_map(fn($f) => $f + ['origen' => $elegibles[(int) $f['id']]], $s->fetchAll());
    }

    public static function visitaDe(array $plan): array
    {
        Permisos::exigir('m01', 'ver');
        $v = self::visita((int) $plan['datos']['visita_id']);
        return ['id' => (int) $v['id'], 'codigo' => $v['codigo'], 'estado' => $v['estado'], 'buque' => $v['buque']];
    }

    /** Respuesta de GET /api/3d/buque/{planId}: solo geometría, contenedores y estabilidad, sin datos personales. */
    public static function datos3d(int $id): array
    {
        $plan = self::obtener($id);
        $evaluacion = self::evaluacion($plan);
        $lim = $evaluacion['limites'];
        $v = self::visitaDe($plan);
        $dim = fn($l) => ['bahias' => $l['bahias'], 'filas' => $l['filas'], 'niveles' => $l['niveles'], 'ancho_fila_m' => $l['ancho_fila_m']];
        return [
            'plan' => [
                'id' => (int) $plan['id'],
                'codigo' => $plan['codigo'],
                'estado' => $plan['estado'],
                'revision' => (int) ($plan['datos']['revision'] ?? 0),
            ],
            'visita' => ['id' => $v['id'], 'codigo' => $v['codigo'], 'estado' => $v['estado']],
            'buque' => ['nombre' => $plan['buque'], 'eslora_m' => $evaluacion['eslora_m']],
            'dimensiones' => $dim($lim),
            'celdas' => array_map(
                fn($c) => [
                    'bahia' => $c['bahia'],
                    'fila' => $c['fila'],
                    'nivel' => $c['nivel'],
                    'contenedor_id' => $c['contenedor_id'],
                    'numero' => $c['numero'],
                    'peso_t' => $c['peso_t'],
                    'tipo' => $c['tipo'],
                    'origen' => $c['origen'],
                ],
                self::celdasDescritas($plan)
            ),
            'estabilidad' => $evaluacion['estabilidad'],
            'aviso' => $evaluacion['aviso'],
            'referencia' => $evaluacion['referencia'],
            'comparacion_actual' => [
                'estabilidad' => $evaluacion['actual']['estabilidad'],
                'dimensiones' => $dim($evaluacion['actual']['limites']),
                'eslora_m' => $evaluacion['actual']['eslora_m'],
                'motivos' => $evaluacion['actual']['motivos'],
            ],
        ];
    }

    /** Filas para el reporte 1 de M17 (permiso m01.ver exigido por M17). */
    public static function filasReporte(?int $limite, ?array $ids = null): array
    {
        Permisos::exigir('m01', 'ver');
        if ($ids === null) {
            $s = Db::conexion()->prepare('SELECT id FROM tbl_2_m1_base ORDER BY id DESC' . ($limite === null ? '' : ' LIMIT ?'));
            if ($limite !== null) {
                $s->bindValue(1, $limite, \PDO::PARAM_INT);
            }
            $s->execute();
            $ids = $s->fetchAll(\PDO::FETCH_COLUMN);
        }
        $r = [];
        foreach ($ids as $id) {
            $plan = self::buscar((int) $id);
            $evaluacion = self::evaluacion($plan);
            try {
                $v = self::visita((int) $plan['datos']['visita_id']);
                $manifiesto = $v['datos']['manifiesto'] ?? null;
                $codigo = $v['codigo'];
            } catch (\InvalidArgumentException) {
                $manifiesto = null;
                $codigo = '—';
            }
            $r[] = [
                'plan' => $plan,
                'visita' => $codigo,
                'manifiesto' => $manifiesto,
                'celdas' => self::celdasDescritas($plan),
                'estabilidad' => $evaluacion['estabilidad'],
                'evaluacion' => $evaluacion,
            ];
        }
        return $r;
    }
}
