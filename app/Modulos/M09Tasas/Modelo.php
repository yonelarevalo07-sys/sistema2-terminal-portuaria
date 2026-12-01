<?php

namespace App\Modulos\M09Tasas;

use App\Modulos\M06Reefer\Reglas as Reefer;
use App\Modulos\M10Demoras\Modelo as Demoras;
use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Contexto;
use App\Nucleo\Db;
use App\Nucleo\Permisos;
use App\Nucleo\RutaNoEncontrada;

/** Los cargos se vinculan expresamente a una factura; nunca por coincidencia de fechas o contenedor. */
final class CargosCarga
{
    public static function tarifa(): array
    {
        Permisos::exigir('m09', 'ver');
        $c = Db::conexion()->query("SELECT parametro,valor,version FROM tbl_2_m9_config WHERE parametro LIKE 'tarifa_reefer_%'")->fetchAll();
        $r = [];
        foreach ($c as $f) {
            $r[$f['parametro']] = $f;
        }
        $v = $r['tarifa_reefer_centavos_kwh']['valor'] ?? null;
        if (filter_var($v, FILTER_VALIDATE_INT) === false || (int) $v < 0 || (int) $v > 100000) {
            throw new \DomainException('Configure una tarifa válida de energía Reefer.');
        }
        return [
            'centavos' => (int) $v,
            'version' => (int) $r['tarifa_reefer_centavos_kwh']['version'],
            'fuente' => $r['tarifa_reefer_fuente']['valor'] ?? '',
            'referencia' => $r['tarifa_reefer_referencia']['valor'] ?? 'Tarifa oficial del terminal',
        ];
    }

    public static function facturaVigente(string $tipo, int $id, ?int $excepto = null): ?string
    {
        $s = Db::conexion()->prepare("SELECT b.codigo FROM tbl_2_m9_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m09' AND e.nombre='Emitida' WHERE b.id<>? AND EXISTS(SELECT 1 FROM json_each(b.datos_json,'\$.cargos_carga') c WHERE json_extract(c.value,'\$.tipo')=? AND CAST(json_extract(c.value,'\$.id') AS INTEGER)=?) LIMIT 1");
        $s->execute([$excepto ?? 0, $tipo, $id]);
        $v = $s->fetchColumn();
        return $v === false ? null : (string) $v;
    }

