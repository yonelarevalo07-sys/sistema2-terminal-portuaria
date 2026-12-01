<?php

namespace App\Modulos\M18Tickets;

use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Config;
use App\Nucleo\Contexto;
use App\Nucleo\Db;
use App\Nucleo\Permisos;
use App\Nucleo\RutaNoEncontrada;

class Reglas
{
    public static function peso(string $valor):string {
        $valor=trim($valor);
        if(!preg_match('/^(\d{1,6})(?:\.(\d{1,3}))?$/D',$valor,$m))throw new \InvalidArgumentException('El VGM debe ser un peso positivo en kg, con hasta tres decimales.');
        $mil=(int)$m[1]*1000+(int)str_pad($m[2]??'',3,'0');
        if($mil<1||$mil>100000000)throw new \InvalidArgumentException('El peso VGM debe ser mayor que cero y hasta 100000 kg.');
        return intdiv($mil,1000).'.'.str_pad((string)($mil%1000),3,'0',STR_PAD_LEFT);
    }
    public static function seguro(string $texto,int $ancho):string {
        $texto=preg_replace('/[\x00-\x1F\x7F]/u',' ',$texto);
        if(!is_string($texto))throw new \InvalidArgumentException('Texto de ticket inválido.');
        return mb_strimwidth(trim($texto),0,$ancho,'…','UTF-8');
    }
    public static function escpos(string $texto):string {
        $ascii=iconv('UTF-8','CP437//TRANSLIT',$texto);
        if($ascii===false)throw new \RuntimeException('No se pudo codificar el ticket para impresión.');
        return "\x1B@".$ascii."\n\n\x1DV\x00";
    }
}

class Modelo
{
    private static function buscar(int $id): array
    {
        $s = Db::conexion()->prepare("SELECT b.*,c.numero,e.nombre AS estado FROM tbl_2_m18_base b JOIN tbl_2_contenedores c ON c.id=b.contenedor_id JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m18' WHERE b.id=?");
        $s->execute([$id]);
        $f = $s->fetch();
        if (!$f) {
            throw new RutaNoEncontrada('Ticket inexistente.');
        }
        $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($f['datos_json']);
        return $f;
    }

    public static function obtener(int $id): array
    {
        Permisos::exigir('m18', 'ver');
        return self::buscar($id);
    }

    private static function contexto(): void
    {
        if (Contexto::modulo() !== 'm18') {
            throw new \LogicException('Contexto de tickets incorrecto.');
        }
    }

    private static function ancho(): int
    {
        $v = Db::conexion()->query("SELECT valor FROM tbl_2_m18_config WHERE parametro='ancho_caracteres'")->fetchColumn();
        if (filter_var($v, FILTER_VALIDATE_INT) === false || (int) $v < 24 || (int) $v > 80) {
            throw new \RuntimeException('Ancho de ticket inválido.');
        }
        return (int) $v;
    }

    private static function carpeta(): string
    {
        $impresora = Db::conexion()->query("SELECT valor FROM tbl_2_m18_config WHERE parametro='impresora'")->fetchColumn();
        if ($impresora !== 'archivo') {
            throw new \RuntimeException('Esta instalación admite impresión en archivo; configure impresora=archivo.');
        }
        $carpeta = (string) Config::get('tickets.ruta', __DIR__ . '/../../../storage/tickets');
        if (!is_dir($carpeta) && !mkdir($carpeta, 0750, true) && !is_dir($carpeta)) {
            throw new \RuntimeException('No se pudo crear la carpeta de tickets.');
        }
        return $carpeta;
    }

    private static function escribir(string $texto, string $codigo, int $copia): array
    {
        $carpeta = self::carpeta();
        $nombre = $codigo . '-' . sprintf('%02d', $copia) . '.bin';
        $ruta = $carpeta . DIRECTORY_SEPARATOR . $nombre;
        $f = fopen($ruta, 'x');
        if ($f === false) {
            throw new \RuntimeException('No se pudo crear el archivo del ticket.');
        }
        try {
            $bytes = Reglas::escpos($texto);
            if (fwrite($f, $bytes) !== strlen($bytes)) {
                throw new \RuntimeException('No se pudo escribir el ticket completo.');
            }
        } catch (\Throwable $e) {
            fclose($f);
            unlink($ruta);
            throw $e;
        }
        fclose($f);
        return [$ruta, $nombre];
    }

