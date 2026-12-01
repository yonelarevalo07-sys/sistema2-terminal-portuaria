<?php

namespace App\Modulos\M15Practicaje;

use App\Modulos\M14Batimetria\Reglas as Batimetria;
use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Db;
use App\Nucleo\Permisos;
use App\Nucleo\RutaNoEncontrada;
use App\Nucleo\Validador;

class Reglas
{
    public static function cantidad(float $eslora): int
    {
        if (!is_finite($eslora) || $eslora <= 0) {
            throw new \DomainException('El buque necesita una eslora válida.');
        }
        $valor = Db::conexion()->query("SELECT valor FROM tbl_2_m15_config WHERE parametro='remolcadores_por_eslora'")->fetchColumn();
        try {
            $rangos = json_decode((string) $valor, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \RuntimeException('Configuración de remolcadores inválida.');
        }
        if (!is_array($rangos) || !array_is_list($rangos) || !$rangos) {
            throw new \RuntimeException('Configuración de remolcadores inválida.');
        }
        $anterior = 0;
        $cantidad = null;
        foreach ($rangos as $r) {
            if (!is_array($r) || !is_numeric($r['hasta'] ?? null) || !is_finite((float) $r['hasta']) || (float) $r['hasta'] <= $anterior || !is_int($r['n'] ?? null) || $r['n'] < 1 || $r['n'] > 3) {
                throw new \RuntimeException('Configuración de remolcadores inválida.');
            }
            if ($cantidad === null && $eslora <= (float) $r['hasta']) {
                $cantidad = $r['n'];
            }
            $anterior = (float) $r['hasta'];
        }
        return $cantidad ?? throw new \DomainException('La eslora supera los rangos configurados.');
    }

    public static function fecha(string $valor): string
    {
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $valor, new \DateTimeZone('America/Lima'));
        if (!$f || $f->format('Y-m-d\TH:i') !== $valor) {
            throw new \InvalidArgumentException('Use fechas y horas válidas.');
        }
        return $f->format(DATE_ATOM);
    }
}

