<?php

namespace App\Modulos\M05Gate;

use App\Modulos\M02Patio\Modelo as Patio;
use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Config;
use App\Nucleo\Contexto;
use App\Nucleo\Db;
use App\Nucleo\Movimientos;
use App\Nucleo\Permisos;
use App\Nucleo\Presencia;
use App\Nucleo\RutaNoEncontrada;
use App\Nucleo\Validador;

interface VerificadorSalida
{
    /** Lista vacía únicamente si todos los controles están disponibles y aprobados. */
    public function motivosBloqueo(int $contenedorId): array;
    public function registrarSalida(int $contenedorId,string $entradaId,int $salidaId):void;
}

class ControlesSalida implements VerificadorSalida
{
    public function motivosBloqueo(int $contenedorId): array
    {
        $motivos=[];
        if(\App\Modulos\M06Reefer\Modelo::conectado($contenedorId))$motivos[]='Desconecte el Reefer en M06 antes de registrar la salida.';
        if(\App\Modulos\M07Hazmat\Modelo::pendienteRetiro($contenedorId))$motivos[]='Retire la declaración HAZMAT en M07 antes de registrar la salida.';
        if(\App\Modulos\M08Cfs\Modelo::activa($contenedorId))$motivos[]='Termine la orden CFS en M08 antes de registrar la salida.';
        if(\App\Modulos\M16Vacios\Modelo::enStock($contenedorId))$motivos[]='Entregue el vacío en M16 antes de registrar la salida.';
        if(!class_exists(\App\Modulos\M12Eir\Reglas::class))$motivos[]='La inspección EIR aún no está disponible para verificar la salida.';
        elseif(\App\Modulos\M12Eir\Reglas::bloqueaSalida($contenedorId))$motivos[]='Falta una inspección EIR de esta estadía o hay un daño grave abierto.';
        if(!class_exists(\App\Modulos\M19Precintos\Reglas::class))$motivos[]='La verificación de precintos aún no está disponible.';
        elseif(!\App\Modulos\M19Precintos\Reglas::precintoValido($contenedorId))$motivos[]='No hay un precinto válido para este contenedor.';
        return $motivos;
    }
    public function registrarSalida(int $contenedorId,string $entradaId,int $salidaId):void {
        \App\Modulos\M19Precintos\Modelo::consumirEnGate($contenedorId,$entradaId,$salidaId);
    }
}

class Reglas
{
    public static function validar(array $d): array
    {
        $e = Validador::validar(
            $d,
            [
                'contenedor_id' => 'requerido|entero|min:1',
                'tipo' => 'requerido|en:entrada,salida',
                'placa' => 'requerido|max:12',
                'carril' => 'requerido|entero|min:1|max:6',
                'chofer' => 'requerido|max:120',
            ]
        );
        if (is_string($d['placa'] ?? null) && !preg_match('/^[A-Z0-9][A-Z0-9-]{4,11}$/D', $d['placa'])) {
            $e['placa'][] = 'La placa debe tener entre 5 y 12 letras mayúsculas, números o guiones.';
        }
        return $e;
    }

    public static function enHorario(string $hora, string $apertura, string $cierre): bool
    {
        foreach ([$hora, $apertura, $cierre] as $h) {
            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $h)) {
                return false;
            }
        }
        return $apertura < $cierre && $hora >= $apertura && $hora < $cierre;
    }

    public static function validarPresencia(string $tipo, bool $dentro): void
    {
        if ($tipo === 'entrada' && $dentro) {
            throw new \DomainException('El contenedor ya está dentro de la terminal.');
        }
        if ($tipo === 'salida' && !$dentro) {
            throw new \DomainException('No hay una entrada activa para este contenedor.');
        }
    }
}

class Modelo
{
    public function __construct(private VerificadorSalida $verificador = new ControlesSalida(), private ?\Closure $reloj = null)
    {
    }

