<?php

namespace App\Modulos\M03Maquinas;

use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Contexto;
use App\Nucleo\Db;
use App\Nucleo\ErrorHttp;
use App\Nucleo\Permisos;
use App\Nucleo\RutaNoEncontrada;

/**
 * Datos del gemelo 3D de maquinaria. Las posiciones y estados salen de tbl_2_m3_base; los eventos para animar,
 * de las maniobras confirmadas en tbl_2_movimientos. La animación es solo visual y no escribe en la base.
 */
class Gemelo
{
    /** Escenario fijo: 4 STS sobre el muelle, 10 RTG sobre los bloques y 12 AGV en la zona de intercambio. */
    public const ESCENARIO = [
        ['STS', 1, -120, -46],
        ['STS', 2, -40, -46],
        ['STS', 3, 40, -46],
        ['STS', 4, 120, -46],
        ['RTG', 1, -127, 28],
        ['RTG', 2, -47, 28],
        ['RTG', 3, 33, 28],
        ['RTG', 4, 113, 28],
        ['RTG', 5, -127, 98],
        ['RTG', 6, -47, 98],
        ['RTG', 7, 33, 98],
        ['RTG', 8, 113, 98],
        ['RTG', 9, -87, 28],
        ['RTG', 10, 73, 98],
        ['AGV', 1, -150, -24],
        ['AGV', 2, -125, -24],
        ['AGV', 3, -100, -24],
        ['AGV', 4, -75, -24],
        ['AGV', 5, -50, -24],
        ['AGV', 6, -25, -24],
        ['AGV', 7, 0, -24],
        ['AGV', 8, 25, -24],
        ['AGV', 9, 50, -24],
        ['AGV', 10, 75, -24],
        ['AGV', 11, 100, -24],
        ['AGV', 12, 125, -24],
    ];

    private static function codigoPosicion(array $d): ?array
    {
        if (!isset($d['bloque'], $d['fila'], $d['columna'], $d['altura'])) {
            return null;
        }
        return [
            'codigo' => sprintf('%s-%02d-%02d-%d', $d['bloque'], $d['fila'], $d['columna'], $d['altura']),
            'bloque' => $d['bloque'],
            'fila' => (int) $d['fila'],
            'columna' => (int) $d['columna'],
            'altura' => (int) $d['altura'],
        ];
    }

    /** Respuesta de GET /api/3d/maquinas. */
    public static function datos(int $eventos = 20): array
    {
        Permisos::exigir('m03', 'ver');
        $p = Db::conexion();
        $maquinas = array_map(
            function ($f) {
                $d = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
                return [
                    'id' => (int) $f['id'],
                    'codigo' => $f['codigo'],
                    'tipo' => $d['tipo'],
                    'numero' => (int) $d['numero'],
                    'estado' => $f['estado'],
                    'posicion' => ['x' => (float) $d['posicion']['x'], 'z' => (float) $d['posicion']['z']],
                    'en_mantenimiento' => $f['estado'] === 'En mantenimiento',
                    'movil' => $f['estado'] === 'Operativa',
                ];
            },
            $p->query("SELECT b.id,b.codigo,b.datos_json,e.nombre AS estado FROM tbl_2_m3_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m03' ORDER BY b.codigo")->fetchAll()
        );
        $s = $p->prepare("SELECT m.id,m.contenedor_id,m.tipo_evento,m.detalle_json,m.created_at,c.numero FROM tbl_2_movimientos m JOIN tbl_2_contenedores c ON c.id=m.contenedor_id WHERE m.modulo='m04' AND m.tipo_evento IN ('buque_carga','buque_descarga') AND CAST(json_extract(m.detalle_json,'\$.presencia_version') AS INTEGER)=1 AND json_extract(m.detalle_json,'\$.maquina_id') IS NOT NULL ORDER BY m.id DESC LIMIT ?");
        $s->bindValue(1, $eventos, \PDO::PARAM_INT);
        $s->execute();
        $siguiente = $p->prepare("SELECT detalle_json FROM tbl_2_movimientos WHERE contenedor_id=? AND modulo='m02' AND tipo_evento='patio_asignado' AND id>? ORDER BY id LIMIT 1");
        $anterior = $p->prepare("SELECT detalle_json FROM tbl_2_movimientos WHERE contenedor_id=? AND modulo='m02' AND tipo_evento='patio_liberado' AND id<? ORDER BY id DESC LIMIT 1");
        $lista = [];
        foreach ($s->fetchAll() as $f) {
            $d = json_decode($f['detalle_json'], true, 512, JSON_THROW_ON_ERROR);
            $descarga = $f['tipo_evento'] === 'buque_descarga';
            $q = $descarga ? $siguiente : $anterior;
            $q->execute([(int) $f['contenedor_id'], (int) $f['id']]);
            $j = $q->fetchColumn();
            $lista[] = [
                'id' => (int) $f['id'],
                'tipo' => $descarga ? 'descarga' : 'carga',
                'maquina_id' => (int) $d['maquina_id'],
                'contenedor' => $f['numero'],
                'fecha_utc' => $f['created_at'],
                'patio' => $j ? self::codigoPosicion(json_decode($j, true, 512, JSON_THROW_ON_ERROR)) : null,
            ];
        }
        return [
            'maquinas' => $maquinas,
            'eventos' => array_reverse($lista),
            'aviso' => 'Posiciones y estados: datos de M03. Animaciones: simulación visual de las últimas maniobras confirmadas; no se guardan.',
        ];
    }

