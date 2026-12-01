<?php

namespace App\Modulos\M10Demoras;

use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Config;
use App\Nucleo\Contexto;
use App\Nucleo\Db;
use App\Nucleo\Permisos;
use App\Nucleo\RutaNoEncontrada;

class Reglas
{
    public static function calcular(string $ingreso, ?string $salida, string $hoy, int $libres, array $tarifas): array
    {
        if ($libres < 0 || $libres > 3650) {
            throw new \InvalidArgumentException('Días libres inválidos.');
        }
        $zona = new \DateTimeZone('America/Lima');
        $inicio = (new \DateTimeImmutable($ingreso))->setTimezone($zona)->setTime(0, 0);
        $fin = (new \DateTimeImmutable($salida ?? $hoy))->setTimezone($zona)->setTime(0, 0);
        if ($fin < $inicio) {
            throw new \DomainException('La salida es anterior al ingreso.');
        }
        $dias = (int) $inicio->diff($fin)->days;
        $cobrables = max(0, $dias - $libres);
        $tramos = [];
        $total = 0;
        foreach ($tarifas as $t) {
            if (!is_array($t) || !array_key_exists('hasta', $t) || !is_int($t['desde'] ?? null) || $t['desde'] < 1 || !is_int($t['tarifa_centavos'] ?? null) || $t['tarifa_centavos'] < 0 || $t['tarifa_centavos'] > 100000000 || $t['hasta'] !== null && (!is_int($t['hasta']) || $t['hasta'] < $t['desde'])) {
                throw new \InvalidArgumentException('Tramos de tarifa inválidos.');
            }
            $hasta = min($dias, $t['hasta'] ?? $dias);
            $n = max(0, $hasta - $t['desde'] + 1);
            if ($n === 0) {
                continue;
            }
            $subtotal = $n * $t['tarifa_centavos'];
            $total += $subtotal;
            $tramos[] = [
                'desde' => $t['desde'],
                'hasta' => $hasta,
                'dias' => $n,
                'tarifa_centavos' => $t['tarifa_centavos'],
                'subtotal_centavos' => $subtotal,
            ];
        }
        if (array_sum(array_column($tramos, 'dias')) !== $cobrables) {
            throw new \RuntimeException('La configuración de tramos no cubre todos los días cobrables.');
        }
        return [
            'fecha_ingreso' => $inicio->format('Y-m-d'),
            'fecha_salida' => $salida === null ? null : $fin->format('Y-m-d'),
            'fecha_calculo' => $hoy,
            'dias_totales' => $dias,
            'dias_libres' => $libres,
            'dias_cobrables' => $cobrables,
            'tramos' => $tramos,
            'total_centavos' => $total,
        ];
    }
}

class Modelo
{
    private static function buscar(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT b.*,c.numero,n.nombre AS naviera,e.nombre AS estado FROM tbl_2_m10_base b JOIN tbl_2_contenedores c ON c.id=b.contenedor_id JOIN tbl_2_navieras n ON n.id=b.naviera_id JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m10' WHERE b.id=?");
        $s->execute([$id]);
        $f = $s->fetch();
        if (!$f) {
            throw new RutaNoEncontrada('Cobro de almacenamiento inexistente.');
        }
        $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($f['datos_json']);
        return $f;
    }

    public static function obtener(int $id): array
    {
        Permisos::exigir('m10', 'ver');
        return self::buscar($id);
    }