    public static function referencias(array $almacenamiento, array $reefer): array
    {
        $r = [];
        foreach (['almacenamiento' => $almacenamiento, 'reefer' => $reefer] as $tipo => $ids) {
            foreach ($ids as $id) {
                if (!is_string($id) && !is_int($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
                    throw new \InvalidArgumentException('Seleccione cargos válidos.');
                }
                $r[$tipo . ':' . $id] = ['tipo' => $tipo, 'id' => (int) $id];
            }
        }
        return array_values($r);
    }

    public static function calcular(int $naviera, array $referencias, ?int $factura = null): array
    {
        $conceptos = [];
        $vistos = [];
        foreach ($referencias as $r) {
            $tipo = $r['tipo'] ?? '';
            $id = (int) ($r['id'] ?? 0);
            if (!in_array($tipo, ['almacenamiento', 'reefer'], true) || $id < 1) {
                throw new \InvalidArgumentException('Cargo de carga inválido.');
            }
            if (isset($vistos[$tipo . ':' . $id])) {
                throw new \DomainException('No repita un cargo en la factura.');
            }
            $vistos[$tipo . ':' . $id] = true;
            if ($otra = self::facturaVigente($tipo, $id, $factura)) {
                throw new \DomainException('El cargo ya está incluido en la factura ' . $otra . '.');
            }
            if ($tipo === 'almacenamiento') {
                $f = Demoras::paraLiquidacion($id);
                if ((int) $f['naviera_id'] !== $naviera) {
                    throw new \DomainException('El almacenamiento pertenece a otra naviera.');
                }
                $conceptos[] = [
                    'concepto' => 'Almacenamiento · ' . $f['codigo'],
                    'cantidad' => 1,
                    'unidad' => 'cobro',
                    'tarifa_centavos' => (int) $f['datos']['total_centavos'],
                    'subtotal_centavos' => (int) $f['datos']['total_centavos'],
                    'fuente' => ['tipo' => $tipo, 'id' => $id, 'codigo' => $f['codigo'], 'datos' => $f['datos']],
                ];
            } else {
                $s = Db::conexion()->prepare("SELECT b.id,b.codigo,b.datos_json,e.nombre AS estado,c.numero,c.naviera_id FROM tbl_2_m6_base b JOIN tbl_2_contenedores c ON c.id=b.contenedor_id JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m06' WHERE b.id=?");
                $s->execute([$id]);
                $f = $s->fetch();
                if (!$f || (int) $f['naviera_id'] !== $naviera) {
                    throw new \DomainException('La conexión Reefer no pertenece a la naviera de la factura.');
                }
                $d = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
                $m = Reefer::medicion($d);
                if ($f['estado'] !== 'Desconectado' || $m['estado'] !== 'completa') {
                    throw new \DomainException('La conexión ' . $f['codigo'] . ' necesita medición completa y desconexión antes de facturar.');
                }
                $t = self::tarifa();
                $conceptos[] = [
                    'concepto' => 'Energía Reefer · ' . $f['codigo'] . ' · ' . $f['numero'],
                    'cantidad' => $m['kwh'],
                    'unidad' => 'kWh',
                    'tarifa_centavos' => $t['centavos'],
                    'subtotal_centavos' => Reglas::energiaCentavos($m['kwh'], $t['centavos']),
                    'fuente' => [
                        'tipo' => $tipo,
                        'id' => $id,
                        'codigo' => $f['codigo'],
                        'conectado_en' => $d['conectado_en'],
                        'desconectado_en' => $d['desconectado_en'],
                        'medidor' => $d['medidor'],
                        'tarifa' => $t,
                    ],
                ];
            }
        }
        return $conceptos;
    }

    public static function opciones(int $naviera, ?int $factura = null): array
    {
        Permisos::exigir('m09', 'ver');
        $r = [];
        foreach (['almacenamiento' => ['tbl_2_m10_base', 'm10'], 'reefer' => ['tbl_2_m6_base', 'm06']] as $tipo => [$tabla, $modulo]) {
            $s = Db::conexion()->prepare("SELECT b.id,b.codigo,c.numero FROM {$tabla} b JOIN tbl_2_contenedores c ON c.id=b.contenedor_id JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo=? WHERE c.naviera_id=? AND e.nombre NOT IN ('Anulado','Anulada') ORDER BY b.id DESC");
            $s->execute([$modulo, $naviera]);
            foreach ($s->fetchAll() as $f) {
                $error = null;
                try {
                    self::calcular($naviera, [['tipo' => $tipo, 'id' => (int) $f['id']]], $factura);
                } catch (\DomainException $e) {
                    $error = $e->getMessage();
                }
                $r[] = $f + ['tipo' => $tipo, 'error' => $error];
            }
        }
        return $r;
    }
}

class Reglas
{
    public static function energiaCentavos(float $kwh,int $tarifa):int {
        if(!is_finite($kwh)||$kwh<0||$kwh>99999999||$tarifa<0||$tarifa>100000)throw new \InvalidArgumentException('Consumo o tarifa de energía inválidos.');
        $miles=(int)round($kwh*1000);return intdiv($miles*$tarifa+500,1000);
    }
    public static function muellajeCentavos(string $eslora,string $ata,string $atd,int $tarifa):int {
        if(!preg_match('/^(\d{1,4})(?:\.(\d{1,3}))?$/D',$eslora,$m)||(int)$m[1]<1||$tarifa<0)throw new \InvalidArgumentException('Eslora o tarifa de muellaje inválida.');
        $milimetros=(int)$m[1]*1000+(int)str_pad($m[2]??'',3,'0');
        $inicio=new \DateTimeImmutable($ata);$fin=new \DateTimeImmutable($atd);$segundos=$fin->getTimestamp()-$inicio->getTimestamp();
        if($segundos<0||$segundos>366*86400)throw new \DomainException('El intervalo real de atraque es inválido.');
        if($segundos>0&&$tarifa>0&&$milimetros>intdiv(PHP_INT_MAX,$segundos*$tarifa))throw new \DomainException('El importe de muellaje excede el límite admitido.');
        $numerador=$milimetros*$segundos*$tarifa;$denominador=1000*3600;
        return intdiv($numerador+intdiv($denominador,2),$denominador);
    }
    public static function movimientos(array $secuencia):int {
        $n=0;foreach($secuencia as $paso)if(($paso['estado']??'Pendiente')==='Completada')$n++;
        return $n;
    }
    /** Remolque prorrateado por segundo: remolcadores × horas del servicio × tarifa por remolcador-hora, redondeado una vez. */
    public static function remolqueCentavos(int $remolcadores,string $inicio,string $fin,int $tarifa):int {
        if($remolcadores<1||$remolcadores>3||$tarifa<0)throw new \InvalidArgumentException('Remolcadores o tarifa de remolque inválidos.');
        $segundos=(new \DateTimeImmutable($fin))->getTimestamp()-(new \DateTimeImmutable($inicio))->getTimestamp();
        if($segundos<=0||$segundos>7*86400)throw new \DomainException('El intervalo del servicio de remolque es inválido.');
        return intdiv($remolcadores*$segundos*$tarifa+1800,3600);
    }
}

class Modelo
{
    private static function buscar(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT b.*,n.nombre AS naviera,e.nombre AS estado FROM tbl_2_m9_base b JOIN tbl_2_navieras n ON n.id=b.naviera_id JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m09' WHERE b.id=?");
        $s->execute([$id]);
        $f = $s->fetch();
        if (!$f) {
            throw new RutaNoEncontrada('Liquidación inexistente.');
        }
        $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($f['datos_json']);
        return $f;
    }