    /** Crea las máquinas del escenario fijo que falten; nunca modifica las existentes. Solo Administración. */
    public static function cargarEscenario(): int
    {
        Permisos::exigir('m03', 'crear');
        if (!Permisos::puede('admin', 'ver')) {
            throw new ErrorHttp(403);
        }
        $s = Db::conexion()->prepare("SELECT 1 FROM tbl_2_m3_base WHERE json_extract(datos_json,'\$.tipo')=? AND CAST(json_extract(datos_json,'\$.numero') AS INTEGER)=?");
        $c = Db::conexion()->prepare("SELECT count(*) FROM tbl_2_m3_base WHERE json_extract(datos_json,'\$.tipo')=?");
        return Db::transaccion(function () use ($s, $c): int {
            $n = 0;
            foreach (self::ESCENARIO as [$tipo, $numero, $x, $z]) {
                $s->execute([$tipo, $numero]);
                if ($s->fetchColumn()) {
                    continue;
                }
                // Si el parque ya está completo con otros números, se conserva lo existente.
                $c->execute([$tipo]);
                if ((int) $c->fetchColumn() >= Modelo::LIMITES[$tipo]) {
                    continue;
                }
                Modelo::crear($tipo, $numero, $x, $z);
                $n++;
            }
            return $n;
        });
    }
}

class Modelo
{
    public const LIMITES = ['STS' => 4, 'RTG' => 10, 'AGV' => 12];

    private static function fila(array $f): array
    {
        $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($f['datos_json']);
        return $f;
    }

    private static function buscar(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT b.*,e.nombre AS estado FROM tbl_2_m3_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m03' WHERE b.id=?");
        $s->execute([$id]);
        return ($f = $s->fetch()) ? self::fila($f) : throw new RutaNoEncontrada('Máquina inexistente.');
    }

    public static function obtener(int $id): array
    {
        Permisos::exigir('m03', 'ver');
        return self::buscar($id);
    }

    private static function contexto(): void
    {
        if (Contexto::modulo() !== 'm03') {
            throw new \LogicException('Contexto de maquinaria incorrecto.');
        }
    }

    private static function coordenada(mixed $v): float
    {
        if (!is_scalar($v) || !is_numeric($v) || !is_finite((float) $v) || abs((float) $v) > 1000) {
            throw new \InvalidArgumentException('La posición debe estar entre -1000 y 1000.');
        }
        return round((float) $v, 2);
    }

    private static function horas(mixed $v): float
    {
        if (!is_scalar($v) || !is_numeric($v) || !is_finite((float) $v) || (float) $v < 0 || (float) $v > 1000000) {
            throw new \InvalidArgumentException('Las horas de uso deben ser un número válido.');
        }
        return round((float) $v, 2);
    }