    private static function gate(int $paso): array
    {
        $s = Db::conexion()->prepare("SELECT g.id,g.codigo,g.contenedor_id,g.datos_json,c.numero FROM tbl_2_m5_base g JOIN tbl_2_estatus e ON e.id=g.estatus_id AND e.modulo='m05' AND e.nombre='Registrado' JOIN tbl_2_contenedores c ON c.id=g.contenedor_id WHERE g.id=?");
        $s->execute([$paso]);
        $g = $s->fetch();
        if (!$g) {
            throw new \DomainException('Seleccione un paso Gate registrado.');
        }
        $g['datos'] = json_decode($g['datos_json'], true, 512, JSON_THROW_ON_ERROR);
        return $g;
    }

    private static function contenedor(int $id): string
    {
        $s = Db::conexion()->prepare('SELECT numero FROM tbl_2_contenedores WHERE id=?');
        $s->execute([$id]);
        $numero = $s->fetchColumn();
        if ($numero === false) {
            throw new \InvalidArgumentException('Contenedor inexistente.');
        }
        return (string) $numero;
    }

    public static function ticketActivoPorPaso(int $paso): bool
    {
        $s = Db::conexion()->prepare("SELECT 1 FROM tbl_2_m18_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m18' AND e.nombre<>'Anulado' WHERE CAST(json_extract(b.datos_json,'\$.paso_gate_id') AS INTEGER)=? LIMIT 1");
        $s->execute([$paso]);
        return (bool) $s->fetchColumn();
    }

    public static function emitirGate(int $paso): int
    {
        Permisos::exigir('m18', 'crear');
        self::contexto();
        return Db::transaccion(function () use ($paso): int {
            $g = self::gate($paso);
            if (self::ticketActivoPorPaso($paso)) {
                throw new \DomainException('El paso Gate ya tiene un ticket activo.');
            }
            $a = self::ancho();
            $lineas = [
                'TERMINAL BAHIA SERENA',
                'TICKET GATE',
                str_repeat('-', min($a, 48)),
                'Paso: ' . Reglas::seguro($g['codigo'], $a - 6),
                'Contenedor: ' . $g['numero'],
                'Tipo: ' . Reglas::seguro((string) ($g['datos']['tipo'] ?? ''), $a - 6),
                'Fecha: ' . Reglas::seguro((string) ($g['datos']['fecha_hora'] ?? ''), $a - 7),
                'Placa: ' . Reglas::seguro((string) ($g['datos']['placa'] ?? ''), $a - 7),
            ];
            $texto = implode("\n", array_map(fn($l) => Reglas::seguro($l, $a), $lineas));
            return self::crear('gate', (int) $g['contenedor_id'], $paso, null, $texto);
        });
    }

    public static function emitirVgm(int $contenedor, string $peso): int
    {
        Permisos::exigir('m18', 'crear');
        self::contexto();
        $peso = Reglas::peso($peso);
        return Db::transaccion(function () use ($contenedor, $peso): int {
            $numero = self::contenedor($contenedor);
            $a = self::ancho();
            $texto = implode(
                "\n",
                [
                    'TERMINAL BAHIA SERENA',
                    'TICKET VGM',
                    str_repeat('-', min($a, 48)),
                    'Contenedor: ' . $numero,
                    'Peso verificado: ' . $peso . ' kg',
                    'Fecha: ' . gmdate(DATE_ATOM),
                ]
            );
            return self::crear('vgm', $contenedor, null, $peso, $texto);
        });
    }

