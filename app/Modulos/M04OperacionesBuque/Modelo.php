<?php

namespace App\Modulos\M04OperacionesBuque;

use App\Modulos\M01Estiba\Modelo as Estiba;
use App\Modulos\M02Patio\Modelo as Patio;
use App\Modulos\M13Pbip\Reglas as Pbip;
use App\Modulos\M14Batimetria\Reglas as Batimetria;
use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Contexto;
use App\Nucleo\Db;
use App\Nucleo\Movimientos;
use App\Nucleo\Permisos;
use App\Nucleo\Presencia;
use App\Nucleo\RutaNoEncontrada;
use App\Nucleo\Validador;

/** Declaración de carga de llegada, separada de las maniobras que se van a ejecutar. */
class Manifiesto
{
    private static function cambiar(int $id, int $revision, callable $cambio): void
    {
        Permisos::exigir('m04', 'editar');
        Modelo::exigirPlanificador();
        if (Contexto::modulo() !== 'm04') {
            throw new \LogicException('Contexto de operaciones incorrecto.');
        }
        Db::transaccion(function () use ($id, $revision, $cambio) {
            $antes = Modelo::obtener($id);
            $datos = $antes['datos'];
            $m = $datos['manifiesto'] ?? ['estado' => 'Borrador', 'revision' => 0, 'contenedores' => []];
            if (!in_array($antes['estado'], ['Programada', 'Atracada'], true)) {
                throw new \DomainException('El manifiesto se prepara antes de iniciar las operaciones.');
            }
            if ($m['estado'] !== 'Borrador') {
                throw new \DomainException('El manifiesto confirmado es inmutable.');
            }
            if ($m['revision'] !== $revision) {
                throw new \DomainException('El manifiesto cambió en otra sesión. Recargue la página.');
            }
            $cambio($m, $antes);
            $m['revision'] = $revision + 1;
            $datos['manifiesto'] = $m;
            Db::conexion()->prepare('UPDATE tbl_2_m4_base SET datos_json=? WHERE id=?')->execute([json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            Auditoria::registrar(
                $m['estado'] === 'Confirmado' ? 'confirmar_manifiesto' : 'editar_manifiesto',
                'tbl_2_m4_base',
                $id,
                $antes,
                Modelo::obtener($id)
            );
        });
    }

    public static function agregar(int $id, int $contenedor, int $revision): void
    {
        if ($contenedor < 1) {
            throw new \InvalidArgumentException('Seleccione un contenedor válido.');
        }
        self::cambiar(
            $id,
            $revision,
            function (&$m, $visita) use ($contenedor) {
                if (count($m['contenedores']) >= 500) {
                    throw new \DomainException('El manifiesto admite hasta 500 contenedores.');
                }
                if (in_array($contenedor, $m['contenedores'], true)) {
                    throw new \DomainException('El contenedor ya está declarado en este manifiesto.');
                }
                $s = Db::conexion()->prepare('SELECT id FROM tbl_2_contenedores WHERE id=?');
                $s->execute([$contenedor]);
                if (!$s->fetch()) {
                    throw new \InvalidArgumentException('Contenedor inexistente.');
                }
                \App\Modulos\M01Estiba\Modelo::exigirCambioCompatible((int) $visita['id'], $contenedor, 'agregar_manifiesto');
                $m['contenedores'][] = $contenedor;
            }
        );
    }

    /** Añade hasta 200 contenedores y revierte el lote completo ante un error. */
    public static function agregarVarios(int $id, array $contenedores, int $revision): void
    {
        Permisos::exigir('m04', 'editar');
        Modelo::exigirPlanificador();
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
                throw new \InvalidArgumentException('No repita un contenedor en la selección.');
            }
            $ids[$contenedor] = $contenedor;
        }
        Db::transaccion(function () use ($id, $ids, $revision): void {
            foreach ($ids as $contenedor) {
                self::agregar($id, $contenedor, $revision++);
            }
        });
    }

    public static function retirar(int $id, int $contenedor, int $revision): void
    {
        self::cambiar(
            $id,
            $revision,
            function (&$m, $visita) use ($contenedor) {
                $pos = array_search($contenedor, $m['contenedores'], true);
                if ($pos === false) {
                    throw new \DomainException('El contenedor no está declarado en este manifiesto.');
                }
                foreach ($visita['datos']['secuencia'] ?? [] as $paso) {
                    if ($paso['operacion'] === 'descarga' && (int) $paso['contenedor_id'] === $contenedor) {
                        throw new \DomainException('Retire primero su maniobra de descarga del plan.');
                    }
                }
                \App\Modulos\M01Estiba\Modelo::exigirCambioCompatible((int) $visita['id'], $contenedor, 'retirar_manifiesto');
                array_splice($m['contenedores'], $pos, 1);
            }
        );
    }

