<?php

namespace App\Modulos\M11Mantenimiento;

use App\Modulos\M03Maquinas\Modelo as Maquinas;
use App\Nucleo\{Auditoria, Auth, Config, Contexto, Db, Permisos, RutaNoEncontrada};
class Modelo
{
    private static function buscar(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT b.*,e.nombre AS estado,m.codigo AS maquina FROM tbl_2_m11_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m11' JOIN tbl_2_m3_base m ON m.id=CAST(json_extract(b.datos_json,'\$.maquina_id') AS INTEGER) WHERE b.id=?");
        $s->execute([$id]);
        $f = $s->fetch();
        if (!$f) {
            throw new RutaNoEncontrada('Orden de mantenimiento inexistente.');
        }
        $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($f['datos_json']);
        return $f;
    }

    public static function obtener(int $id): array
    {
        Permisos::exigir('m11', 'ver');
        return self::buscar($id);
    }

    private static function contexto(): void
    {
        if (Contexto::modulo() !== 'm11') {
            throw new \LogicException('Contexto de mantenimiento incorrecto.');
        }
    }

    private static function ahora(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone((string) Config::get('zona_horaria', 'America/Lima'))))->format(DATE_ATOM);
    }

    public static function activa(int $maquina): bool
    {
        $s = Db::conexion()->prepare("SELECT 1 FROM tbl_2_m11_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m11' AND e.nombre<>'Cerrada' WHERE CAST(json_extract(b.datos_json,'\$.maquina_id') AS INTEGER)=? LIMIT 1");
        $s->execute([$maquina]);
        return (bool) $s->fetchColumn();
    }

    public static function abrir(int $maquina, string $tipo, string $descripcion): int
    {
        Permisos::exigir('m11', 'crear');
        self::contexto();
        $descripcion = trim($descripcion);
        if (!in_array($tipo, ['preventivo', 'correctivo'], true) || mb_strlen($descripcion) < 5 || mb_strlen($descripcion) > 1000) {
            throw new \InvalidArgumentException('Revise el tipo y la descripción de la orden.');
        }
        return Db::transaccion(function () use ($maquina, $tipo, $descripcion): int {
            $m = Maquinas::obtener($maquina);
            if (self::activa($maquina)) {
                throw new \DomainException('La máquina ya tiene una orden abierta.');
            }
            $datos = [
                'maquina_id' => $maquina,
                'tipo' => $tipo,
                'descripcion' => $descripcion,
                'inicio' => null,
                'fin' => null,
                'abierta_en' => self::ahora(),
                'horas_apertura' => $m['datos']['horas_uso'],
                'horas_cierre' => null,
            ];
            $p = Db::conexion();
            $p->prepare("INSERT INTO tbl_2_m11_base(codigo,descripcion,estatus_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m11' AND nombre='Abierta'),?)")->execute([
                'MAN-' . strtoupper(bin2hex(random_bytes(5))),
                $descripcion,
                json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
            $id = (int) $p->lastInsertId();
            $p->prepare('INSERT INTO rel_2_m11_entidad(m11_id,usuario_id) VALUES(?,?)')->execute([$id, Auth::usuario()['id']]);
            Maquinas::estadoPorMantenimiento($maquina, 'En mantenimiento');
            Auditoria::registrar('abrir_mantenimiento', 'tbl_2_m11_base', $id, null, self::buscar($id));
            return $id;
        });
    }

    public static function avanzar(int $id): void
    {
        Permisos::exigir('m11', 'editar');
        self::contexto();
        Db::transaccion(function () use ($id): void {
            $antes = self::buscar($id);
            $d = $antes['datos'];
            $maquina = (int) $d['maquina_id'];
            if ($antes['estado'] === 'Cerrada') {
                throw new \DomainException('La orden ya está cerrada.');
            }
            if ($antes['estado'] === 'Abierta') {
                $d['inicio'] = self::ahora();
                $nuevo = 'En curso';
            } else {
                $d['fin'] = self::ahora();
                $d['horas_cierre'] = Maquinas::obtener($maquina)['datos']['horas_uso'];
                $nuevo = 'Cerrada';
            }
            Db::conexion()->prepare("UPDATE tbl_2_m11_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m11' AND nombre=?),datos_json=? WHERE id=?")->execute([$nuevo, json_encode($d, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            if ($nuevo === 'Cerrada') {
                Maquinas::estadoPorMantenimiento($maquina, 'Operativa');
            }
            Auditoria::registrar($nuevo === 'Cerrada' ? 'cerrar_mantenimiento' : 'iniciar_mantenimiento', 'tbl_2_m11_base', $id, $antes, self::buscar($id));
        });
    }

    public static function aviso(int $maquina): array
    {
        Permisos::exigir('m11', 'ver');
        $m = Maquinas::obtener($maquina);
        $limite = Db::conexion()->query("SELECT valor FROM tbl_2_m11_config WHERE parametro='horas_entre_mantenimientos'")->fetchColumn();
        if (filter_var($limite, FILTER_VALIDATE_INT) === false || (int) $limite < 1) {
            throw new \RuntimeException('Intervalo preventivo inválido.');
        }
        $s = Db::conexion()->prepare("SELECT json_extract(b.datos_json,'\$.horas_cierre') FROM tbl_2_m11_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m11' AND e.nombre='Cerrada' WHERE CAST(json_extract(b.datos_json,'\$.maquina_id') AS INTEGER)=? AND json_extract(b.datos_json,'\$.tipo')='preventivo' ORDER BY b.id DESC LIMIT 1");
        $s->execute([$maquina]);
        $base = $s->fetchColumn();
        $desde = max(0, (float) $m['datos']['horas_uso'] - (float) ($base === false ? 0 : $base));
        return ['horas_desde_preventivo' => $desde, 'limite' => (int) $limite, 'vencido' => $desde > (int) $limite];
    }

    public static function listar(int $pagina = 1): array
    {
        Permisos::exigir('m11', 'ver');
        $s = Db::conexion()->prepare('SELECT id FROM tbl_2_m11_base ORDER BY id DESC LIMIT 21 OFFSET ?');
        $s->bindValue(1, (max(1, $pagina) - 1) * 20, \PDO::PARAM_INT);
        $s->execute();
        return array_map(fn($id) => self::buscar((int) $id), $s->fetchAll(\PDO::FETCH_COLUMN));
    }
}