    public static function obtener(int $id): array
    {
        Permisos::exigir('m09', 'ver');
        return self::buscar($id);
    }

    private static function contexto(): void
    {
        if (Contexto::modulo() !== 'm09') {
            throw new \LogicException('Contexto de tasas incorrecto.');
        }
    }

    private static function tarifa(string $parametro): int
    {
        $s = Db::conexion()->prepare('SELECT valor FROM tbl_2_m9_config WHERE parametro=?');
        $s->execute([$parametro]);
        $v = $s->fetchColumn();
        if (filter_var($v, FILTER_VALIDATE_INT) === false || (int) $v < 0 || (int) $v > 100000000) {
            throw new \RuntimeException('Tarifa de tasas inválida.');
        }
        return (int) $v;
    }

    private static function visita(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT v.codigo,v.datos_json,b.eslora,b.naviera_id,e.nombre AS estado FROM tbl_2_m4_base v JOIN tbl_2_buques b ON b.id=v.buque_id JOIN tbl_2_estatus e ON e.id=v.estatus_id AND e.modulo='m04' WHERE v.id=?");
        $s->execute([$id]);
        $v = $s->fetch();
        if (!$v) {
            throw new \InvalidArgumentException('Visita inexistente.');
        }
        $v['datos'] = json_decode($v['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        if ($v['estado'] !== 'Zarpó' || empty($v['datos']['ata']) || empty($v['datos']['atd']) || $v['naviera_id'] === null) {
            throw new \DomainException('La visita debe haber zarpado y tener ATA, ATD y naviera.');
        }
        return $v;
    }

    private static function calcular(int $visitaId, array $v, array $cargos = [], ?int $factura = null): array
    {
        $muelle = self::tarifa('tarifa_muellaje_centavos_metro_hora');
        $movimiento = self::tarifa('tarifa_movimiento_contenedor_centavos');
        $ata = $v['datos']['ata'];
        $atd = $v['datos']['atd'];
        $segundos = (new \DateTimeImmutable($atd))->getTimestamp() - (new \DateTimeImmutable($ata))->getTimestamp();
        $cantidad = Reglas::movimientos($v['datos']['secuencia'] ?? []);
        $subtotalMuelle = Reglas::muellajeCentavos((string) $v['eslora'], $ata, $atd, $muelle);
        $conceptos = [
            [
                'concepto' => 'Muellaje',
                'cantidad' => round((float) $v['eslora'] * $segundos / 3600, 3),
                'unidad' => 'metro-hora',
                'tarifa_centavos' => $muelle,
                'subtotal_centavos' => $subtotalMuelle,
                'eslora_m' => (string) $v['eslora'],
                'segundos_atracado' => $segundos,
            ],
            [
                'concepto' => 'Movimientos de contenedor',
                'cantidad' => $cantidad,
                'unidad' => 'movimiento',
                'tarifa_centavos' => $movimiento,
                'subtotal_centavos' => $cantidad * $movimiento,
            ],
        ];
        // Servicios marítimos M15 realizados para la visita: practicaje por servicio y remolque por remolcador-hora.
        $s = Db::conexion()->prepare("SELECT b.codigo,b.datos_json FROM tbl_2_m15_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m15' AND e.nombre='Realizado' WHERE CAST(json_extract(b.datos_json,'\$.visita_id') AS INTEGER)=? ORDER BY b.id");
        $s->execute([$visitaId]);
        $servicios = array_map(fn($f) => ['codigo' => $f['codigo']] + json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR), $s->fetchAll());
        if ($servicios) {
            $practico = self::tarifa('tarifa_practicaje_servicio_centavos');
            $remolque = self::tarifa('tarifa_remolcador_hora_centavos');
            $conceptos[] = [
                'concepto' => 'Practicaje',
                'cantidad' => count($servicios),
                'unidad' => 'servicio',
                'tarifa_centavos' => $practico,
                'subtotal_centavos' => count($servicios) * $practico,
                'servicios' => array_column($servicios, 'codigo'),
            ];
            $horas = 0.0;
            $subRem = 0;
            foreach ($servicios as $sv) {
                $n = count($sv['remolcadores']);
                $subRem += Reglas::remolqueCentavos($n, $sv['inicio'], $sv['fin'], $remolque);
                $horas += $n * ((new \DateTimeImmutable($sv['fin']))->getTimestamp() - (new \DateTimeImmutable($sv['inicio']))->getTimestamp()) / 3600;
            }
            $conceptos[] = [
                'concepto' => 'Remolque',
                'cantidad' => round($horas, 3),
                'unidad' => 'remolcador-hora',
                'tarifa_centavos' => $remolque,
                'subtotal_centavos' => $subRem,
            ];
        }
        $conceptos = array_merge($conceptos, CargosCarga::calcular((int) $v['naviera_id'], $cargos, $factura));
        return [
            'visita_id' => $visitaId,
            'conceptos' => $conceptos,
            'cargos_carga' => $cargos,
            'total_centavos' => array_sum(array_column($conceptos, 'subtotal_centavos')),
            'moneda' => 'USD',
            'ata' => $ata,
            'atd' => $atd,
        ];
    }

