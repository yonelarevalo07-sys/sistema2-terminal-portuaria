<?php

namespace App\Modulos\M19Precintos;

use App\Modulos\M05Gate\Modelo as Gate;
use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Config;
use App\Nucleo\Contexto;
use App\Nucleo\Db;
use App\Nucleo\Permisos;
use App\Nucleo\Presencia;
use App\Nucleo\RutaNoEncontrada;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;

class Firma
{
    public static function json(array $datos):string {return json_encode($datos,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
    public static function calcular(string $payload):string {
        $ruta=Config::get('claves.hmac');
        if(!is_string($ruta)||!is_file($ruta))throw new \RuntimeException('Falta la clave HMAC del servidor.');
        $hex=trim(file_get_contents($ruta));if(!preg_match('/^[a-f0-9]{64}$/D',$hex))throw new \RuntimeException('Clave HMAC inválida.');
        return hash_hmac('sha256',$payload,hex2bin($hex));
    }
}

class Reglas
{
    public static function verificarTexto(string $texto): string
    {
        if (strlen($texto) > 4096) {
            return 'falso';
        }
        try {
            $qr = json_decode($texto, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return 'falso';
        }
        if (!is_array($qr) || count($qr) !== 2 || !is_string($qr['payload'] ?? null) || !is_string($qr['firma_hmac'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $qr['firma_hmac'])) {
            return 'falso';
        }
        try {
            $d = json_decode($qr['payload'], true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return 'falso';
        }
        if (!is_array($d) || array_keys($d) !== ['p', 'c', 'f', 'v'] || !is_string($d['p']) || !is_string($d['c']) || !is_string($d['f']) || $d['v'] !== 1 || Firma::json($d) !== $qr['payload']) {
            return 'falso';
        }
        if (!hash_equals(Firma::calcular($qr['payload']), $qr['firma_hmac'])) {
            return 'falso';
        }
        $s = Db::conexion()->prepare("SELECT b.*,e.nombre AS estado,c.numero FROM tbl_2_m19_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m19' JOIN tbl_2_contenedores c ON c.id=b.contenedor_id WHERE json_extract(b.datos_json,'\$.numero_precinto')=?");
        $s->execute([$d['p']]);
        $f = $s->fetch();
        if (!$f) {
            return 'falso';
        }
        $guardado = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        if (!hash_equals($guardado['payload'], $qr['payload']) || !hash_equals($guardado['firma_hmac'], $qr['firma_hmac']) || $f['numero'] !== $d['c']) {
            return 'falso';
        }
        return $f['estado'] === 'Activo' && Presencia::estadiaActual((int) $f['contenedor_id']) !== null && Presencia::estadiaActual((int) $f['contenedor_id']) === Presencia::vinculo($guardado) ? 'autentico' : 'no_vigente';
    }

    public static function precintoValido(int $id): bool
    {
        $s = Db::conexion()->prepare("SELECT b.datos_json FROM tbl_2_m19_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m19' WHERE b.contenedor_id=? AND e.nombre='Activo'");
        $s->execute([$id]);
        foreach ($s as $f) {
            $d = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
            if (self::verificarTexto(Firma::json(['payload' => $d['payload'], 'firma_hmac' => $d['firma_hmac']])) === 'autentico') {
                return true;
            }
        }
        return false;
    }
}

class Modelo
{
    public static function emitir(int $contenedor, string $numero): int
    {
        Permisos::exigir('m19', 'crear');
        $numero = strtoupper(trim($numero));
        if (!preg_match('/^[A-Z0-9][A-Z0-9-]{2,49}$/D', $numero)) {
            throw new \InvalidArgumentException('Use de 3 a 50 letras, números o guiones para el precinto.');
        }
        return Db::transaccion(function () use ($contenedor, $numero) {
            $p = Db::conexion();
            $estadia = Presencia::estadiaActual($contenedor);
            $entrada = Gate::entradaActivaId($contenedor);
            if ($estadia === null) {
                throw new \DomainException('El contenedor no tiene un ingreso terrestre o marítimo activo.');
            }
            $s = $p->prepare("SELECT count(*) FROM tbl_2_m19_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id WHERE json_extract(b.datos_json,'\$.numero_precinto')=? OR (b.contenedor_id=? AND e.modulo='m19' AND e.nombre='Activo')");
            $s->execute([$numero, $contenedor]);
            if ((int) $s->fetchColumn() > 0) {
                throw new \DomainException('El número ya fue utilizado o el contenedor tiene un precinto activo.');
            }
            $v = (int) $p->query("SELECT valor FROM tbl_2_m19_config WHERE parametro='clave_hmac_version'")->fetchColumn();
            if ($v !== 1) {
                throw new \RuntimeException('Versión de clave HMAC no disponible.');
            }
            $s = $p->prepare('SELECT numero FROM tbl_2_contenedores WHERE id=?');
            $s->execute([$contenedor]);
            $nombre = $s->fetchColumn();
            $payload = Firma::json(['p' => $numero, 'c' => $nombre, 'f' => gmdate(DATE_ATOM), 'v' => $v]);
            $datos = [
                'numero_precinto' => $numero,
                'payload' => $payload,
                'firma_hmac' => Firma::calcular($payload),
                'clave_version' => $v,
                'gate_entrada_id' => $entrada,
                'estadia_id' => $estadia,
            ];
            $p->prepare("INSERT INTO tbl_2_m19_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m19' AND nombre='Activo'),?,?)")->execute(['QR-' . strtoupper(bin2hex(random_bytes(5))), 'Precinto ' . $numero, $contenedor, Firma::json($datos)]);
            $id = (int) $p->lastInsertId();
            $p->prepare('INSERT INTO rel_2_m19_entidad(m19_id,usuario_id) VALUES(?,?)')->execute([$id, Auth::usuario()['id']]);
            Auditoria::registrar('emitir_precinto', 'tbl_2_m19_base', $id, null, self::buscar($id));
            return $id;
        });
    }

    private static function buscar(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT b.*,c.numero,e.nombre AS estado FROM tbl_2_m19_base b JOIN tbl_2_contenedores c ON c.id=b.contenedor_id JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m19' WHERE b.id=?");
        $s->execute([$id]);
        $f = $s->fetch();
        if (!$f) {
            throw new RutaNoEncontrada('Precinto inexistente.');
        }
        $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($f['datos_json']);
        return $f;
    }

    public static function obtener(int $id): array
    {
        Permisos::exigir('m19', 'ver');
        return self::buscar($id);
    }

    public static function historial(int $id): array
    {
        self::obtener($id);
        $s = Db::conexion()->prepare('SELECT a.accion,a.created_at,u.nombre AS usuario FROM tbl_2_auditoria a LEFT JOIN tbl_2_usuarios u ON u.id=a.usuario_id WHERE a.tabla=? AND a.registro_id=? ORDER BY a.id DESC');
        $s->execute(['tbl_2_m19_base', $id]);
        return $s->fetchAll();
    }

    public static function listar(string $q = '', int $pagina = 1): array
    {
        Permisos::exigir('m19', 'ver');
        $s = Db::conexion()->prepare("SELECT id FROM tbl_2_m19_base WHERE codigo LIKE :q OR json_extract(datos_json,'\$.numero_precinto') LIKE :q OR contenedor_id IN(SELECT id FROM tbl_2_contenedores WHERE numero LIKE :q) ORDER BY id DESC LIMIT 21 OFFSET :o");
        $s->bindValue(':q', '%' . $q . '%');
        $s->bindValue(':o', (max(1, $pagina) - 1) * 20, \PDO::PARAM_INT);
        $s->execute();
        return array_map(fn($id) => self::buscar((int) $id), $s->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function textoQr(int $id): string
    {
        $f = self::obtener($id);
        return Firma::json(['payload' => $f['datos']['payload'], 'firma_hmac' => $f['datos']['firma_hmac']]);
    }

    public static function svg(int $id): string
    {
        return (new SvgWriter())->write(new QrCode(data: self::textoQr($id), size: 320, margin: 16))->getString();
    }

    public static function cambiarEstado(int $id, string $estado, string $motivo): void
    {
        Permisos::exigir('m19', 'editar');
        if (!in_array($estado, ['Retirado', 'Rechazado'], true) || mb_strlen(trim($motivo)) < 5 || mb_strlen($motivo) > 500) {
            throw new \InvalidArgumentException('Seleccione retirar o rechazar e indique un motivo de 5 a 500 caracteres.');
        }
        Db::transaccion(fn() => self::retirar($id, $estado, trim($motivo)));
    }

    private static function retirar(int $id, string $estado, string $motivo, ?int $gateSalida = null, ?int $visitaSalida = null): void
    {
        $antes = self::buscar($id);
        if ($antes['estado'] !== 'Activo') {
            throw new \DomainException('El precinto ya no está activo y no puede reactivarse.');
        }
        $datos = $antes['datos'] + [
            'motivo_retiro' => $motivo,
            'fecha_retiro' => gmdate(DATE_ATOM),
            'gate_salida_id' => $gateSalida,
            'visita_salida_id' => $visitaSalida,
        ];
        Db::conexion()->prepare("UPDATE tbl_2_m19_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m19' AND nombre=?),datos_json=? WHERE id=?")->execute([$estado, Firma::json($datos), $id]);
        Auditoria::registrar('retirar_precinto', 'tbl_2_m19_base', $id, $antes, self::buscar($id));
    }

    public static function consumirEnBuque(int $contenedor, string $estadia, int $visita): void
    {
        Permisos::exigir('m04', 'editar');
        if (Contexto::modulo() !== 'm04') {
            throw new \LogicException('Contexto de operaciones incorrecto.');
        }
        if (Presencia::estadiaActual($contenedor) !== $estadia || !Reglas::precintoValido($contenedor)) {
            throw new \DomainException('El precinto ya no es válido para esta estadía.');
        }
        $p = Db::conexion();
        $s = $p->prepare("SELECT v.id FROM tbl_2_m4_base v JOIN tbl_2_estatus e ON e.id=v.estatus_id AND e.modulo='m04' AND e.nombre='Operando' WHERE v.id=?");
        $s->execute([$visita]);
        if (!$s->fetch()) {
            throw new \DomainException('La visita no está operando.');
        }
        $s = $p->prepare("SELECT b.id FROM tbl_2_m19_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m19' AND e.nombre='Activo' WHERE b.contenedor_id=? AND COALESCE(json_extract(b.datos_json,'\$.estadia_id'),'gate:'||json_extract(b.datos_json,'\$.gate_entrada_id'))=?");
        $s->execute([$contenedor, $estadia]);
        $id = $s->fetchColumn();
        if (!$id) {
            throw new \DomainException('Falta el precinto de esta estadía.');
        }
        self::retirar((int) $id, 'Retirado', 'Consumido en carga al buque de visita #' . $visita, null, $visita);
    }

    /** Participa en la transacción Gate; nunca permite reactivar un precinto consumido. */
    public static function consumirEnGate(int $contenedor, string $entrada, int $salida): void
    {
        Permisos::exigir('m05', 'crear');
        if (Contexto::modulo() !== 'm05') {
            throw new \LogicException('Contexto Gate incorrecto.');
        }
        $p = Db::conexion();
        $s = $p->prepare("SELECT b.id FROM tbl_2_m19_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m19' WHERE b.contenedor_id=? AND e.nombre='Activo' AND COALESCE(json_extract(b.datos_json,'\$.estadia_id'),'gate:'||json_extract(b.datos_json,'\$.gate_entrada_id'))=?");
        $s->execute([$contenedor, $entrada]);
        $id = $s->fetchColumn();
        if (!$id) {
            throw new \DomainException('No existe un precinto activo para esta estadía.');
        }
        $g = $p->prepare("SELECT id FROM tbl_2_m5_base WHERE id=? AND contenedor_id=? AND json_extract(datos_json,'\$.tipo')='salida'");
        $g->execute([$salida, $contenedor]);
        if (!$g->fetchColumn()) {
            throw new \LogicException('Falta el movimiento de salida.');
        }
        self::retirar((int) $id, 'Retirado', 'Consumido en salida Gate #' . $salida, $salida);
    }

    public static function contenedores(): array
    {
        return Db::conexion()->query('SELECT id,numero FROM tbl_2_contenedores ORDER BY numero')->fetchAll();
    }
}