    public static function paraLiquidacion(int $id): array
    {
        Permisos::exigir('m09', 'ver');
        $cobro = self::buscar($id);
        if (!in_array($cobro['estado'], ['Calculado', 'Facturado'], true)) {
            throw new \DomainException('El cobro de almacenamiento no está vigente.');
        }
        $facturaAnterior = $cobro['datos']['factura_m09_id'] ?? null;
        if ($cobro['estado'] === 'Facturado' && $facturaAnterior !== null) {
            $consulta = Db::conexion()->prepare("SELECT e.nombre FROM tbl_2_m9_base b\n                 JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m09'\n                 WHERE b.id=?");
            $consulta->execute([$facturaAnterior]);
            if ($consulta->fetchColumn() !== 'Anulada') {
                throw new \DomainException('El cobro ' . $cobro['codigo'] . ' ya fue facturado.');
            }
        } else {
            // M10 podía marcar un cobro como Facturado sin emitir una factura.
            $gateId = (int) $cobro['datos']['gate_entrada_id'];
            if ((int) $cobro['naviera_id'] !== (int) self::entrada($gateId)['naviera_id']) {
                throw new \DomainException('La naviera del contenedor cambió; revise el cobro de almacenamiento.');
            }
            $cobro['datos'] = self::calcular($gateId);
        }
        if (empty($cobro['datos']['fecha_salida'])) {
            throw new \DomainException('Cierre la estadía de almacenamiento antes de incluirla en la factura.');
        }
        return $cobro;
    }

    public static function marcarLiquidacion(int $id, int $factura): void
    {
        Permisos::exigir('m09', 'editar');
        if (Contexto::modulo() !== 'm09') {
            throw new \LogicException('Contexto de factura incorrecto.');
        }
        $q = Db::conexion()->prepare("SELECT 1 FROM tbl_2_m9_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m09' AND e.nombre='Borrador' WHERE b.id=? AND EXISTS(SELECT 1 FROM json_each(b.datos_json,'\$.cargos_carga') c WHERE json_extract(c.value,'\$.tipo')='almacenamiento' AND CAST(json_extract(c.value,'\$.id') AS INTEGER)=?)");
        $q->execute([$factura, $id]);
        if (!$q->fetchColumn()) {
            throw new \DomainException('Vincule el almacenamiento al borrador antes de emitirlo.');
        }
        $antes = self::buscar($id);
        $f = self::paraLiquidacion($id);
        $datos = $f['datos'];
        $datos['factura_m09_id'] = $factura;
        $datos['facturado_en'] = gmdate(DATE_ATOM);
        $datos['facturado_por'] = Auth::usuario()['id'];
        Db::conexion()->prepare("UPDATE tbl_2_m10_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m10' AND nombre='Facturado'),datos_json=? WHERE id=?")->execute([json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
        Auditoria::registrar('integrar_factura', 'tbl_2_m10_base', $id, $antes, self::buscar($id));
    }

    private static function contexto(): void
    {
        if (Contexto::modulo() !== 'm10') {
            throw new \LogicException('Contexto de demoras incorrecto.');
        }
    }

    private static function configuracion(): array
    {
        $s = Db::conexion()->query('SELECT parametro,valor FROM tbl_2_m10_config')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $libres = filter_var($s['dias_libres'] ?? null, FILTER_VALIDATE_INT);
        if ($libres === false || $libres < 0) {
            throw new \RuntimeException('Días libres inválidos.');
        }
        $tramos = json_decode($s['tramos'] ?? '', true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($tramos)) {
            throw new \RuntimeException('Tramos de tarifa inválidos.');
        }
        return [$libres, $tramos];
    }

    private static function hoy(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone((string) Config::get('zona_horaria', 'America/Lima'))))->format(DATE_ATOM);
    }

    private static function entrada(int $gateId): array
    {
        $s = Db::conexion()->prepare("SELECT g.id,g.contenedor_id,c.numero,c.naviera_id,m.id AS movimiento_id,m.detalle_json FROM tbl_2_m5_base g JOIN tbl_2_estatus e ON e.id=g.estatus_id AND e.modulo='m05' AND e.nombre='Registrado' JOIN tbl_2_contenedores c ON c.id=g.contenedor_id JOIN tbl_2_movimientos m ON m.contenedor_id=g.contenedor_id AND m.modulo='m05' AND m.tipo_evento='gate_entrada' AND CAST(json_extract(m.detalle_json,'\$.gate_id') AS INTEGER)=g.id WHERE g.id=? AND json_extract(g.datos_json,'\$.tipo')='entrada'");
        $s->execute([$gateId]);
        $f = $s->fetch();
        if (!$f || $f['naviera_id'] === null) {
            throw new \DomainException('Seleccione una entrada Gate vigente de un contenedor con naviera.');
        }
        $detalle = json_decode($f['detalle_json'], true, 512, JSON_THROW_ON_ERROR);
        $f['fecha_ingreso'] = $detalle['fecha_hora'] ?? null;
        if (!is_string($f['fecha_ingreso'])) {
            throw new \DomainException('La entrada Gate no tiene fecha válida.');
        }
        return $f;
    }