    private function ahora(): \DateTimeImmutable
    {
        return ($this->reloj?->__invoke() ?? new \DateTimeImmutable('now'))->setTimezone(new \DateTimeZone((string) Config::get('zona_horaria', 'America/Lima')));
    }

    public static function estaDentro(int $id): bool
    {
        return Presencia::estadiaActual($id) !== null;
    }

    public static function entradaActivaId(int $id): ?int
    {
        return Presencia::estado($id)['gate_entrada_id'];
    }

    public function horario(): array
    {
        Permisos::exigir('m05', 'ver');
        return Db::conexion()->query('SELECT parametro,valor FROM tbl_2_m5_config')->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    private function exigirHorario(): \DateTimeImmutable
    {
        $horario = $this->horario();
        $ahora = $this->ahora();
        if (!Reglas::enHorario($ahora->format('H:i'), $horario['hora_apertura'] ?? '', $horario['hora_cierre'] ?? '')) {
            throw new \DomainException('La puerta está fuera del horario de atención.');
        }
        return $ahora;
    }

    public function registrar(array $d): int
    {
        Permisos::exigir('m05', 'crear');
        if (is_string($d['placa'] ?? null)) {
            $d['placa'] = strtoupper(trim($d['placa']));
        }
        if (is_string($d['chofer'] ?? null)) {
            $d['chofer'] = trim($d['chofer']);
        }
        if (Reglas::validar($d)) {
            throw new \InvalidArgumentException('Revise los datos del paso Gate.');
        }
        if (Contexto::modulo() !== 'm05') {
            throw new \LogicException('Contexto Gate incorrecto.');
        }
        return Db::transaccion(function () use ($d): int {
            $ahora = $this->exigirHorario();
            $p = Db::conexion();
            $contenedor = (int) $d['contenedor_id'];
            $s = $p->prepare('SELECT id FROM tbl_2_contenedores WHERE id=?');
            $s->execute([$contenedor]);
            if (!$s->fetch()) {
                throw new \InvalidArgumentException('El contenedor no existe.');
            }
            Reglas::validarPresencia($d['tipo'], self::estaDentro($contenedor));
            if ($d['tipo'] === 'entrada' && Presencia::estado($contenedor)['ubicacion'] === 'buque') {
                throw new \DomainException('El contenedor está a bordo. Debe descargarse antes de un ingreso terrestre.');
            }
            $entrada = Presencia::estadiaActual($contenedor);
            if ($d['tipo'] === 'salida') {
                if (Patio::contenedorUbicado($contenedor)) {
                    throw new \DomainException('Libere la posición de patio antes de registrar la salida.');
                }
                $motivos = $this->verificador->motivosBloqueo($contenedor);
                if ($motivos) {
                    throw new \DomainException(implode(' ', $motivos));
                }
            }
            $json = [
                'tipo' => $d['tipo'],
                'placa' => $d['placa'],
                'carril' => (int) $d['carril'],
                'chofer' => $d['chofer'],
                'fecha_hora' => $ahora->format(DATE_ATOM),
            ];
            $s = $p->prepare('INSERT INTO tbl_2_m5_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES (?,?,(SELECT id FROM tbl_2_estatus WHERE modulo=? AND nombre=?),?,?)');
            $s->execute([
                'GATE-' . strtoupper(bin2hex(random_bytes(5))),
                ucfirst($d['tipo']) . ' · ' . $d['placa'],
                'm05',
                'Registrado',
                $contenedor,
                json_encode($json, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
            $id = (int) $p->lastInsertId();
            if ($d['tipo'] === 'salida') {
                $this->verificador->registrarSalida($contenedor, $entrada, $id);
            }
            $p->prepare('INSERT INTO rel_2_m5_entidad(m5_id,usuario_id) VALUES (?,?)')->execute([$id, Auth::usuario()['id']]);
            Movimientos::registrar($contenedor, 'gate_' . $d['tipo'], ['gate_id' => $id] + $json);
            Auditoria::registrar('crear_gate', 'tbl_2_m5_base', $id, null, $this->buscar($id));
            return $id;
        });
    }

    private function buscar(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT g.*,c.numero,e.nombre AS estado FROM tbl_2_m5_base g JOIN tbl_2_contenedores c ON c.id=g.contenedor_id JOIN tbl_2_estatus e ON e.id=g.estatus_id AND e.modulo='m05' WHERE g.id=?");
        $s->execute([$id]);
        $f = $s->fetch();
        if (!$f) {
            throw new RutaNoEncontrada('Paso Gate inexistente.');
        }
        $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($f['datos_json']);
        return $f;
    }

    public function obtener(int $id): array
    {
        Permisos::exigir('m05', 'ver');
        return $this->buscar($id);
    }

    public function listar(string $q = '', int $pagina = 1): array
    {
        Permisos::exigir('m05', 'ver');
        $s = Db::conexion()->prepare("SELECT g.*,c.numero,e.nombre AS estado FROM tbl_2_m5_base g JOIN tbl_2_contenedores c ON c.id=g.contenedor_id JOIN tbl_2_estatus e ON e.id=g.estatus_id AND e.modulo='m05' WHERE (c.numero LIKE :q ESCAPE '\\' OR g.codigo LIKE :q ESCAPE '\\' OR json_extract(g.datos_json,'\$.placa') LIKE :q ESCAPE '\\') ORDER BY g.id DESC LIMIT 21 OFFSET :offset");
        $s->bindValue(':q', '%' . strtr($q, ['\\' => '\\\\', '%' => '\%', '_' => '\_']) . '%');
        $s->bindValue(':offset', (max(1, $pagina) - 1) * 20, \PDO::PARAM_INT);
        $s->execute();
        return array_map(
            function ($f) {
                $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
                unset($f['datos_json']);
                return $f;
            },
            $s->fetchAll()
        );
    }

    public function resumen(): array
    {
        Permisos::exigir('m05', 'ver');
        $p = Db::conexion();
        $dentro = 0;
        foreach ($p->query('SELECT id FROM tbl_2_contenedores')->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            if (self::estaDentro((int) $id)) {
                $dentro++;
            }
        }
        return ['dentro' => $dentro, 'registrados' => (int) $p->query('SELECT count(*) FROM tbl_2_m5_base')->fetchColumn()];
    }

    public function contenedores(): array
    {
        Permisos::exigir('m05', 'ver');
        return Db::conexion()->query('SELECT id,numero FROM tbl_2_contenedores ORDER BY numero')->fetchAll();
    }

    public function anular(int $id, string $motivo): void
    {
        Permisos::exigir('m05', 'borrar');
        $motivo = trim($motivo);
        if (Validador::validar(['motivo' => $motivo], ['motivo' => 'requerido|min:5|max:500'])) {
            throw new \InvalidArgumentException('Indique un motivo de 5 a 500 caracteres.');
        }
        if (Contexto::modulo() !== 'm05') {
            throw new \LogicException('Contexto Gate incorrecto.');
        }
        Db::transaccion(function () use ($id, $motivo) {
            $this->exigirHorario();
            $p = Db::conexion();
            $antes = $this->buscar($id);
            $s = $p->prepare("SELECT max(g.id) FROM tbl_2_m5_base g JOIN tbl_2_estatus e ON e.id=g.estatus_id AND e.modulo='m05' WHERE g.contenedor_id=? AND e.nombre='Registrado'");
            $s->execute([$antes['contenedor_id']]);
            if ($antes['estado'] !== 'Registrado' || (int) $s->fetchColumn() !== $id) {
                throw new \DomainException('Solo puede anular el último paso activo del contenedor.');
            }
            if (\App\Modulos\M10Demoras\Modelo::cobroActivoPorPaso($id)) {
                throw new \DomainException('Anule primero el cobro de almacenamiento asociado a este paso Gate.');
            }
            if (\App\Modulos\M18Tickets\Modelo::ticketActivoPorPaso($id)) {
                throw new \DomainException('Anule primero el ticket asociado a este paso Gate.');
            }
            $s = $p->prepare("SELECT count(*) FROM tbl_2_movimientos WHERE contenedor_id=? AND modulo='m04' AND json_extract(detalle_json,'\$.presencia_version')=1 AND id>COALESCE((SELECT max(id) FROM tbl_2_movimientos WHERE modulo='m05' AND json_extract(detalle_json,'\$.gate_id')=CAST(? AS INTEGER) AND tipo_evento IN ('gate_entrada','gate_salida')),0)");
            $s->execute([$antes['contenedor_id'], $id]);
            if ((int) $s->fetchColumn() > 0) {
                throw new \DomainException('No se anula un paso Gate con una maniobra marítima posterior.');
            }
            if (Patio::contenedorUbicado((int) $antes['contenedor_id'])) {
                throw new \DomainException('No se anula un paso mientras el contenedor ocupa una posición de patio.');
            }
            if (\App\Modulos\M16Vacios\Modelo::enStock((int) $antes['contenedor_id'])) {
                throw new \DomainException('No se anula un ingreso mientras el contenedor figura en stock de vacíos.');
            }
            if (\App\Modulos\M06Reefer\Modelo::conectado((int) $antes['contenedor_id'])) {
                throw new \DomainException('No se anula un ingreso mientras el Reefer está conectado.');
            }
            if (\App\Modulos\M07Hazmat\Modelo::pendienteRetiro((int) $antes['contenedor_id'])) {
                throw new \DomainException('No se anula un ingreso mientras hay una declaración HAZMAT activa.');
            }
            if (\App\Modulos\M08Cfs\Modelo::activa((int) $antes['contenedor_id'])) {
                throw new \DomainException('No se anula un ingreso mientras hay una orden CFS activa.');
            }
            if ($antes['datos']['tipo'] === 'entrada' && \App\Modulos\M16Vacios\Modelo::registradoEnEstadia((int) $antes['contenedor_id'], 'gate:' . $id)) {
                throw new \DomainException('No se anula un ingreso que ya participó en el stock de vacíos.');
            }
            if ($antes['datos']['tipo'] === 'entrada' && (\App\Modulos\M06Reefer\Modelo::registradoEnEstadia((int) $antes['contenedor_id'], 'gate:' . $id) || \App\Modulos\M07Hazmat\Modelo::registradoEnEstadia((int) $antes['contenedor_id'], 'gate:' . $id) || \App\Modulos\M08Cfs\Modelo::registradoEnEstadia((int) $antes['contenedor_id'], 'gate:' . $id))) {
                throw new \DomainException('No se anula un ingreso con operaciones de carga especial registradas.');
            }
            $datos = $antes['datos'] + ['motivo_anulacion' => $motivo];
            $p->prepare('UPDATE tbl_2_m5_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo=? AND nombre=?),datos_json=? WHERE id=?')->execute(['m05', 'Anulado', json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            \App\Modulos\M20Tiempos\Modelo::invalidarPaso($id);
            Movimientos::registrar(
                (int) $antes['contenedor_id'],
                'gate_anulado',
                ['gate_id' => $id, 'tipo_anulado' => $antes['datos']['tipo'], 'motivo' => $motivo]
            );
            Auditoria::registrar('anular_gate', 'tbl_2_m5_base', $id, $antes, $this->buscar($id));
        });
    }

    public function historial(int $id): array
    {
        Permisos::exigir('m05', 'ver');
        $this->buscar($id);
        $s = Db::conexion()->prepare('SELECT a.accion,a.created_at,u.nombre AS usuario FROM tbl_2_auditoria a LEFT JOIN tbl_2_usuarios u ON u.id=a.usuario_id WHERE a.tabla=? AND a.registro_id=? ORDER BY a.id DESC');
        $s->execute(['tbl_2_m5_base', $id]);
        return $s->fetchAll();
    }
}
