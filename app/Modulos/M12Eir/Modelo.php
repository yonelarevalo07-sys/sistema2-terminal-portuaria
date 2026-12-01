<?php

namespace App\Modulos\M12Eir;

use App\Modulos\M05Gate\Modelo as Gate;
use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Db;
use App\Nucleo\Permisos;
use App\Nucleo\Presencia;
use App\Nucleo\RutaNoEncontrada;
use App\Nucleo\Validador;

class Reglas
{
    /** Consulta mínima entre módulos: no expone expedientes del inspector al agente Gate. */
    public static function bloqueaSalida(int $id): bool
    {
        $entrada = Presencia::estadiaActual($id);
        if ($entrada === null) {
            return true;
        }
        $s = Db::conexion()->prepare("SELECT b.datos_json,e.nombre AS estado FROM tbl_2_m12_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m12' WHERE b.contenedor_id=?");
        $s->execute([$id]);
        $inspeccion = false;
        foreach ($s as $f) {
            $d = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
            if (Presencia::vinculo($d) === $entrada) {
                $inspeccion = true;
            }
            foreach ($d['danos'] as $dano) {
                if ($f['estado'] === 'Abierto' && $dano['gravedad'] === 'grave') {
                    return true;
                }
            }
        }
        return !$inspeccion;
    }
}

class Modelo
{
    public static function tipos(): array
    {
        Permisos::exigir('m12', 'ver');
        return json_decode(
            Db::conexion()->query("SELECT valor FROM tbl_2_m12_config WHERE parametro='tipos_dano'")->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    public static function guardar(?int $id, array $d): int
    {
        Permisos::exigir('m12', $id === null ? 'crear' : 'editar');
        if (Validador::validar(
            $d,
            [
                'contenedor_id' => 'requerido|entero|min:1',
                'momento' => 'requerido|en:entrada,salida',
                'descripcion' => 'requerido|min:5|max:2000',
                'estado' => 'requerido|en:Abierto,Cerrado',
            ]
        )) {
            throw new \InvalidArgumentException('Revise contenedor, momento, observaciones y estado.');
        }
        $danos = $d['danos'] ?? [];
        $sin = $d['sin_danos'] ?? '0';
        if (!is_array($danos) || count($danos) > 20 || !in_array($sin, ['0', '1'], true) || !$danos && $sin !== '1' || $danos && $sin === '1') {
            throw new \InvalidArgumentException('Confirme «sin daños» o registre hasta 20 daños, sin combinar ambas opciones.');
        }
        $limpios = [];
        foreach ($danos as $dano) {
            if (!is_array($dano) || Validador::validar($dano, ['tipo' => 'requerido|max:50', 'ubicacion' => 'requerido|min:1|max:160', 'gravedad' => 'requerido|en:leve,grave']) || !in_array($dano['tipo'], self::tipos(), true)) {
                throw new \InvalidArgumentException('Cada daño requiere tipo válido, ubicación y gravedad.');
            }
            $limpios[] = ['tipo' => $dano['tipo'], 'ubicacion' => trim($dano['ubicacion']), 'gravedad' => $dano['gravedad']];
        }
        return Db::transaccion(function () use ($id, $d, $limpios) {
            $p = Db::conexion();
            $antes = $id === null ? null : self::buscar($id);
            if ($antes && $antes['estado'] === 'Cerrado') {
                throw new \DomainException('Un informe cerrado no se puede modificar.');
            }
            if ($antes && ((int) $d['contenedor_id'] !== (int) $antes['contenedor_id'] || $d['momento'] !== $antes['datos']['momento'])) {
                throw new \InvalidArgumentException('El contenedor y el momento del informe son inmutables.');
            }
            $estadia = $antes ? Presencia::vinculo($antes['datos']) : Presencia::estadiaActual((int) $d['contenedor_id']);
            $entrada = $antes ? $antes['datos']['gate_entrada_id'] ?? null : Gate::entradaActivaId((int) $d['contenedor_id']);
            if ($estadia === null) {
                throw new \DomainException('El contenedor debe tener un ingreso terrestre o marítimo activo.');
            }
            $datos = [
                'momento' => $d['momento'],
                'danos' => $limpios,
                'inspector_id' => $antes['datos']['inspector_id'] ?? (int) Auth::usuario()['id'],
                'gate_entrada_id' => $entrada,
                'estadia_id' => $estadia,
            ];
            $estado = $p->prepare("SELECT id FROM tbl_2_estatus WHERE modulo='m12' AND nombre=?");
            $estado->execute([$d['estado']]);
            $estatus = (int) $estado->fetchColumn();
            $json = json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            if ($id === null) {
                $p->prepare('INSERT INTO tbl_2_m12_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(?,?,?,?,?)')->execute(['EIR-' . strtoupper(bin2hex(random_bytes(5))), trim($d['descripcion']), $estatus, (int) $d['contenedor_id'], $json]);
                $id = (int) $p->lastInsertId();
                $p->prepare('INSERT INTO rel_2_m12_entidad(m12_id,usuario_id) VALUES(?,?)')->execute([$id, Auth::usuario()['id']]);
            } else {
                $p->prepare('UPDATE tbl_2_m12_base SET descripcion=?,estatus_id=?,datos_json=? WHERE id=?')->execute([trim($d['descripcion']), $estatus, $json, $id]);
            }
            Auditoria::registrar($antes ? 'actualizar_eir' : 'crear_eir', 'tbl_2_m12_base', $id, $antes, self::buscar($id));
            return $id;
        });
    }

    private static function buscar(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT b.*,c.numero,e.nombre AS estado FROM tbl_2_m12_base b JOIN tbl_2_contenedores c ON c.id=b.contenedor_id JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m12' WHERE b.id=?");
        $s->execute([$id]);
        $f = $s->fetch();
        if (!$f) {
            throw new RutaNoEncontrada('Informe EIR inexistente.');
        }
        $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($f['datos_json']);
        return $f;
    }

    public static function obtener(int $id): array
    {
        Permisos::exigir('m12', 'ver');
        return self::buscar($id);
    }

    public static function historial(int $id): array
    {
        self::obtener($id);
        $s = Db::conexion()->prepare('SELECT a.accion,a.created_at,u.nombre AS usuario FROM tbl_2_auditoria a LEFT JOIN tbl_2_usuarios u ON u.id=a.usuario_id WHERE a.tabla=? AND a.registro_id=? ORDER BY a.id DESC');
        $s->execute(['tbl_2_m12_base', $id]);
        return $s->fetchAll();
    }

    public static function listar(string $q = '', int $pagina = 1): array
    {
        Permisos::exigir('m12', 'ver');
        $s = Db::conexion()->prepare('SELECT id FROM tbl_2_m12_base WHERE codigo LIKE :q OR contenedor_id IN(SELECT id FROM tbl_2_contenedores WHERE numero LIKE :q) ORDER BY id DESC LIMIT 21 OFFSET :o');
        $s->bindValue(':q', '%' . $q . '%');
        $s->bindValue(':o', (max(1, $pagina) - 1) * 20, \PDO::PARAM_INT);
        $s->execute();
        return array_map(fn($id) => self::buscar((int) $id), $s->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function contenedores(): array
    {
        return Db::conexion()->query('SELECT id,numero FROM tbl_2_contenedores ORDER BY numero')->fetchAll();
    }
}