    private static function crear(string $tipo, int $contenedor, ?int $paso, ?string $peso, string $texto): int
    {
        $p = Db::conexion();
        $codigo = 'TCK-' . strtoupper(bin2hex(random_bytes(5)));
        $datos = [
            'tipo' => $tipo,
            'paso_gate_id' => $paso,
            'peso_vgm_kg' => $peso,
            'contenido_texto' => $texto,
            'archivos' => [],
            'reimpresiones' => 0,
        ];
        $p->prepare("INSERT INTO tbl_2_m18_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m18' AND nombre='Emitido'),?,?)")->execute([$codigo, 'Ticket ' . strtoupper($tipo), $contenedor, json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        $id = (int) $p->lastInsertId();
        $ruta = null;
        try {
            [$ruta, $nombre] = self::escribir($texto, $codigo, 1);
            $datos['archivos'][] = $nombre;
            $p->prepare('UPDATE tbl_2_m18_base SET datos_json=? WHERE id=?')->execute([json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            $p->prepare('INSERT INTO rel_2_m18_entidad(m18_id,usuario_id) VALUES(?,?)')->execute([$id, Auth::usuario()['id']]);
            Auditoria::registrar('emitir_ticket', 'tbl_2_m18_base', $id, null, self::buscar($id));
            return $id;
        } catch (\Throwable $e) {
            if ($ruta !== null && is_file($ruta)) {
                unlink($ruta);
            }
            throw $e;
        }
    }

    public static function reimprimir(int $id): void
    {
        Permisos::exigir('m18', 'editar');
        self::contexto();
        Db::transaccion(function () use ($id): void {
            $antes = self::buscar($id);
            if ($antes['estado'] === 'Anulado') {
                throw new \DomainException('El ticket anulado no se reimprime.');
            }
            $datos = $antes['datos'];
            $copia = count($datos['archivos']) + 1;
            $ruta = null;
            try {
                [$ruta, $nombre] = self::escribir($datos['contenido_texto'], $antes['codigo'], $copia);
                $datos['archivos'][] = $nombre;
                $datos['reimpresiones']++;
                Db::conexion()->prepare("UPDATE tbl_2_m18_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m18' AND nombre='Reimpreso'),datos_json=? WHERE id=?")->execute([json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
                Auditoria::registrar('reimprimir_ticket', 'tbl_2_m18_base', $id, $antes, self::buscar($id));
            } catch (\Throwable $e) {
                if ($ruta !== null && is_file($ruta)) {
                    unlink($ruta);
                }
                throw $e;
            }
        });
    }

    public static function anular(int $id, string $motivo): void
    {
        Permisos::exigir('m18', 'borrar');
        self::contexto();
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 500) {
            throw new \InvalidArgumentException('Indique un motivo de 5 a 500 caracteres.');
        }
        Db::transaccion(function () use ($id, $motivo): void {
            $antes = self::buscar($id);
            if ($antes['estado'] === 'Anulado') {
                throw new \DomainException('El ticket ya está anulado.');
            }
            $datos = $antes['datos'];
            $datos['motivo_anulacion'] = $motivo;
            $datos['anulado_en'] = gmdate(DATE_ATOM);
            Db::conexion()->prepare("UPDATE tbl_2_m18_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m18' AND nombre='Anulado'),datos_json=? WHERE id=?")->execute([json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
            Auditoria::registrar('anular_ticket', 'tbl_2_m18_base', $id, $antes, self::buscar($id));
        });
    }

    public static function listar(int $pagina = 1): array
    {
        Permisos::exigir('m18', 'ver');
        $s = Db::conexion()->prepare('SELECT id FROM tbl_2_m18_base ORDER BY id DESC LIMIT 21 OFFSET ?');
        $s->bindValue(1, (max(1, $pagina) - 1) * 20, \PDO::PARAM_INT);
        $s->execute();
        return array_map(fn($id) => self::buscar((int) $id), $s->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function pasos(): array
    {
        Permisos::exigir('m18', 'crear');
        $s = Db::conexion()->query("SELECT g.id,g.codigo,c.numero FROM tbl_2_m5_base g JOIN tbl_2_estatus e ON e.id=g.estatus_id AND e.modulo='m05' AND e.nombre='Registrado' JOIN tbl_2_contenedores c ON c.id=g.contenedor_id ORDER BY g.id DESC LIMIT 500");
        return array_values(array_filter($s->fetchAll(), fn($f) => !self::ticketActivoPorPaso((int) $f['id'])));
    }

    public static function contenedores(): array
    {
        Permisos::exigir('m18', 'crear');
        return Db::conexion()->query('SELECT id,numero FROM tbl_2_contenedores ORDER BY numero')->fetchAll();
    }
}