    public static function crear(string $tipo, int $numero, mixed $x, mixed $z): int
    {
        Permisos::exigir('m03', 'crear');
        self::contexto();
        $tipo = strtoupper(trim($tipo));
        if (!isset(self::LIMITES[$tipo]) || $numero < 1 || $numero > 999) {
            throw new \InvalidArgumentException('Seleccione tipo y número de máquina válidos.');
        }
        $x = self::coordenada($x);
        $z = self::coordenada($z);
        return Db::transaccion(function () use ($tipo, $numero, $x, $z): int {
            $p = Db::conexion();
            $s = $p->prepare("SELECT count(*) FROM tbl_2_m3_base WHERE json_extract(datos_json,'\$.tipo')=?");
            $s->execute([$tipo]);
            if ((int) $s->fetchColumn() >= self::LIMITES[$tipo]) {
                throw new \DomainException('Se alcanzó el máximo de máquinas ' . $tipo . '.');
            }
            $s = $p->prepare("SELECT 1 FROM tbl_2_m3_base WHERE json_extract(datos_json,'\$.tipo')=? AND CAST(json_extract(datos_json,'\$.numero') AS INTEGER)=?");
            $s->execute([$tipo, $numero]);
            if ($s->fetchColumn()) {
                throw new \DomainException('El número ya existe para ese tipo.');
            }
            $datos = ['tipo' => $tipo, 'numero' => $numero, 'horas_uso' => 0, 'posicion' => ['x' => $x, 'z' => $z]];
            $p->prepare("INSERT INTO tbl_2_m3_base(codigo,descripcion,estatus_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m03' AND nombre='Operativa'),?)")->execute([
                $tipo . '-' . sprintf('%02d', $numero),
                'Máquina ' . $tipo . ' #' . $numero,
                json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
            $id = (int) $p->lastInsertId();
            $p->prepare('INSERT INTO rel_2_m3_entidad(m3_id,usuario_id) VALUES(?,?)')->execute([$id, Auth::usuario()['id']]);
            Auditoria::registrar('crear_maquina', 'tbl_2_m3_base', $id, null, self::buscar($id));
            return $id;
        });
    }

    public static function actualizar(int $id, mixed $horas, mixed $x, mixed $z): void
    {
        Permisos::exigir('m03', 'editar');
        self::contexto();
        $horas = self::horas($horas);
        $x = self::coordenada($x);
        $z = self::coordenada($z);
        Db::transaccion(function () use ($id, $horas, $x, $z): void {
            $antes = self::buscar($id);
            if ($antes['estado'] === 'En mantenimiento') {
                throw new \DomainException('No se cambian las horas o la posición durante mantenimiento.');
            }
            if ($horas < (float) $antes['datos']['horas_uso']) {
                throw new \DomainException('Las horas acumuladas no pueden disminuir.');
            }
            $datos = $antes['datos'];
            $datos['horas_uso'] = $horas;
            $datos['posicion'] = ['x' => $x, 'z' => $z];
            Db::conexion()->prepare('UPDATE tbl_2_m3_base SET datos_json=? WHERE id=?')->execute([json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            Auditoria::registrar('actualizar_maquina', 'tbl_2_m3_base', $id, $antes, self::buscar($id));
        });
    }

    public static function disponibilidad(int $id, string $estado): void
    {
        Permisos::exigir('m03', 'editar');
        self::contexto();
        if (!in_array($estado, ['Operativa', 'Fuera de servicio'], true)) {
            throw new \InvalidArgumentException('Estado de máquina inválido.');
        }
        Db::transaccion(function () use ($id, $estado): void {
            $antes = self::buscar($id);
            if ($antes['estado'] === 'En mantenimiento') {
                throw new \DomainException('La máquina tiene una orden de mantenimiento activa.');
            }
            if ($antes['estado'] === $estado) {
                throw new \DomainException('La máquina ya está en ese estado.');
            }
            Db::conexion()->prepare("UPDATE tbl_2_m3_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m03' AND nombre=?) WHERE id=?")->execute([$estado, $id]);
            Auditoria::registrar('cambiar_disponibilidad_maquina', 'tbl_2_m3_base', $id, $antes, self::buscar($id));
        });
    }

    /** Cambio reservado al servicio M11, dentro de su transacción. */
    public static function estadoPorMantenimiento(int $id, string $estado): void
    {
        if (Contexto::modulo() !== 'm11' || !in_array($estado, ['En mantenimiento', 'Operativa'], true)) {
            throw new \LogicException('Cambio de mantenimiento inválido.');
        }
        $antes = self::buscar($id);
        if ($estado === 'En mantenimiento' && !in_array($antes['estado'], ['Operativa', 'Fuera de servicio'], true)) {
            throw new \DomainException('La máquina ya está en mantenimiento.');
        }
        if ($estado === 'Operativa' && $antes['estado'] !== 'En mantenimiento') {
            throw new \DomainException('La máquina no está en mantenimiento.');
        }
        Db::conexion()->prepare("UPDATE tbl_2_m3_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m03' AND nombre=?) WHERE id=?")->execute([$estado, $id]);
        Auditoria::registrar('estado_maquina_mantenimiento', 'tbl_2_m3_base', $id, $antes, self::buscar($id));
    }

    public static function listar(int $pagina = 1): array
    {
        Permisos::exigir('m03', 'ver');
        $s = Db::conexion()->prepare('SELECT id FROM tbl_2_m3_base ORDER BY id DESC LIMIT 21 OFFSET ?');
        $s->bindValue(1, (max(1, $pagina) - 1) * 20, \PDO::PARAM_INT);
        $s->execute();
        return array_map(fn($id) => self::buscar((int) $id), $s->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function todas(): array
    {
        Permisos::exigir('m11', 'ver');
        $s = Db::conexion()->query('SELECT id FROM tbl_2_m3_base ORDER BY codigo');
        return array_map(fn($id) => self::buscar((int) $id), $s->fetchAll(\PDO::FETCH_COLUMN));
    }
}
