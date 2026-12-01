<?php

namespace App\Modulos\M02Patio;

use App\Modulos\M05Gate\Modelo as Gate;
use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Contexto;
use App\Nucleo\Db;
use App\Nucleo\Movimientos;
use App\Nucleo\Permisos;
use App\Nucleo\RutaNoEncontrada;
use App\Nucleo\Validador;

class Reglas
{
    public static function validarCoordenadas(array $d): array
    {
        return Validador::validar(
            $d,
            [
                'bloque' => 'requerido|en:A,B,C,D,E,F,G,H',
                'fila' => 'requerido|entero|min:1|max:20',
                'columna' => 'requerido|entero|min:1|max:10',
                'altura' => 'requerido|entero|min:1|max:5',
            ]
        );
    }

    public static function codigo(array $d): string
    {
        if (self::validarCoordenadas($d)) {
            throw new \InvalidArgumentException('Coordenadas de patio inválidas.');
        }
        return sprintf('%s-%02d-%02d-%d', $d['bloque'], $d['fila'], $d['columna'], $d['altura']);
    }

    public static function puedeApilar(int $altura, int $maxima, bool $soporte): bool
    {
        return $altura >= 1 && $altura <= $maxima && ($altura === 1 || $soporte);
    }
}

class Modelo
{
    private static function fila(array $f): array
    {
        $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($f['datos_json']);
        return $f;
    }

    private static function buscar(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT p.*,e.nombre AS estado,c.numero,c.tipo,c.es_reefer,c.es_hazmat,c.vacio FROM tbl_2_m2_base p JOIN tbl_2_estatus e ON e.id=p.estatus_id AND e.modulo='m02' LEFT JOIN tbl_2_contenedores c ON c.id=p.contenedor_id WHERE p.id=?");
        $s->execute([$id]);
        return ($f = $s->fetch()) ? self::fila($f) : throw new RutaNoEncontrada('Posición de patio inexistente.');
    }

    public static function obtener(int $id): array
    {
        Permisos::exigir('m02', 'ver');
        return self::buscar($id);
    }

    public static function destinoId(array $coords): int
    {
        Permisos::exigir('m02', 'ver');
        $s = Db::conexion()->prepare('SELECT id FROM tbl_2_m2_base WHERE codigo=?');
        $s->execute([Reglas::codigo($coords)]);
        $id = $s->fetchColumn();
        return $id === false ? throw new RutaNoEncontrada('Posición inexistente.') : (int) $id;
    }

    public static function contenedorUbicado(int $id): bool
    {
        $s = Db::conexion()->prepare('SELECT id FROM tbl_2_m2_base WHERE contenedor_id=?');
        $s->execute([$id]);
        return $s->fetch() !== false;
    }