    private static function salida(array $entrada): ?array
    {
        $s = Db::conexion()->prepare("SELECT m.id,m.detalle_json FROM tbl_2_movimientos m JOIN tbl_2_m5_base g ON g.id=CAST(json_extract(m.detalle_json,'\$.gate_id') AS INTEGER) JOIN tbl_2_estatus e ON e.id=g.estatus_id AND e.modulo='m05' AND e.nombre='Registrado' WHERE m.contenedor_id=? AND m.modulo='m05' AND m.tipo_evento='gate_salida' AND m.id>? ORDER BY m.id LIMIT 1");
        $s->execute([$entrada['contenedor_id'], $entrada['movimiento_id']]);
        $f = $s->fetch();
        if (!$f) {
            return null;
        }
        $d = json_decode($f['detalle_json'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_string($d['fecha_hora'] ?? null)) {
            throw new \DomainException('La salida Gate no tiene fecha válida.');
        }
        return ['id' => (int) $f['id'], 'fecha' => $d['fecha_hora']];
    }

    private static function calcular(int $gateId): array
    {
        $entrada = self::entrada($gateId);
        $salida = self::salida($entrada);
        $limite = $salida['id'] ?? PHP_INT_MAX;
        $s = Db::conexion()->prepare("SELECT count(*) FROM tbl_2_movimientos WHERE contenedor_id=? AND modulo='m04' AND tipo_evento IN ('buque_carga','buque_descarga') AND CAST(json_extract(detalle_json,'\$.presencia_version') AS INTEGER)=1 AND id>? AND id<?");
        $s->execute([$entrada['contenedor_id'], $entrada['movimiento_id'], $limite]);
        if ((int) $s->fetchColumn() > 0) {
            throw new \DomainException('La estadía cambió por una maniobra marítima; no se puede calcular como estancia Gate.');
        }
        [$libres, $tarifas] = self::configuracion();
        return ['gate_entrada_id' => $gateId, 'gate_salida_id' => $salida['id'] ?? null] + Reglas::calcular($entrada['fecha_ingreso'], $salida['fecha'] ?? null, self::hoy(), $libres, $tarifas);
    }

    private static function activa(int $gateId): bool
    {
        $s = Db::conexion()->prepare("SELECT 1 FROM tbl_2_m10_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m10' AND e.nombre<>'Anulado' WHERE CAST(json_extract(b.datos_json,'\$.gate_entrada_id') AS INTEGER)=? LIMIT 1");
        $s->execute([$gateId]);
        return (bool) $s->fetchColumn();
    }

    public static function cobroActivoPorPaso(int $gateId): bool
    {
        $s = Db::conexion()->prepare("SELECT 1 FROM tbl_2_m10_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m10' AND e.nombre<>'Anulado' WHERE (CAST(json_extract(b.datos_json,'\$.gate_entrada_id') AS INTEGER)=? OR CAST(json_extract(b.datos_json,'\$.gate_salida_id') AS INTEGER)=?) LIMIT 1");
        $s->execute([$gateId, $gateId]);
        return (bool) $s->fetchColumn();
    }

    public static function crear(int $gateId): int
    {
        Permisos::exigir('m10', 'crear');
        self::contexto();
        return Db::transaccion(function () use ($gateId): int {
            $entrada = self::entrada($gateId);
            if (self::activa($gateId)) {
                throw new \DomainException('Esta entrada ya tiene un cobro activo.');
            }
            $datos = self::calcular($gateId);
            $p = Db::conexion();
            $p->prepare("INSERT INTO tbl_2_m10_base(codigo,descripcion,estatus_id,contenedor_id,naviera_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m10' AND nombre='Calculado'),?,?,?)")->execute([
                'DEM-' . strtoupper(bin2hex(random_bytes(5))),
                'Almacenamiento ' . $entrada['numero'],
                (int) $entrada['contenedor_id'],
                (int) $entrada['naviera_id'],
                json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
            $id = (int) $p->lastInsertId();
            $p->prepare('INSERT INTO rel_2_m10_entidad(m10_id,usuario_id) VALUES(?,?)')->execute([$id, Auth::usuario()['id']]);
            Auditoria::registrar('calcular_demora', 'tbl_2_m10_base', $id, null, self::buscar($id));
            return $id;
        });
    }

    public static function recalcular(int $id): void
    {
        Permisos::exigir('m10', 'editar');
        self::contexto();
        Db::transaccion(function () use ($id): void {
            $antes = self::buscar($id);
            if ($antes['estado'] !== 'Calculado') {
                throw new \DomainException('Un cobro facturado o anulado no se recalcula.');
            }
            $datos = self::calcular((int) $antes['datos']['gate_entrada_id']);
            Db::conexion()->prepare('UPDATE tbl_2_m10_base SET datos_json=? WHERE id=?')->execute([json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            Auditoria::registrar('recalcular_demora', 'tbl_2_m10_base', $id, $antes, self::buscar($id));
        });
    }

    public static function anular(int $id, string $motivo): void
    {
        Permisos::exigir('m10', 'borrar');
        self::contexto();
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 500) {
            throw new \InvalidArgumentException('Indique un motivo de 5 a 500 caracteres.');
        }
        Db::transaccion(function () use ($id, $motivo): void {
            $antes = self::buscar($id);
            if ($antes['estado'] === 'Anulado') {
                throw new \DomainException('El cobro ya está anulado.');
            }
            if (\App\Modulos\M09Tasas\CargosCarga::facturaVigente('almacenamiento', $id) !== null) {
                throw new \DomainException('Anule primero la factura M09 que contiene este almacenamiento.');
            }
            $datos = $antes['datos'];
            $datos['motivo_anulacion'] = $motivo;
            $datos['anulado_en'] = gmdate(DATE_ATOM);
            Db::conexion()->prepare("UPDATE tbl_2_m10_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m10' AND nombre='Anulado'),datos_json=? WHERE id=?")->execute([json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            Auditoria::registrar('anular_demora', 'tbl_2_m10_base', $id, $antes, self::buscar($id));
        });
    }

    public static function listar(int $pagina = 1): array
    {
        Permisos::exigir('m10', 'ver');
        $s = Db::conexion()->prepare('SELECT id FROM tbl_2_m10_base ORDER BY id DESC LIMIT 21 OFFSET ?');
        $s->bindValue(1, (max(1, $pagina) - 1) * 20, \PDO::PARAM_INT);
        $s->execute();
        return array_map(fn($id) => self::buscar((int) $id), $s->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function entradas(): array
    {
        Permisos::exigir('m10', 'crear');
        $s = Db::conexion()->query("SELECT g.id,c.numero FROM tbl_2_m5_base g JOIN tbl_2_estatus e ON e.id=g.estatus_id AND e.modulo='m05' AND e.nombre='Registrado' JOIN tbl_2_contenedores c ON c.id=g.contenedor_id AND c.naviera_id IS NOT NULL WHERE json_extract(g.datos_json,'\$.tipo')='entrada' ORDER BY g.id DESC LIMIT 500");
        return array_values(array_filter($s->fetchAll(), fn($f) => !self::activa((int) $f['id'])));
    }
}