    public static function confirmar(int $id, int $revision): void
    {
        self::cambiar(
            $id,
            $revision,
            function (&$m, $visita) {
                if (!$m['contenedores']) {
                    throw new \DomainException('Declare al menos un contenedor antes de confirmar.');
                }
                foreach ($m['contenedores'] as $contenedor) {
                    $p = Presencia::estado($contenedor);
                    if ($p['ubicacion'] === 'terminal') {
                        throw new \DomainException('Un contenedor declarado ya está en la terminal. Revise el manifiesto.');
                    }
                    if ($p['ubicacion'] === 'buque' && (int) $p['buque_id'] !== (int) $visita['buque_id']) {
                        throw new \DomainException('Un contenedor declarado está a bordo de otro buque.');
                    }
                }
                foreach ($visita['datos']['secuencia'] ?? [] as $paso) {
                    if ($paso['operacion'] === 'descarga' && !in_array((int) $paso['contenedor_id'], $m['contenedores'], true)) {
                        throw new \DomainException('El manifiesto debe incluir todas las descargas del plan.');
                    }
                }
                $m['estado'] = 'Confirmado';
                $m['confirmado_por'] = (int) Auth::usuario()['id'];
                $m['confirmado_en'] = (new \DateTimeImmutable('now', new \DateTimeZone('America/Lima')))->format(DATE_ATOM);
            }
        );
    }

    public static function exigirDeclarado(array $visita, int $contenedor): void
    {
        $m = $visita['datos']['manifiesto'] ?? null;
        if (($m['estado'] ?? null) !== 'Confirmado') {
            throw new \DomainException('Confirme primero el manifiesto de llegada de esta visita.');
        }
        if (!in_array($contenedor, $m['contenedores'], true)) {
            throw new \DomainException('El contenedor no está declarado en el manifiesto de llegada de esta visita.');
        }
    }

    public static function validarPlan(array $visita): void
    {
        foreach ($visita['datos']['secuencia'] ?? [] as $paso) {
            if ($paso['operacion'] === 'descarga') {
                self::exigirDeclarado($visita, (int) $paso['contenedor_id']);
            }
        }
    }

    public static function filas(array $visita): array
    {
        Permisos::exigir('m04', 'ver');
        $ids = $visita['datos']['manifiesto']['contenedores'] ?? [];
        if (!$ids) {
            return [];
        }
        $s = Db::conexion()->prepare('SELECT id,numero,tipo,tamano FROM tbl_2_contenedores WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY numero');
        $s->execute($ids);
        $filas = $s->fetchAll();
        foreach ($filas as &$f) {
            $f['recibido'] = false;
            foreach ($visita['datos']['secuencia'] ?? [] as $paso) {
                if ($paso['operacion'] === 'descarga' && (int) $paso['contenedor_id'] === (int) $f['id'] && ($paso['estado'] ?? '') === 'Completada' && isset($paso['manifiesto_revision'])) {
                    $f['recibido'] = true;
                }
            }
        }
        unset($f);
        return $filas;
    }
}

class Modelo
{
    public static function exigirPlanificador(): void
    {
        if ((int) (Auth::usuario()['rol_id'] ?? 0) === 4) {
            throw new \App\Nucleo\ErrorHttp(403);
        }
    }