    /** Datos mínimos de posición para reglas de otros módulos, sin exponer el expediente de patio. */
    public static function ubicacionDe(int $contenedor): ?array
    {
        $s = Db::conexion()->prepare('SELECT id,datos_json FROM tbl_2_m2_base WHERE contenedor_id=?');
        $s->execute([$contenedor]);
        $f = $s->fetch();
        return $f ? ['id' => (int) $f['id']] + json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR) : null;
    }

    public static function adyacentes(int $posicion): array
    {
        $s = Db::conexion()->prepare('SELECT datos_json FROM tbl_2_m2_base WHERE id=?');
        $s->execute([$posicion]);
        $json = $s->fetchColumn();
        if ($json === false) {
            throw new RutaNoEncontrada('Posición inexistente.');
        }
        $d = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $s = Db::conexion()->prepare("SELECT contenedor_id FROM tbl_2_m2_base WHERE contenedor_id IS NOT NULL AND json_extract(datos_json,'\$.bloque')=? AND json_extract(datos_json,'\$.fila')=CAST(? AS INTEGER) AND abs(CAST(json_extract(datos_json,'\$.columna') AS INTEGER)-CAST(? AS INTEGER))=1");
        $s->execute([$d['bloque'], $d['fila'], $d['columna']]);
        return array_map('intval', $s->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function datosPosicion(int $posicion): array
    {
        $s = Db::conexion()->prepare('SELECT datos_json FROM tbl_2_m2_base WHERE id=?');
        $s->execute([$posicion]);
        $json = $s->fetchColumn();
        if ($json === false) {
            throw new RutaNoEncontrada('Posición inexistente.');
        }
        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    public static function alturaMaxima(): int
    {
        $s = Db::conexion()->prepare('SELECT valor FROM tbl_2_m2_config WHERE parametro=?');
        $s->execute(['altura_maxima']);
        $valor = $s->fetchColumn();
        if (filter_var($valor, FILTER_VALIDATE_INT) === false || (int) $valor < 1 || (int) $valor > 5) {
            throw new \RuntimeException('Altura máxima de patio inválida.');
        }
        return (int) $valor;
    }

    private static function hayEncima(array $f): bool
    {
        $d = $f['datos'];
        $s = Db::conexion()->prepare("SELECT id FROM tbl_2_m2_base WHERE json_extract(datos_json,'\$.bloque')=? AND json_extract(datos_json,'\$.fila')=CAST(? AS INTEGER) AND json_extract(datos_json,'\$.columna')=CAST(? AS INTEGER) AND json_extract(datos_json,'\$.altura')>CAST(? AS INTEGER) AND contenedor_id IS NOT NULL LIMIT 1");
        $s->execute([$d['bloque'], $d['fila'], $d['columna'], $d['altura']]);
        return $s->fetch() !== false;
    }

    private static function exigirRetirable(array $f): int
    {
        if ($f['estado'] !== 'Ocupada' || $f['contenedor_id'] === null) {
            throw new \DomainException('La posición no tiene un contenedor para retirar.');
        }
        if (self::hayEncima($f)) {
            throw new \DomainException('No puede retirar el contenedor: tiene otro encima.');
        }
        return (int) $f['contenedor_id'];
    }

    private static function exigirDestino(array $f): void
    {
        if ($f['estado'] !== 'Libre' || $f['contenedor_id'] !== null) {
            throw new \DomainException('La posición de destino no está libre.');
        }
        $d = $f['datos'];
        $soporte = true;
        if ((int) $d['altura'] > 1) {
            $s = Db::conexion()->prepare("SELECT p.contenedor_id FROM tbl_2_m2_base p JOIN tbl_2_estatus e ON e.id=p.estatus_id AND e.modulo='m02' AND e.nombre='Ocupada' WHERE json_extract(p.datos_json,'\$.bloque')=? AND json_extract(p.datos_json,'\$.fila')=CAST(? AS INTEGER) AND json_extract(p.datos_json,'\$.columna')=CAST(? AS INTEGER) AND json_extract(p.datos_json,'\$.altura')=CAST(? AS INTEGER)");
            $s->execute([$d['bloque'], $d['fila'], $d['columna'], (int) $d['altura'] - 1]);
            $soporte = (bool) $s->fetchColumn();
        }
        if (!Reglas::puedeApilar((int) $d['altura'], self::alturaMaxima(), $soporte)) {
            throw new \DomainException('La altura excede el límite o no tiene un contenedor de soporte.');
        }
    }

    private static function actualizar(int $id, ?int $contenedor, string $estado): void
    {
        Db::conexion()->prepare('UPDATE tbl_2_m2_base SET contenedor_id=?,estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo=? AND nombre=?) WHERE id=?')->execute([$contenedor, 'm02', $estado, $id]);
    }

    private static function contexto(): void
    {
        if (Contexto::modulo() !== 'm02') {
            throw new \LogicException('Contexto de patio incorrecto.');
        }
    }

    private static function responsable(int $id): void
    {
        Db::conexion()->prepare('INSERT OR IGNORE INTO rel_2_m2_entidad(m2_id,usuario_id) VALUES (?,?)')->execute([$id, Auth::usuario()['id']]);
    }

    public static function asignar(int $id, int $contenedor): void
    {
        Permisos::exigir('m02', 'crear');
        self::contexto();
        Db::transaccion(function () use ($id, $contenedor) {
            $antes = self::buscar($id);
            self::exigirDestino($antes);
            if (!Gate::estaDentro($contenedor)) {
                throw new \DomainException('El contenedor no tiene un ingreso terrestre o marítimo activo.');
            }
            if (self::contenedorUbicado($contenedor)) {
                throw new \DomainException('El contenedor ya ocupa otra posición. Use Mover.');
            }
            \App\Modulos\M07Hazmat\Modelo::validarPosicion($contenedor, $id);
            self::actualizar($id, $contenedor, 'Ocupada');
            self::responsable($id);
            Movimientos::registrar($contenedor, 'patio_asignado', ['posicion_id' => $id] + $antes['datos']);
            Auditoria::registrar('asignar_patio', 'tbl_2_m2_base', $id, $antes, self::buscar($id));
        });
    }

    /** Asigna hasta 200 contenedores a posiciones compatibles en una única transacción. */
    public static function asignarVarios(array $contenedores, string $bloque): array
    {
        Permisos::exigir('m02', 'crear');
        self::contexto();
        if (!preg_match('/^[A-H]$/D', $bloque) || !$contenedores || count($contenedores) > 200) {
            throw new \InvalidArgumentException('Seleccione un bloque y entre 1 y 200 contenedores.');
        }
        $ids = [];
        foreach ($contenedores as $valor) {
            if ((!is_int($valor) && !is_string($valor))
                || filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                throw new \InvalidArgumentException('Seleccione contenedores válidos.');
            }
            $id = (int) $valor;
            if (isset($ids[$id])) {
                throw new \InvalidArgumentException('No repita un contenedor en el lote.');
            }
            $ids[$id] = $id;
        }
        return Db::transaccion(function () use ($ids, $bloque): array {
            $consulta = Db::conexion()->prepare(
                "SELECT p.id FROM tbl_2_m2_base p JOIN tbl_2_estatus e ON e.id=p.estatus_id
                 WHERE e.modulo='m02' AND e.nombre='Libre' AND p.contenedor_id IS NULL
                 AND json_extract(p.datos_json,'$.bloque')=?
                 AND json_extract(p.datos_json,'$.altura')<=CAST(? AS INTEGER)
                 ORDER BY json_extract(p.datos_json,'$.altura'),
                          json_extract(p.datos_json,'$.fila'),json_extract(p.datos_json,'$.columna'),p.id"
            );
            $consulta->execute([$bloque, self::alturaMaxima()]);
            $posiciones = $consulta->fetchAll(\PDO::FETCH_COLUMN);
            if (count($posiciones) < count($ids)) {
                throw new \DomainException('El bloque no tiene suficientes posiciones libres para el lote.');
            }
            $asignaciones = [];
            foreach ($ids as $contenedor) {
                if (!Gate::estaDentro($contenedor) || self::contenedorUbicado($contenedor)) {
                    throw new \DomainException('El contenedor ' . $contenedor . ' necesita ingreso activo y estar sin posición de patio.');
                }
                $destino = null;
                foreach ($posiciones as $indice => $posicion) {
                    // Estas comprobaciones son de lectura. Una asignación fallida siempre revierte el lote.
                    try {
                        self::exigirDestino(self::buscar((int) $posicion));
                        \App\Modulos\M07Hazmat\Modelo::validarPosicion($contenedor, (int) $posicion);
                    } catch (\DomainException) {
                        continue;
                    }
                    $destino = (int) $posicion;
                    unset($posiciones[$indice]);
                    break;
                }
                if ($destino === null) {
                    throw new \DomainException('No hay una posición compatible para el contenedor ' . $contenedor . '. Revise soporte, alturas y carga peligrosa.');
                }
                self::asignar($destino, $contenedor);
                $asignaciones[] = ['contenedor_id' => $contenedor, 'posicion_id' => $destino];
            }
            return $asignaciones;
        });
    }

    public static function mover(int $origen, int $destino): void
    {
        Permisos::exigir('m02', 'editar');
        self::contexto();
        if ($origen === $destino) {
            throw new \DomainException('Elija una posición distinta del origen.');
        }
        Db::transaccion(function () use ($origen, $destino) {
            $a = self::buscar($origen);
            $b = self::buscar($destino);
            $contenedor = self::exigirRetirable($a);
            if (!Gate::estaDentro($contenedor)) {
                throw new \DomainException('El contenedor ya no tiene un ingreso activo.');
            }
            // Liberar primero dentro de la transacción también impide usar el propio origen como soporte.
            self::actualizar($origen, null, 'Libre');
            self::exigirDestino($b);
            self::actualizar($destino, $contenedor, 'Ocupada');
            self::responsable($destino);
            \App\Modulos\M07Hazmat\Modelo::validarPosicion($contenedor, $destino);
            Movimientos::registrar(
                $contenedor,
                'patio_movido',
                ['origen_id' => $origen, 'destino_id' => $destino, 'origen' => $a['datos'], 'destino' => $b['datos']]
            );
            Auditoria::registrar('mover_patio_origen', 'tbl_2_m2_base', $origen, $a, self::buscar($origen));
            Auditoria::registrar('mover_patio_destino', 'tbl_2_m2_base', $destino, $b, self::buscar($destino));
        });
    }

    public static function liberar(int $id): void
    {
        Permisos::exigir('m02', 'editar');
        self::contexto();
        Db::transaccion(function () use ($id) {
            $antes = self::buscar($id);
            $contenedor = self::exigirRetirable($antes);
            self::actualizar($id, null, 'Libre');
            Movimientos::registrar($contenedor, 'patio_liberado', ['posicion_id' => $id] + $antes['datos']);
            Auditoria::registrar('liberar_patio', 'tbl_2_m2_base', $id, $antes, self::buscar($id));
        });
    }

    public static function bloquear(int $id, bool $bloquear): void
    {
        Permisos::exigir('m02', 'editar');
        Db::transaccion(function () use ($id, $bloquear) {
            $antes = self::buscar($id);
            if ($antes['contenedor_id'] !== null || self::hayEncima($antes)) {
                throw new \DomainException('Solo se bloquea una posición libre sin carga encima.');
            }
            self::actualizar($id, null, $bloquear ? 'Bloqueada' : 'Libre');
            Auditoria::registrar($bloquear ? 'bloquear_patio' : 'desbloquear_patio', 'tbl_2_m2_base', $id, $antes, self::buscar($id));
        });
    }

    public static function grilla(string $bloque, int $altura): array
    {
        Permisos::exigir('m02', 'ver');
        Reglas::codigo(['bloque' => $bloque, 'fila' => 1, 'columna' => 1, 'altura' => $altura]);
        $s = Db::conexion()->prepare("SELECT p.*,e.nombre AS estado,c.numero,c.es_reefer,c.es_hazmat,c.vacio FROM tbl_2_m2_base p JOIN tbl_2_estatus e ON e.id=p.estatus_id AND e.modulo='m02' LEFT JOIN tbl_2_contenedores c ON c.id=p.contenedor_id WHERE json_extract(p.datos_json,'\$.bloque')=? AND json_extract(p.datos_json,'\$.altura')=CAST(? AS INTEGER) ORDER BY json_extract(p.datos_json,'\$.fila'),json_extract(p.datos_json,'\$.columna')");
        $s->execute([$bloque, $altura]);
        return array_map(self::fila(...), $s->fetchAll());
    }

    public static function resumen(): array
    {
        Permisos::exigir('m02', 'ver');
        $filas = Db::conexion()->query("SELECT e.nombre,count(*) AS n FROM tbl_2_m2_base p JOIN tbl_2_estatus e ON e.id=p.estatus_id AND e.modulo='m02' GROUP BY e.nombre")->fetchAll(\PDO::FETCH_KEY_PAIR);
        return [
            'Libre' => (int) ($filas['Libre'] ?? 0),
            'Ocupada' => (int) ($filas['Ocupada'] ?? 0),
            'Bloqueada' => (int) ($filas['Bloqueada'] ?? 0),
        ];
    }

    public static function posicionesOcupadas(): array
    {
        Permisos::exigir('m02', 'ver');
        $s = Db::conexion()->query("SELECT p.contenedor_id,c.numero,c.es_reefer,c.es_hazmat,c.vacio,p.datos_json FROM tbl_2_m2_base p JOIN tbl_2_contenedores c ON c.id=p.contenedor_id JOIN tbl_2_estatus e ON e.id=p.estatus_id AND e.modulo='m02' AND e.nombre='Ocupada' ORDER BY p.id");
        return array_map(
            function ($f) {
                $d = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
                return [
                    'contenedor_id' => (int) $f['contenedor_id'],
                    'numero' => $f['numero'],
                    'tipo' => $f['es_hazmat'] ? 'hazmat' : ($f['es_reefer'] ? 'reefer' : ($f['vacio'] ? 'vacio' : 'normal')),
                ] + $d;
            },
            $s->fetchAll()
        );
    }

    public static function contenedoresDisponibles(): array
    {
        Permisos::exigir('m02', 'ver');
        $filas = Db::conexion()->query('SELECT c.id,c.numero FROM tbl_2_contenedores c WHERE NOT EXISTS(SELECT 1 FROM tbl_2_m2_base p WHERE p.contenedor_id=c.id) ORDER BY c.numero')->fetchAll();
        return array_values(array_filter($filas, fn($c) => Gate::estaDentro((int) $c['id'])));
    }

    public static function historial(int $contenedor): array
    {
        Permisos::exigir('m02', 'ver');
        $s = Db::conexion()->prepare('SELECT m.tipo_evento,m.created_at,u.nombre AS usuario FROM tbl_2_movimientos m LEFT JOIN tbl_2_usuarios u ON u.id=m.usuario_id WHERE m.contenedor_id=? ORDER BY m.id DESC LIMIT 30');
        $s->execute([$contenedor]);
        return $s->fetchAll();
    }
}
