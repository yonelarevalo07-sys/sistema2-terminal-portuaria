<?php

namespace App\Modulos\M20Tiempos;

use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Config;
use App\Nucleo\Contexto;
use App\Nucleo\Db;
use App\Nucleo\Permisos;
use App\Nucleo\RutaNoEncontrada;

class Reglas
{
    public static function minutos(string $inicio,string $fin):int {
        $a=new \DateTimeImmutable($inicio);$b=new \DateTimeImmutable($fin);$segundos=$b->getTimestamp()-$a->getTimestamp();
        if($segundos<0||$segundos>366*86400)throw new \DomainException('Intervalo de tiempo inválido.');
        return intdiv($segundos+30,60);
    }
    public static function resumen(array $filas,int $meta):array {
        if($meta<1)throw new \InvalidArgumentException('Meta inválida.');
        $n=count($filas);$suma=array_sum(array_column($filas,'minutos'));$dentro=0;
        foreach($filas as $f)if($f['minutos']<=$meta)$dentro++;
        return ['cantidad'=>$n,'promedio_minutos'=>$n?round($suma/$n,1):null,'porcentaje_meta'=>$n?round($dentro*100/$n,1):null];
    }
}

class Modelo
{
    private static function buscar(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT b.*,e.nombre AS estado FROM tbl_2_m20_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m20' WHERE b.id=?");
        $s->execute([$id]);
        $f = $s->fetch();
        if (!$f) {
            throw new RutaNoEncontrada('Medición inexistente.');
        }
        $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($f['datos_json']);
        return $f;
    }

    public static function obtener(int $id): array
    {
        Permisos::exigir('m20', 'ver');
        return self::buscar($id);
    }

    private static function contexto(): void
    {
        if (Contexto::modulo() !== 'm20') {
            throw new \LogicException('Contexto de tiempos incorrecto.');
        }
    }

    private static function metas(): array
    {
        $c = Db::conexion()->query('SELECT parametro,valor FROM tbl_2_m20_config')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $camion = filter_var($c['meta_minutos_camion'] ?? null, FILTER_VALIDATE_INT);
        $buque = filter_var($c['meta_horas_buque'] ?? null, FILTER_VALIDATE_INT);
        if ($camion === false || $buque === false || $camion < 1 || $buque < 1 || $buque > 1000) {
            throw new \RuntimeException('Metas de tiempo inválidas.');
        }
        return ['camion' => $camion, 'buque' => $buque * 60];
    }