    private static function fecha(string $v): string
    {
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $v, new \DateTimeZone('America/Lima'));
        if (!$f || $f->format('Y-m-d\TH:i') !== $v) {
            throw new \InvalidArgumentException('Use fechas y horas válidas.');
        }
        return $f->format(DATE_ATOM);
    }

    private static function libre(int $muelle, string $eta, string $etd, ?int $id = null): void
    {
        $s = Db::conexion()->prepare("SELECT b.* FROM tbl_2_m4_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m04' WHERE e.nombre NOT IN ('Cancelada','Zarpó') AND b.id<>?");
        $s->execute([$id ?? 0]);
        foreach ($s as $f) {
            $d = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
            if (($d['muelle'] ?? null) !== $muelle) {
                continue;
            }
            if (empty($d['eta']) || empty($d['etd'])) {
                continue;
            }
            if (strtotime($eta) < strtotime($d['etd']) && strtotime($etd) > strtotime($d['eta'])) {
                throw new \DomainException('El muelle ya está reservado en ese horario.');
            }
        }
    }

    public static function guardar(?int $id, array $d): int
    {
        Permisos::exigir('m04', $id ? 'editar' : 'crear');
        self::exigirPlanificador();
        if (Validador::validar(
            $d,
            [
                'buque_id' => 'requerido|entero|min:1',
                'muelle' => 'requerido|entero|en:1,2',
                'eta' => 'requerido|max:16',
                'etd' => 'requerido|max:16',
                'descripcion' => 'requerido|min:3|max:1000',
            ]
        )) {
            throw new \InvalidArgumentException('Revise buque, muelle, horario y descripción.');
        }
        $eta = self::fecha($d['eta']);
        $etd = self::fecha($d['etd']);
        if ($etd <= $eta) {
            throw new \InvalidArgumentException('La salida prevista debe ser posterior a la llegada.');
        }
        return Db::transaccion(function () use ($id, $d, $eta, $etd) {
            $p = Db::conexion();
            $antes = $id ? self::buscar($id) : null;
            if ($antes && $antes['estado'] !== 'Programada') {
                throw new \DomainException('Solo se reprograman visitas en estado Programada.');
            }
            if ($antes && (int) $d['buque_id'] !== (int) $antes['buque_id']) {
                throw new \InvalidArgumentException('El buque de una visita no puede cambiarse; registre una visita nueva.');
            }
            $s = $p->prepare('SELECT id FROM tbl_2_buques WHERE id=?');
            $s->execute([(int) $d['buque_id']]);
            if (!$s->fetch()) {
                throw new \InvalidArgumentException('Buque inexistente.');
            }
            self::libre((int) $d['muelle'], $eta, $etd, $id);
            $datos = array_replace(
                $antes['datos'] ?? ['ata' => null, 'atd' => null, 'secuencia' => []],
                ['muelle' => (int) $d['muelle'], 'eta' => $eta, 'etd' => $etd]
            );
            if (!$id) {
                $p->prepare("INSERT INTO tbl_2_m4_base(codigo,descripcion,estatus_id,buque_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m04' AND nombre='Programada'),?,?)")->execute([
                    'VIS-' . strtoupper(bin2hex(random_bytes(5))),
                    trim($d['descripcion']),
                    (int) $d['buque_id'],
                    json_encode($datos, JSON_THROW_ON_ERROR),
                ]);
                $id = (int) $p->lastInsertId();
                $p->prepare('INSERT INTO rel_2_m4_entidad(m4_id,usuario_id) VALUES(?,?)')->execute([$id, Auth::usuario()['id']]);
            } else {
                $p->prepare('UPDATE tbl_2_m4_base SET descripcion=?,datos_json=? WHERE id=?')->execute([trim($d['descripcion']), json_encode($datos, JSON_THROW_ON_ERROR), $id]);
            }
            Auditoria::registrar('programar_visita', 'tbl_2_m4_base', $id, $antes, self::buscar($id));
            return $id;
        });
    }

    public static function cambiarEstado(int $id, string $estado): void
    {
        Permisos::exigir('m04', 'editar');
        Db::transaccion(function () use ($id, $estado) {
            $p = Db::conexion();
            $antes = self::buscar($id);
            $permitidos = ['Programada' => ['Atracada', 'Cancelada'], 'Atracada' => ['Operando'], 'Operando' => ['Zarpó']];
            if (!in_array($estado, $permitidos[$antes['estado']] ?? [], true)) {
                throw new \DomainException('Transición de estado no permitida.');
            }
            $datos = $antes['datos'];
            if ($estado === 'Operando') {
                Manifiesto::validarPlan($antes);
                Estiba::exigirListoParaOperar($id);
            }
            if (in_array($estado, ['Zarpó', 'Cancelada'], true)) {
                Estiba::cerrarPorVisita($id, $estado);
            }
            if ($estado === 'Atracada') {
                if (empty($datos['eta']) || empty($datos['etd']) || !in_array($datos['muelle'] ?? null, [1, 2], true)) {
                    throw new \DomainException('Complete la programación de esta visita antes del atraque.');
                }
                self::libre($datos['muelle'], $datos['eta'], $datos['etd'], $id);
                $s = $p->prepare("SELECT b.id FROM tbl_2_m4_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m04' WHERE e.nombre IN ('Atracada','Operando') AND b.id<>? AND json_extract(b.datos_json,'\$.muelle')=CAST(? AS INTEGER)");
                $s->execute([$id, $datos['muelle']]);
                if ($s->fetch()) {
                    throw new \DomainException('El muelle continúa ocupado por otra visita.');
                }
                if (!Pbip::buqueAutorizado($id)) {
                    throw new \DomainException('Falta un control PBIP cerrado y aprobado para esta visita.');
                }
                if (!Batimetria::puedeAtracar((float) $antes['calado'], $datos['muelle'])) {
                    throw new \DomainException('La profundidad vigente menos el margen no permite este calado, o faltan mediciones.');
                }
                $datos['ata'] = (new \DateTimeImmutable('now', new \DateTimeZone('America/Lima')))->format(DATE_ATOM);
            }
            if ($estado === 'Zarpó') {
                if (Secuencia::pendientes($datos)) {
                    throw new \DomainException('Complete las maniobras pendientes antes de registrar el zarpe.');
                }
                $datos['atd'] = (new \DateTimeImmutable('now', new \DateTimeZone('America/Lima')))->format(DATE_ATOM);
            }
            $p->prepare("UPDATE tbl_2_m4_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m04' AND nombre=?),datos_json=? WHERE id=?")->execute([$estado, json_encode($datos, JSON_THROW_ON_ERROR), $id]);
            Auditoria::registrar('estado_visita', 'tbl_2_m4_base', $id, $antes, self::buscar($id));
        });
    }

    private static function buscar(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT b.*,u.nombre AS buque,u.calado,e.nombre AS estado FROM tbl_2_m4_base b JOIN tbl_2_buques u ON u.id=b.buque_id JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m04' WHERE b.id=?");
        $s->execute([$id]);
        $f = $s->fetch();
        if (!$f) {
            throw new RutaNoEncontrada('Visita inexistente.');
        }
        $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($f['datos_json']);
        return $f;
    }

    public static function obtener(int $id): array
    {
        Permisos::exigir('m04', 'ver');
        return self::buscar($id);
    }

    public static function listar(int $pagina = 1): array
    {
        Permisos::exigir('m04', 'ver');
        $s = Db::conexion()->prepare('SELECT id FROM tbl_2_m4_base ORDER BY id DESC LIMIT 21 OFFSET ?');
        $s->bindValue(1, (max(1, $pagina) - 1) * 20, \PDO::PARAM_INT);
        $s->execute();
        return array_map(fn($id) => self::buscar((int) $id), $s->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function buques(): array
    {
        return Db::conexion()->query('SELECT id,nombre,calado FROM tbl_2_buques ORDER BY nombre')->fetchAll();
    }

    public static function contenedores(): array
    {
        return Db::conexion()->query('SELECT id,numero FROM tbl_2_contenedores ORDER BY numero')->fetchAll();
    }

    public static function historial(int $id): array
    {
        $s = Db::conexion()->prepare('SELECT a.accion,a.created_at,u.nombre AS usuario FROM tbl_2_auditoria a LEFT JOIN tbl_2_usuarios u ON u.id=a.usuario_id WHERE a.tabla=? AND a.registro_id=? ORDER BY a.id DESC');
        $s->execute(['tbl_2_m4_base', $id]);
        return $s->fetchAll();
    }
}

/** El plan vive en la visita; cada maniobra confirmada deja un movimiento independiente. */
class Secuencia
{
    private static function modificar(int $id, int $revision, bool $plan, callable $cambio): void
    {
        Permisos::exigir('m04', 'editar');
        if ($plan) {
            Modelo::exigirPlanificador();
        }
        if (Contexto::modulo() !== 'm04') {
            throw new \LogicException('Contexto de operaciones incorrecto.');
        }
        Db::transaccion(function () use ($id, $revision, $plan, $cambio) {
            $antes = Modelo::obtener($id);
            $datos = $antes['datos'];
            if (($datos['revision_secuencia'] ?? 0) !== $revision) {
                throw new \DomainException('El plan cambió en otra sesión. Recargue la página antes de continuar.');
            }
            if ($plan && !in_array($antes['estado'], ['Programada', 'Atracada'], true)) {
                throw new \DomainException('El plan solo se modifica antes de comenzar las operaciones.');
            }
            if (!$plan && $antes['estado'] !== 'Operando') {
                throw new \DomainException('La visita debe estar Operando para confirmar maniobras.');
            }
            $pasos = $datos['secuencia'] ?? [];
            $cambio($pasos, $antes);
            foreach ($pasos as $i => &$paso) {
                $paso['orden'] = $i + 1;
            }
            unset($paso);
            $datos['secuencia'] = $pasos;
            $datos['revision_secuencia'] = $revision + 1;
            Db::conexion()->prepare('UPDATE tbl_2_m4_base SET datos_json=? WHERE id=?')->execute([json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            Auditoria::registrar($plan ? 'planificar_secuencia' : 'ejecutar_maniobra', 'tbl_2_m4_base', $id, $antes, Modelo::obtener($id));
        });
    }

    public static function agregar(int $id, int $contenedor, string $operacion, int $revision): void
    {
        if ($contenedor < 1 || !in_array($operacion, ['carga', 'descarga'], true)) {
            throw new \InvalidArgumentException('Seleccione un contenedor y una operación válida.');
        }
        self::modificar(
            $id,
            $revision,
            true,
            function (&$pasos, $visita) use ($contenedor, $operacion) {
                if ($operacion === 'descarga') {
                    Manifiesto::exigirDeclarado($visita, $contenedor);
                }
                Estiba::exigirCambioCompatible((int) $visita['id'], $contenedor, 'agregar_' . $operacion);
                if (count($pasos) >= 500) {
                    throw new \DomainException('El límite es 500 maniobras por visita.');
                }
                $s = Db::conexion()->prepare('SELECT id FROM tbl_2_contenedores WHERE id=?');
                $s->execute([$contenedor]);
                if (!$s->fetch()) {
                    throw new \InvalidArgumentException('Contenedor inexistente.');
                }
                foreach ($pasos as $p) {
                    if ((int) $p['contenedor_id'] === $contenedor) {
                        throw new \DomainException('Este contenedor ya está incluido en la secuencia de la visita.');
                    }
                }
                $pasos[] = ['contenedor_id' => $contenedor, 'operacion' => $operacion, 'orden' => count($pasos) + 1, 'estado' => 'Pendiente'];
            }
        );
    }

    public static function mover(int $id, int $orden, string $direccion, int $revision): void
    {
        if (!in_array($direccion, ['subir', 'bajar'], true)) {
            throw new \InvalidArgumentException('Dirección no válida.');
        }
        self::modificar(
            $id,
            $revision,
            true,
            function (&$pasos) use ($orden, $direccion) {
                $i = $orden - 1;
                $j = $i + ($direccion === 'subir' ? -1 : 1);
                if (!isset($pasos[$i], $pasos[$j])) {
                    throw new \DomainException('No puede mover esa maniobra en esa dirección.');
                }
                [$pasos[$i], $pasos[$j]] = [$pasos[$j], $pasos[$i]];
            }
        );
    }

    public static function retirar(int $id, int $orden, int $revision): void
    {
        self::modificar(
            $id,
            $revision,
            true,
            function (&$pasos, $visita) use ($orden) {
                if (!isset($pasos[$orden - 1])) {
                    throw new \DomainException('La maniobra no existe.');
                }
                Estiba::exigirCambioCompatible((int) $visita['id'], (int) $pasos[$orden - 1]['contenedor_id'], 'retirar_' . $pasos[$orden - 1]['operacion']);
                array_splice($pasos, $orden - 1, 1);
            }
        );
    }

    /** Grúa STS operativa que realiza la maniobra; se guarda para productividad hora-grúa y la vista 3D. */
    private static function grua(?int $maquina): ?array
    {
        if ($maquina === null) {
            return null;
        }
        $s = Db::conexion()->prepare("SELECT b.id,b.codigo,json_extract(b.datos_json,'\$.tipo') AS tipo,e.nombre AS estado FROM tbl_2_m3_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m03' WHERE b.id=?");
        $s->execute([$maquina]);
        $g = $s->fetch();
        if (!$g || $g['tipo'] !== 'STS') {
            throw new \InvalidArgumentException('Seleccione una grúa STS registrada en M03.');
        }
        if ($g['estado'] !== 'Operativa') {
            throw new \DomainException('La grúa ' . $g['codigo'] . ' no está operativa (' . $g['estado'] . ').');
        }
        return ['id' => (int) $g['id'], 'codigo' => $g['codigo']];
    }

    /** Grúas STS operativas para el formulario de confirmación. */
    public static function gruasOperativas(): array
    {
        Permisos::exigir('m04', 'ver');
        return Db::conexion()->query("SELECT b.id,b.codigo FROM tbl_2_m3_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m03' AND e.nombre='Operativa' WHERE json_extract(b.datos_json,'\$.tipo')='STS' ORDER BY b.codigo")->fetchAll();
    }

    public static function ejecutar(int $id, int $orden, int $revision, ?int $maquina = null): void
    {
        self::modificar(
            $id,
            $revision,
            false,
            function (&$pasos, $visita) use ($orden, $maquina) {
                $grua = self::grua($maquina);
                $siguiente = null;
                foreach ($pasos as $i => $paso) {
                    if (($paso['estado'] ?? 'Pendiente') === 'Pendiente') {
                        $siguiente = $i;
                        break;
                    }
                }
                if ($siguiente === null || $siguiente + 1 !== $orden) {
                    throw new \DomainException('Solo se confirma la siguiente maniobra pendiente, en el orden del plan.');
                }
                $paso =& $pasos[$siguiente];
                $contenedor = (int) $paso['contenedor_id'];
                if (Patio::contenedorUbicado($contenedor)) {
                    throw new \DomainException('El contenedor ocupa una posición de patio. Revise y libere esa posición antes de confirmar la maniobra.');
                }
                $presencia = Presencia::estado($contenedor);
                if ($paso['operacion'] === 'descarga') {
                    Manifiesto::exigirDeclarado($visita, $contenedor);
                    if ($presencia['ubicacion'] === 'terminal') {
                        throw new \DomainException('El contenedor ya está en la terminal; no puede descargarse dos veces.');
                    }
                    if ($presencia['ubicacion'] === 'buque' && (int) $presencia['buque_id'] !== (int) $visita['buque_id']) {
                        throw new \DomainException('El contenedor figura a bordo de otro buque.');
                    }
                } else {
                    if ($presencia['estadia_id'] === null) {
                        throw new \DomainException('La carga exige que el contenedor haya ingresado por Gate o por descarga marítima.');
                    }
                    $motivos = (new \App\Modulos\M05Gate\ControlesSalida())->motivosBloqueo($contenedor);
                    if ($motivos) {
                        throw new \DomainException(implode(' ', $motivos));
                    }
                    \App\Modulos\M19Precintos\Modelo::consumirEnBuque($contenedor, $presencia['estadia_id'], (int) $visita['id']);
                }
                $paso['estado'] = 'Completada';
                $paso['fecha_real'] = (new \DateTimeImmutable('now', new \DateTimeZone('America/Lima')))->format(DATE_ATOM);
                $paso['usuario_id'] = (int) Auth::usuario()['id'];
                $paso['presencia_version'] = 1;
                if ($grua) {
                    $paso['maquina_id'] = $grua['id'];
                    $paso['maquina_codigo'] = $grua['codigo'];
                }
                if ($paso['operacion'] === 'descarga') {
                    $paso['manifiesto_revision'] = $visita['datos']['manifiesto']['revision'];
                }
                Movimientos::registrar(
                    $contenedor,
                    'buque_' . $paso['operacion'],
                    [
                        'visita_id' => (int) $visita['id'],
                        'buque_id' => (int) $visita['buque_id'],
                        'orden' => $orden,
                        'fecha_real' => $paso['fecha_real'],
                        'presencia_version' => 1,
                        'estadia_origen' => $presencia['estadia_id'],
                        'manifiesto_revision' => $paso['manifiesto_revision'] ?? null,
                        'maquina_id' => $grua['id'] ?? null,
                    ]
                );
            }
        );
    }

    public static function describir(array $pasos): array
    {
        Permisos::exigir('m04', 'ver');
        $ids = array_column($pasos, 'contenedor_id');
        if (!$ids) {
            return [];
        }
        $s = Db::conexion()->prepare('SELECT id,numero FROM tbl_2_contenedores WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $s->execute($ids);
        $numeros = $s->fetchAll(\PDO::FETCH_KEY_PAIR);
        foreach ($pasos as &$p) {
            $p['numero'] = $numeros[$p['contenedor_id']] ?? 'Contenedor inexistente';
            $p['estado'] ??= 'Pendiente';
            $p['presencia'] = Presencia::estado((int) $p['contenedor_id']);
        }
        unset($p);
        return $pasos;
    }

    public static function pendientes(array $datos): bool
    {
        foreach ($datos['secuencia'] ?? [] as $p) {
            if (($p['estado'] ?? 'Pendiente') !== 'Completada') {
                return true;
            }
        }
        return false;
    }
}