class Modelo
{
    private static function visita(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT v.*,b.nombre AS buque,b.eslora,b.calado,e.nombre AS estado FROM tbl_2_m4_base v JOIN tbl_2_buques b ON b.id=v.buque_id JOIN tbl_2_estatus e ON e.id=v.estatus_id AND e.modulo='m04' WHERE v.id=?");
        $s->execute([$id]);
        $v = $s->fetch();
        if (!$v) {
            throw new \InvalidArgumentException('Visita inexistente.');
        }
        if (!in_array($v['estado'], ['Programada', 'Atracada', 'Operando'], true)) {
            throw new \DomainException('La visita está cancelada o ya zarpó.');
        }
        $v['datos'] = json_decode($v['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        if (!in_array($v['datos']['muelle'] ?? null, [1, 2], true) || empty($v['datos']['eta']) || empty($v['datos']['etd'])) {
            throw new \DomainException('Complete el muelle y los horarios de la visita antes de programar el servicio.');
        }
        if (!Batimetria::puedeAtracar((float) $v['calado'], $v['datos']['muelle'])) {
            throw new \DomainException('La profundidad vigente no permite el calado del buque, o faltan mediciones.');
        }
        return $v;
    }

    public static function programar(array $d): int
    {
        Permisos::exigir('m15', 'crear');
        if (Validador::validar(
            $d,
            [
                'visita_id' => 'requerido|entero|min:1',
                'practico' => 'requerido|min:3|max:120',
                'inicio' => 'requerido|max:16',
                'fin' => 'requerido|max:16',
            ]
        )) {
            throw new \InvalidArgumentException('Revise la visita, el práctico y el horario.');
        }
        $rem = $d['remolcadores'] ?? [];
        if (!is_array($rem) || !array_is_list($rem) || count($rem) < 1 || count($rem) > 3) {
            throw new \InvalidArgumentException('Seleccione de uno a tres remolcadores.');
        }
        foreach ($rem as $r) {
            if (!in_array($r, [1, 2, 3, '1', '2', '3'], true)) {
                throw new \InvalidArgumentException('Remolcador no válido.');
            }
        }
        $rem = array_map('intval', $rem);
        if (count(array_unique($rem)) !== count($rem)) {
            throw new \InvalidArgumentException('No repita remolcadores.');
        }
        sort($rem);
        $inicio = Reglas::fecha($d['inicio']);
        $fin = Reglas::fecha($d['fin']);
        if ($fin <= $inicio) {
            throw new \InvalidArgumentException('El fin debe ser posterior al inicio.');
        }
        $practico = preg_replace('/\s+/u', ' ', trim($d['practico']));
        if (!is_string($practico) || mb_strlen($practico) < 3) {
            throw new \InvalidArgumentException('Indique el nombre del práctico.');
        }
        return Db::transaccion(function () use ($d, $rem, $inicio, $fin, $practico) {
            $p = Db::conexion();
            $visita = self::visita((int) $d['visita_id']);
            if (count($rem) !== Reglas::cantidad((float) $visita['eslora'])) {
                throw new \DomainException('La eslora exige ' . Reglas::cantidad((float) $visita['eslora']) . ' remolcadores.');
            }
            $s = $p->query("SELECT b.datos_json FROM tbl_2_m15_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m15' WHERE e.nombre<>'Cancelado'");
            foreach ($s as $f) {
                $x = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
                if (strtotime($inicio) < strtotime($x['fin']) && strtotime($fin) > strtotime($x['inicio'])) {
                    if (array_intersect($rem, $x['remolcadores'])) {
                        throw new \DomainException('Un remolcador seleccionado ya está reservado en ese horario.');
                    }
                    if (mb_strtolower($practico) === mb_strtolower($x['practico'])) {
                        throw new \DomainException('El práctico ya tiene otro servicio en ese horario.');
                    }
                }
            }
            $datos = [
                'visita_id' => (int) $d['visita_id'],
                'practico' => $practico,
                'remolcadores' => $rem,
                'inicio' => $inicio,
                'fin' => $fin,
                'muelle' => $visita['datos']['muelle'],
            ];
            $p->prepare("INSERT INTO tbl_2_m15_base(codigo,descripcion,estatus_id,buque_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m15' AND nombre='Programado'),?,?)")->execute([
                'PRA-' . strtoupper(bin2hex(random_bytes(5))),
                'Servicio de práctico y remolque',
                (int) $visita['buque_id'],
                json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
            $id = (int) $p->lastInsertId();
            $p->prepare('INSERT INTO rel_2_m15_entidad(m15_id,usuario_id) VALUES(?,?)')->execute([$id, Auth::usuario()['id']]);
            Auditoria::registrar('programar_practicaje', 'tbl_2_m15_base', $id, null, self::buscar($id));
            return $id;
        });
    }

    public static function cambiarEstado(int $id, string $estado, string $motivo): void
    {
        Permisos::exigir('m15', 'editar');
        $motivo = trim($motivo);
        if (!in_array($estado, ['Realizado', 'Cancelado'], true) || mb_strlen($motivo) < 5 || mb_strlen($motivo) > 500) {
            throw new \InvalidArgumentException('Seleccione realizado o cancelado e indique un motivo o resultado de 5 a 500 caracteres.');
        }
        Db::transaccion(function () use ($id, $estado, $motivo) {
            $p = Db::conexion();
            $antes = self::buscar($id);
            if ($antes['estado'] !== 'Programado') {
                throw new \DomainException('Un servicio finalizado no se modifica ni se reabre.');
            }
            $datos = $antes['datos'];
            if ($estado === 'Realizado') {
                $v = self::visita($datos['visita_id']);
                if ($datos['muelle'] !== $v['datos']['muelle'] || (int) $antes['buque_id'] !== (int) $v['buque_id'] || count($datos['remolcadores']) !== Reglas::cantidad((float) $v['eslora'])) {
                    throw new \DomainException('La visita cambió; cancele y programe un servicio nuevo.');
                }
                if (strtotime($datos['fin']) > time()) {
                    throw new \DomainException('No se puede confirmar como realizado antes del fin programado.');
                }
            }
            $datos['resultado'] = $motivo;
            $datos['fecha_cierre'] = gmdate(DATE_ATOM);
            $p->prepare("UPDATE tbl_2_m15_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m15' AND nombre=?),datos_json=? WHERE id=?")->execute([$estado, json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            Auditoria::registrar('cerrar_practicaje', 'tbl_2_m15_base', $id, $antes, self::buscar($id));
        });
    }

    private static function buscar(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT b.*,u.nombre AS buque,e.nombre AS estado,v.codigo AS visita FROM tbl_2_m15_base b JOIN tbl_2_buques u ON u.id=b.buque_id JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m15' JOIN tbl_2_m4_base v ON v.id=json_extract(b.datos_json,'\$.visita_id') WHERE b.id=?");
        $s->execute([$id]);
        $f = $s->fetch();
        if (!$f) {
            throw new RutaNoEncontrada('Servicio inexistente.');
        }
        $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($f['datos_json']);
        return $f;
    }

    public static function obtener(int $id): array
    {
        Permisos::exigir('m15', 'ver');
        return self::buscar($id);
    }

    public static function listar(int $pagina = 1): array
    {
        Permisos::exigir('m15', 'ver');
        $s = Db::conexion()->prepare('SELECT id FROM tbl_2_m15_base ORDER BY id DESC LIMIT 21 OFFSET ?');
        $s->bindValue(1, (max(1, $pagina) - 1) * 20, \PDO::PARAM_INT);
        $s->execute();
        return array_map(fn($id) => self::buscar((int) $id), $s->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function visitas(): array
    {
        Permisos::exigir('m15', 'ver');
        return Db::conexion()->query("SELECT v.id,v.codigo,b.nombre,b.eslora FROM tbl_2_m4_base v JOIN tbl_2_buques b ON b.id=v.buque_id JOIN tbl_2_estatus e ON e.id=v.estatus_id AND e.modulo='m04' WHERE e.nombre IN ('Programada','Atracada','Operando') ORDER BY v.id DESC")->fetchAll();
    }

    public static function historial(int $id): array
    {
        self::obtener($id);
        $s = Db::conexion()->prepare('SELECT a.accion,a.created_at,u.nombre AS usuario FROM tbl_2_auditoria a LEFT JOIN tbl_2_usuarios u ON u.id=a.usuario_id WHERE a.tabla=? AND a.registro_id=? ORDER BY a.id DESC');
        $s->execute(['tbl_2_m15_base', $id]);
        return $s->fetchAll();
    }
}