    private static function candidatos(): array
    {
        $p = Db::conexion();
        $filas = [];
        $entradas = $p->query("SELECT g.id AS gate_id,g.contenedor_id,m.id AS movimiento_id,m.detalle_json FROM tbl_2_m5_base g JOIN tbl_2_estatus e ON e.id=g.estatus_id AND e.modulo='m05' AND e.nombre='Registrado' JOIN tbl_2_movimientos m ON m.contenedor_id=g.contenedor_id AND m.modulo='m05' AND m.tipo_evento='gate_entrada' AND CAST(json_extract(m.detalle_json,'\$.gate_id') AS INTEGER)=g.id WHERE json_extract(g.datos_json,'\$.tipo')='entrada'")->fetchAll();
        $salida = $p->prepare("SELECT m.id,m.detalle_json FROM tbl_2_movimientos m JOIN tbl_2_m5_base g ON g.id=CAST(json_extract(m.detalle_json,'\$.gate_id') AS INTEGER) JOIN tbl_2_estatus e ON e.id=g.estatus_id AND e.modulo='m05' AND e.nombre='Registrado' WHERE m.contenedor_id=? AND m.modulo='m05' AND m.tipo_evento='gate_salida' AND m.id>? ORDER BY m.id LIMIT 1");
        $mar = $p->prepare("SELECT count(*) FROM tbl_2_movimientos WHERE contenedor_id=? AND modulo='m04' AND tipo_evento IN ('buque_carga','buque_descarga') AND CAST(json_extract(detalle_json,'\$.presencia_version') AS INTEGER)=1 AND id>? AND id<?");
        foreach ($entradas as $e) {
            $salida->execute([$e['contenedor_id'], $e['movimiento_id']]);
            $s = $salida->fetch();
            if (!$s) {
                continue;
            }
            $mar->execute([$e['contenedor_id'], $e['movimiento_id'], $s['id']]);
            if ((int) $mar->fetchColumn() > 0) {
                continue;
            }
            $d = json_decode($e['detalle_json'], true, 512, JSON_THROW_ON_ERROR);
            $fin = json_decode($s['detalle_json'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_string($d['fecha_hora'] ?? null) || !is_string($fin['fecha_hora'] ?? null)) {
                continue;
            }
            $filas[] = [
                'tipo' => 'camion',
                'referencia_id' => (int) $e['gate_id'],
                'inicio' => $d['fecha_hora'],
                'fin' => $fin['fecha_hora'],
                'minutos' => Reglas::minutos($d['fecha_hora'], $fin['fecha_hora']),
                'gate_entrada_id' => (int) $e['gate_id'],
                'gate_salida_id' => (int) $fin['gate_id'],
                'vigente' => true,
            ];
        }
        $visitas = $p->query("SELECT v.id,v.datos_json FROM tbl_2_m4_base v JOIN tbl_2_estatus e ON e.id=v.estatus_id AND e.modulo='m04' AND e.nombre='Zarpó'")->fetchAll();
        foreach ($visitas as $v) {
            $d = json_decode($v['datos_json'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_string($d['ata'] ?? null) || !is_string($d['atd'] ?? null)) {
                continue;
            }
            $filas[] = [
                'tipo' => 'buque',
                'referencia_id' => (int) $v['id'],
                'inicio' => $d['ata'],
                'fin' => $d['atd'],
                'minutos' => Reglas::minutos($d['ata'], $d['atd']),
                'vigente' => true,
            ];
        }
        return $filas;
    }

    public static function sincronizar(): array
    {
        Permisos::exigir('m20', 'crear');
        self::contexto();
        return Db::transaccion(function (): array {
            $p = Db::conexion();
            $visto = [];
            $nuevas = 0;
            $cambios = 0;
            $buscar = $p->prepare("SELECT id FROM tbl_2_m20_base WHERE json_extract(datos_json,'\$.tipo')=? AND CAST(json_extract(datos_json,'\$.referencia_id') AS INTEGER)=?");
            foreach (self::candidatos() as $d) {
                $clave = $d['tipo'] . ':' . $d['referencia_id'];
                $visto[$clave] = true;
                $buscar->execute([$d['tipo'], $d['referencia_id']]);
                $id = $buscar->fetchColumn();
                $json = json_encode($d, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                if ($id === false) {
                    $p->prepare("INSERT INTO tbl_2_m20_base(codigo,descripcion,estatus_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m20' AND nombre='Calculada'),?)")->execute(['TAT-' . strtoupper(bin2hex(random_bytes(5))), 'Tiempo ' . $d['tipo'] . ' #' . $d['referencia_id'], $json]);
                    $id = (int) $p->lastInsertId();
                    $p->prepare('INSERT INTO rel_2_m20_entidad(m20_id,usuario_id) VALUES(?,?)')->execute([$id, Auth::usuario()['id']]);
                    Auditoria::registrar('calcular_tiempo', 'tbl_2_m20_base', $id, null, self::buscar($id));
                    $nuevas++;
                } else {
                    $antes = self::buscar((int) $id);
                    if ($antes['datos'] != $d) {
                        $p->prepare("UPDATE tbl_2_m20_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m20' AND nombre='Recalculada'),datos_json=? WHERE id=?")->execute([$json, $id]);
                        Auditoria::registrar('recalcular_tiempo', 'tbl_2_m20_base', (int) $id, $antes, self::buscar((int) $id));
                        $cambios++;
                    }
                }
            }
            foreach ($p->query('SELECT id FROM tbl_2_m20_base')->fetchAll(\PDO::FETCH_COLUMN) as $id) {
                $antes = self::buscar((int) $id);
                $clave = $antes['datos']['tipo'] . ':' . $antes['datos']['referencia_id'];
                if (isset($visto[$clave]) || !($antes['datos']['vigente'] ?? true)) {
                    continue;
                }
                $d = $antes['datos'];
                $d['vigente'] = false;
                $p->prepare("UPDATE tbl_2_m20_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m20' AND nombre='Recalculada'),datos_json=? WHERE id=?")->execute([json_encode($d, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
                Auditoria::registrar('invalidar_tiempo', 'tbl_2_m20_base', (int) $id, $antes, self::buscar((int) $id));
                $cambios++;
            }
            return ['nuevas' => $nuevas, 'cambios' => $cambios];
        });
    }

    /** Se ejecuta dentro de la anulación Gate para no dejar una medición vigente sin origen. */
    public static function invalidarPaso(int $paso): void
    {
        $p = Db::conexion();
        $s = $p->prepare("SELECT id FROM tbl_2_m20_base WHERE json_extract(datos_json,'\$.tipo')='camion' AND (CAST(json_extract(datos_json,'\$.gate_entrada_id') AS INTEGER)=? OR CAST(json_extract(datos_json,'\$.gate_salida_id') AS INTEGER)=?)");
        $s->execute([$paso, $paso]);
        foreach ($s->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            $antes = self::buscar((int) $id);
            if (!($antes['datos']['vigente'] ?? true)) {
                continue;
            }
            $d = $antes['datos'];
            $d['vigente'] = false;
            $p->prepare("UPDATE tbl_2_m20_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m20' AND nombre='Recalculada'),datos_json=? WHERE id=?")->execute([json_encode($d, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            Auditoria::registrar('invalidar_tiempo', 'tbl_2_m20_base', (int) $id, $antes, self::buscar((int) $id));
        }
    }

    public static function listar(int $pagina = 1): array
    {
        Permisos::exigir('m20', 'ver');
        $s = Db::conexion()->prepare('SELECT id FROM tbl_2_m20_base ORDER BY id DESC LIMIT 21 OFFSET ?');
        $s->bindValue(1, (max(1, $pagina) - 1) * 20, \PDO::PARAM_INT);
        $s->execute();
        return array_map(fn($id) => self::buscar((int) $id), $s->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function tablero(): array
    {
        Permisos::exigir('m20', 'ver');
        $metas = self::metas();
        $zona = new \DateTimeZone((string) Config::get('zona_horaria', 'America/Lima'));
        $hoy = (new \DateTimeImmutable('now', $zona))->setTime(0, 0);
        $semana = $hoy->modify('-6 days');
        $grupos = ['camion' => ['hoy' => [], 'semana' => []], 'buque' => ['hoy' => [], 'semana' => []]];
        $serie = [];
        for ($i = 0; $i < 7; $i++) {
            $serie[$semana->modify('+' . $i . ' days')->format('Y-m-d')] = 0;
        }
        foreach (Db::conexion()->query('SELECT datos_json FROM tbl_2_m20_base') as $f) {
            $d = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
            if (!($d['vigente'] ?? true) || !isset($grupos[$d['tipo']])) {
                continue;
            }
            $fecha = (new \DateTimeImmutable($d['fin']))->setTimezone($zona)->setTime(0, 0);
            $dia = $fecha->format('Y-m-d');
            if ($fecha >= $semana && $fecha <= $hoy) {
                $grupos[$d['tipo']]['semana'][] = $d;
                $serie[$dia]++;
            }
            if ($fecha == $hoy) {
                $grupos[$d['tipo']]['hoy'][] = $d;
            }
        }
        $resumen = [];
        foreach ($grupos as $tipo => $periodos) {
            foreach ($periodos as $periodo => $filas) {
                $resumen[$tipo][$periodo] = Reglas::resumen($filas, $metas[$tipo]);
            }
        }
        return ['resumen' => $resumen, 'serie' => $serie, 'metas' => $metas];
    }
}
