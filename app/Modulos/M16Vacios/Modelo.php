<?php

namespace App\Modulos\M16Vacios;

use App\Modulos\M02Patio\Modelo as Patio;
use App\Nucleo\{Auditoria, Auth, Config, Contexto, Db, Movimientos, Permisos, Presencia, RutaNoEncontrada};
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
        $s = Db::conexion()->prepare("SELECT b.*,e.nombre AS estado,c.numero,n.nombre AS naviera FROM tbl_2_m16_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m16' JOIN tbl_2_contenedores c ON c.id=b.contenedor_id JOIN tbl_2_navieras n ON n.id=c.naviera_id WHERE b.id=?");
        $s->execute([$id]);
        return ($f = $s->fetch()) ? self::fila($f) : throw new RutaNoEncontrada('Registro de vacío inexistente.');
    }

    public static function obtener(int $id): array
    {
        Permisos::exigir('m16', 'ver');
        return self::buscar($id);
    }

    public static function enStock(int $contenedor): bool
    {
        $s = Db::conexion()->prepare("SELECT 1 FROM tbl_2_m16_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m16' AND e.nombre='En stock' WHERE b.contenedor_id=? LIMIT 1");
        $s->execute([$contenedor]);
        return (bool) $s->fetchColumn();
    }

    public static function registradoEnEstadia(int $contenedor, string $estadia): bool
    {
        $s = Db::conexion()->prepare("SELECT 1 FROM tbl_2_m16_base WHERE contenedor_id=? AND json_extract(datos_json,'\$.estadia_id')=? LIMIT 1");
        $s->execute([$contenedor, $estadia]);
        return (bool) $s->fetchColumn();
    }

    private static function contexto(): void
    {
        if (Contexto::modulo() !== 'm16') {
            throw new \LogicException('Contexto de vacíos incorrecto.');
        }
    }

    public static function registrar(int $contenedor, string $condicion): int
    {
        Permisos::exigir('m16', 'crear');
        self::contexto();
        if (!in_array($condicion, ['apto', 'no_apto'], true)) {
            throw new \InvalidArgumentException('Seleccione una condición válida.');
        }
        return Db::transaccion(function () use ($contenedor, $condicion): int {
            $p = Db::conexion();
            $s = $p->prepare('SELECT numero,naviera_id,vacio FROM tbl_2_contenedores WHERE id=?');
            $s->execute([$contenedor]);
            $c = $s->fetch();
            if (!$c || (int) $c['vacio'] !== 1 || $c['naviera_id'] === null) {
                throw new \DomainException('El contenedor debe estar marcado vacío y tener naviera.');
            }
            $presencia = Presencia::estado($contenedor);
            if ($presencia['ubicacion'] !== 'terminal') {
                throw new \DomainException('El vacío debe encontrarse en la terminal.');
            }
            if (self::registradoEnEstadia($contenedor, $presencia['estadia_id'])) {
                throw new \DomainException('Esta estadía ya tiene un registro de stock.');
            }
            $datos = [
                'naviera_id' => (int) $c['naviera_id'],
                'fecha_ingreso' => (new \DateTimeImmutable('now', new \DateTimeZone((string) Config::get('zona_horaria', 'America/Lima'))))->format(DATE_ATOM),
                'fecha_entrega' => null,
                'condicion' => $condicion,
                'estadia_id' => $presencia['estadia_id'],
            ];
            $s = $p->prepare("INSERT INTO tbl_2_m16_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES (?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m16' AND nombre='En stock'),?,?)");
            $s->execute([
                'VAC-' . strtoupper(bin2hex(random_bytes(5))),
                'Vacío ' . $c['numero'],
                $contenedor,
                json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
            $id = (int) $p->lastInsertId();
            $p->prepare('INSERT INTO rel_2_m16_entidad(m16_id,usuario_id) VALUES (?,?)')->execute([$id, Auth::usuario()['id']]);
            Movimientos::registrar($contenedor, 'vacio_ingreso', ['registro_id' => $id, 'estadia_id' => $presencia['estadia_id']]);
            Auditoria::registrar('registrar_vacio', 'tbl_2_m16_base', $id, null, self::buscar($id));
            return $id;
        });
    }

    public static function entregar(int $id): void
    {
        Permisos::exigir('m16', 'editar');
        self::contexto();
        Db::transaccion(function () use ($id): void {
            $antes = self::buscar($id);
            $contenedor = (int) $antes['contenedor_id'];
            if ($antes['estado'] !== 'En stock') {
                throw new \DomainException('El vacío ya fue entregado.');
            }
            if ($antes['datos']['condicion'] !== 'apto') {
                throw new \DomainException('Un vacío no apto no se puede entregar.');
            }
            if (Patio::contenedorUbicado($contenedor)) {
                throw new \DomainException('Libere la posición de patio antes de entregar el vacío.');
            }
            $presencia = Presencia::estado($contenedor);
            if ($presencia['ubicacion'] !== 'terminal' || $presencia['estadia_id'] !== $antes['datos']['estadia_id']) {
                throw new \DomainException('La estadía del vacío ya no está activa.');
            }
            $datos = $antes['datos'];
            $datos['fecha_entrega'] = (new \DateTimeImmutable('now', new \DateTimeZone((string) Config::get('zona_horaria', 'America/Lima'))))->format(DATE_ATOM);
            Db::conexion()->prepare("UPDATE tbl_2_m16_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m16' AND nombre='Entregado'),datos_json=? WHERE id=?")->execute([json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            Movimientos::registrar($contenedor, 'vacio_entregado', ['registro_id' => $id, 'estadia_id' => $presencia['estadia_id']]);
            Auditoria::registrar('entregar_vacio', 'tbl_2_m16_base', $id, $antes, self::buscar($id));
        });
    }

    public static function cambiarCondicion(int $id, string $condicion): void
    {
        Permisos::exigir('m16', 'editar');
        self::contexto();
        if (!in_array($condicion, ['apto', 'no_apto'], true)) {
            throw new \InvalidArgumentException('Seleccione una condición válida.');
        }
        Db::transaccion(function () use ($id, $condicion): void {
            $antes = self::buscar($id);
            if ($antes['estado'] !== 'En stock') {
                throw new \DomainException('Solo se actualiza la condición de un vacío en stock.');
            }
            $datos = $antes['datos'];
            $datos['condicion'] = $condicion;
            Db::conexion()->prepare('UPDATE tbl_2_m16_base SET datos_json=? WHERE id=?')->execute([json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            Auditoria::registrar('actualizar_condicion_vacio', 'tbl_2_m16_base', $id, $antes, self::buscar($id));
        });
    }

    public static function listar(int $pagina = 1): array
    {
        Permisos::exigir('m16', 'ver');
        $s = Db::conexion()->prepare("SELECT b.*,e.nombre AS estado,c.numero,n.nombre AS naviera FROM tbl_2_m16_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m16' JOIN tbl_2_contenedores c ON c.id=b.contenedor_id JOIN tbl_2_navieras n ON n.id=c.naviera_id ORDER BY b.id DESC LIMIT 21 OFFSET ?");
        $s->bindValue(1, (max(1, $pagina) - 1) * 20, \PDO::PARAM_INT);
        $s->execute();
        return array_map(self::fila(...), $s->fetchAll());
    }

    public static function stockPorNaviera(): array
    {
        Permisos::exigir('m16', 'ver');
        $s = Db::conexion()->query("SELECT n.id,n.nombre,count(b.id) AS stock FROM tbl_2_navieras n LEFT JOIN tbl_2_m16_base b ON json_extract(b.datos_json,'\$.naviera_id')=n.id AND b.estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m16' AND nombre='En stock') GROUP BY n.id ORDER BY n.nombre");
        $min = Db::conexion()->query("SELECT valor FROM tbl_2_m16_config WHERE parametro='stock_minimo_por_naviera'")->fetchColumn();
        if (filter_var($min, FILTER_VALIDATE_INT) === false || (int) $min < 0) {
            throw new \RuntimeException('Mínimo de stock inválido.');
        }
        return array_map(fn($f) => $f + ['minimo' => (int) $min, 'alerta' => (int) $f['stock'] < (int) $min], $s->fetchAll());
    }

    public static function disponibles(): array
    {
        Permisos::exigir('m16', 'crear');
        $s = Db::conexion()->query('SELECT id,numero FROM tbl_2_contenedores WHERE vacio=1 AND naviera_id IS NOT NULL ORDER BY numero');
        return array_values(array_filter(
            $s->fetchAll(),
            function ($f) {
                $presencia = Presencia::estado((int) $f['id']);
                return $presencia['ubicacion'] === 'terminal' && !self::registradoEnEstadia((int) $f['id'], $presencia['estadia_id']);
            }
        ));
    }
}