    private static function activa(int $visitaId): bool
    {
        $s = Db::conexion()->prepare("SELECT 1 FROM tbl_2_m9_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m09' AND e.nombre<>'Anulada' WHERE CAST(json_extract(b.datos_json,'\$.visita_id') AS INTEGER)=? LIMIT 1");
        $s->execute([$visitaId]);
        return (bool) $s->fetchColumn();
    }

    public static function crear(int $visitaId): int
    {
        Permisos::exigir('m09', 'crear');
        self::contexto();
        return Db::transaccion(function () use ($visitaId): int {
            $v = self::visita($visitaId);
            if (self::activa($visitaId)) {
                throw new \DomainException('La visita ya tiene una liquidación activa.');
            }
            $datos = self::calcular($visitaId, $v);
            $p = Db::conexion();
            $p->prepare("INSERT INTO tbl_2_m9_base(codigo,descripcion,estatus_id,naviera_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m09' AND nombre='Borrador'),?,?)")->execute([
                'TAS-' . strtoupper(bin2hex(random_bytes(5))),
                'Liquidación ' . $v['codigo'],
                (int) $v['naviera_id'],
                json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
            $id = (int) $p->lastInsertId();
            $p->prepare('INSERT INTO rel_2_m9_entidad(m9_id,usuario_id) VALUES(?,?)')->execute([$id, Auth::usuario()['id']]);
            Auditoria::registrar('crear_liquidacion', 'tbl_2_m9_base', $id, null, self::buscar($id));
            return $id;
        });
    }

    public static function guardarCargos(int $id, array $almacenamiento, array $reefer): void
    {
        Permisos::exigir('m09', 'editar');
        self::contexto();
        $referencias = CargosCarga::referencias($almacenamiento, $reefer);
        Db::transaccion(function () use ($id, $referencias) {
            $antes = self::buscar($id);
            if ($antes['estado'] !== 'Borrador') {
                throw new \DomainException('Solo se cambian cargos de una factura en Borrador.');
            }
            $v = self::visita((int) $antes['datos']['visita_id']);
            if ((int) $v['naviera_id'] !== (int) $antes['naviera_id']) {
                throw new \DomainException('La naviera de la visita cambió.');
            }
            $datos = self::calcular((int) $antes['datos']['visita_id'], $v, $referencias, $id);
            Db::conexion()->prepare('UPDATE tbl_2_m9_base SET datos_json=? WHERE id=?')->execute([json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            Auditoria::registrar('vincular_cargos_factura', 'tbl_2_m9_base', $id, $antes, self::buscar($id));
        });
    }

    public static function configurarEnergia(string $valor): void
    {
        Permisos::exigir('admin', 'editar');
        self::contexto();
        if (filter_var($valor, FILTER_VALIDATE_INT) === false || (int) $valor < 0 || (int) $valor > 100000) {
            throw new \InvalidArgumentException('Indique la tarifa en centavos de USD por kWh.');
        }
        Db::transaccion(function () use ($valor) {
            $p = Db::conexion();
            $a = $p->query("SELECT * FROM tbl_2_m9_config WHERE parametro='tarifa_reefer_centavos_kwh'")->fetch();
            if (!$a) {
                throw new \DomainException('Aplique las migraciones pendientes.');
            }
            $p->prepare('UPDATE tbl_2_m9_config SET valor=?,version=version+1 WHERE id=?')->execute([$valor, $a['id']]);
            Auditoria::registrar('tarifa_oficial_energia', 'tbl_2_m9_config', (int) $a['id'], $a, ['valor' => $valor]);
        });
    }

    public static function emitir(int $id): void
    {
        Permisos::exigir('m09', 'editar');
        self::contexto();
        Db::transaccion(function () use ($id): void {
            $antes = self::buscar($id);
            if ($antes['estado'] !== 'Borrador') {
                throw new \DomainException('Solo se emite un borrador.');
            }
            $v = self::visita((int) $antes['datos']['visita_id']);
            if ((int) $v['naviera_id'] !== (int) $antes['naviera_id']) {
                throw new \DomainException('La naviera de la visita cambió.');
            }
            $datos = self::calcular((int) $antes['datos']['visita_id'], $v, $antes['datos']['cargos_carga'] ?? [], $id);
            $datos['emitida_en'] = gmdate(DATE_ATOM);
            $datos['emitida_por'] = Auth::usuario()['id'];
            foreach ($datos['cargos_carga'] as $c) {
                if ($c['tipo'] === 'almacenamiento') {
                    \App\Modulos\M10Demoras\Modelo::marcarLiquidacion($c['id'], $id);
                }
            }
            Db::conexion()->prepare("UPDATE tbl_2_m9_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m09' AND nombre='Emitida'),datos_json=? WHERE id=?")->execute([json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            Auditoria::registrar('emitir_liquidacion', 'tbl_2_m9_base', $id, $antes, self::buscar($id));
        });
    }

    public static function anular(int $id, string $motivo): void
    {
        Permisos::exigir('m09', 'borrar');
        self::contexto();
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 500) {
            throw new \InvalidArgumentException('Indique un motivo de 5 a 500 caracteres.');
        }
        Db::transaccion(function () use ($id, $motivo): void {
            $antes = self::buscar($id);
            if ($antes['estado'] === 'Anulada') {
                throw new \DomainException('La liquidación ya está anulada.');
            }
            $datos = $antes['datos'];
            $datos['motivo_anulacion'] = $motivo;
            $datos['anulada_en'] = gmdate(DATE_ATOM);
            Db::conexion()->prepare("UPDATE tbl_2_m9_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m09' AND nombre='Anulada'),datos_json=? WHERE id=?")->execute([json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            Auditoria::registrar('anular_liquidacion', 'tbl_2_m9_base', $id, $antes, self::buscar($id));
        });
    }

    public static function listar(int $pagina = 1): array
    {
        Permisos::exigir('m09', 'ver');
        $s = Db::conexion()->prepare('SELECT id FROM tbl_2_m9_base ORDER BY id DESC LIMIT 21 OFFSET ?');
        $s->bindValue(1, (max(1, $pagina) - 1) * 20, \PDO::PARAM_INT);
        $s->execute();
        return array_map(fn($id) => self::buscar((int) $id), $s->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function visitas(): array
    {
        Permisos::exigir('m09', 'crear');
        $s = Db::conexion()->query("SELECT v.id,v.codigo FROM tbl_2_m4_base v JOIN tbl_2_estatus e ON e.id=v.estatus_id AND e.modulo='m04' AND e.nombre='Zarpó' ORDER BY v.id DESC");
        return array_values(array_filter($s->fetchAll(), fn($v) => !self::activa((int) $v['id'])));
    }
}
