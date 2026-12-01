<?php

namespace App\Modulos\M00Admin;

use App\Compartido\{Administracion, RegistroEmpleados};
use App\Nucleo\{Auditoria, Db, Permisos, Validador};
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;

final class Modelo
{
    public const ALTAS_CATALOGO = [
        'naviera' => 'Naviera registrada.',
        'buque' => 'Buque registrado.',
        'contenedor' => 'Contenedor registrado.',
    ];

    private const TABLAS_CATALOGO = [
        'naviera' => 'tbl_2_navieras',
        'buque' => 'tbl_2_buques',
        'contenedor' => 'tbl_2_contenedores',
    ];

    public static function datos(): array
    {
        $pdo = Db::conexion();
        return [
            'usuarios' => $pdo->query('SELECT u.id,u.nombre,u.email,u.rol_id,u.activo,r.nombre AS rol FROM tbl_2_usuarios u JOIN tbl_2_roles r ON r.id=u.rol_id ORDER BY u.id')->fetchAll(),
            'roles' => $pdo->query('SELECT id,nombre FROM tbl_2_roles ORDER BY id')->fetchAll(),
            'rolesEmpleados' => RegistroEmpleados::roles(),
            'solicitudes' => RegistroEmpleados::pendientes(),
            'permisos' => $pdo->query('SELECT p.*,r.nombre AS rol FROM tbl_2_permisos p JOIN tbl_2_roles r ON r.id=p.rol_id ORDER BY p.rol_id,p.modulo')->fetchAll(),
            'auditoria' => $pdo->query('SELECT a.accion,a.tabla,a.registro_id,a.created_at,u.nombre FROM tbl_2_auditoria a LEFT JOIN tbl_2_usuarios u ON u.id=a.usuario_id ORDER BY a.id DESC LIMIT 10')->fetchAll(),
        ];
    }

    public static function guardarUsuario(array $datos): void
    {
        Administracion::usuario($datos);
    }

    public static function guardarPermiso(array $datos): void
    {
        Administracion::permiso($datos);
    }

    public static function activarSolicitud(int $usuario, int $rol): void
    {
        RegistroEmpleados::activar($usuario, $rol);
    }

    public static function catalogo(string $busqueda = ''): array
    {
        Permisos::exigir('admin', 'ver');
        $pdo = Db::conexion();
        $filas = [
            'navieras' => $pdo->query('SELECT id,codigo,nombre FROM tbl_2_navieras ORDER BY nombre,codigo')->fetchAll(),
        ];
        $consultas = [
            'navierasRecientes' => ['SELECT n.id,n.codigo,n.nombre FROM tbl_2_navieras n', 'n.id', ['n.codigo', 'n.nombre']],
            'buquesRecientes' => ['SELECT b.id,b.imo,b.nombre,n.nombre AS naviera FROM tbl_2_buques b JOIN tbl_2_navieras n ON n.id=b.naviera_id', 'b.id', ['b.imo', 'b.nombre', 'n.nombre', 'n.codigo']],
            'contenedoresRecientes' => ['SELECT c.id,c.numero,c.tipo,c.tamano,n.nombre AS naviera FROM tbl_2_contenedores c LEFT JOIN tbl_2_navieras n ON n.id=c.naviera_id', 'c.id', ['c.numero', 'n.nombre', 'n.codigo']],
        ];

        $masCoincidencias = false;
        foreach ($consultas as $grupo => [$sql, $id, $campos]) {
            if ($busqueda === '') {
                $filas[$grupo] = $pdo->query("$sql ORDER BY $id DESC LIMIT 20")->fetchAll();
                continue;
            }
            $donde = implode(' OR ', array_map(static fn(string $campo): string => "$campo LIKE :patron ESCAPE char(92)", $campos));
            $consulta = $pdo->prepare("$sql WHERE $donde ORDER BY (" . $campos[0] . " = :exacto COLLATE NOCASE) DESC, $id DESC LIMIT 21");
            $patron = '%' . strtr($busqueda, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
            $consulta->execute(['patron' => $patron, 'exacto' => $busqueda]);
            $coincidencias = $consulta->fetchAll();
            $masCoincidencias = $masCoincidencias || count($coincidencias) > 20;
            $filas[$grupo] = array_slice($coincidencias, 0, 20);
        }
        return $filas + ['masCoincidencias' => $masCoincidencias];
    }

    public static function crearEnCatalogo(string $tipo, array $entrada): int
    {
        Permisos::exigir('admin', 'editar');
        return Db::transaccion(function () use ($tipo, $entrada): int {
            [$campos, $identificador, $duplicado] = match ($tipo) {
                'naviera' => [self::camposNaviera($entrada), 'codigo', 'El código de naviera ya está registrado.'],
                'buque' => [self::camposBuque($entrada), 'imo', 'El número IMO ya está registrado.'],
                'contenedor' => [self::camposContenedor($entrada), 'numero', 'El número de contenedor ya está registrado.'],
                default => throw new InvalidArgumentException('Seleccione un catálogo válido.'),
            };

            $tabla = self::TABLAS_CATALOGO[$tipo];
            $pdo = Db::conexion();
            // Conserva la identidad de los registros eliminados en la auditoría.
            $siguiente = $pdo->prepare("SELECT MAX(COALESCE((SELECT MAX(id) FROM $tabla),0),
                COALESCE((SELECT MAX(registro_id) FROM tbl_2_auditoria WHERE tabla=?),0)) + 1");
            $siguiente->execute([$tabla]);
            $id = (int) $siguiente->fetchColumn();
            $campos = ['id' => $id] + $campos;
            $columnas = implode(',', array_keys($campos));
            $marcadores = implode(',', array_fill(0, count($campos), '?'));
            $consulta = $pdo->prepare("INSERT INTO $tabla ($columnas) VALUES ($marcadores) ON CONFLICT ($identificador) DO NOTHING");
            $consulta->execute(array_values($campos));
            if ($consulta->rowCount() === 0) {
                throw new InvalidArgumentException($duplicado);
            }
            Auditoria::registrar('crear_' . $tipo, $tabla, $id, null, $campos);
            return $id;
        });
    }

    public static function fichaCatalogo(string $tipo, int $id): ?array
    {
        Permisos::exigir('admin', 'editar');
        $tabla = self::TABLAS_CATALOGO[$tipo] ?? throw new InvalidArgumentException('Seleccione un catálogo válido.');
        $consulta = Db::conexion()->prepare("SELECT * FROM $tabla WHERE id=?");
        $consulta->execute([$id]);
        return $consulta->fetch() ?: null;
    }

    public static function eliminarDeCatalogo(string $tipo, int $id): void
    {
        Permisos::exigir('admin', 'editar');
        Db::transaccion(function () use ($tipo, $id): void {
            $antes = self::fichaCatalogo($tipo, $id);
            if ($antes === null) {
                return;
            }
            $enUso = 'Este registro está vinculado a operaciones o a otros datos del catálogo.';
            if (self::tieneReferenciasJson($tipo, $id)) {
                throw new DomainException($enUso);
            }

            $tabla = self::TABLAS_CATALOGO[$tipo];
            try {
                $borrar = Db::conexion()->prepare("DELETE FROM $tabla WHERE id=?");
                $borrar->execute([$id]);
            } catch (PDOException $error) {
                if (str_contains($error->errorInfo[2] ?? '', 'FOREIGN KEY constraint failed')) {
                    throw new DomainException($enUso, 0, $error);
                }
                throw $error;
            }
            Auditoria::registrar('eliminar_' . $tipo, $tabla, $id, $antes, null);
        });
    }

    private static function tieneReferenciasJson(string $tipo, int $id): bool
    {
        $sql = match ($tipo) {
            'naviera' => <<<'SQL'
                SELECT EXISTS(
                    SELECT 1 FROM tbl_2_m16_base
                    WHERE CAST(json_extract(datos_json,'$.naviera_id') AS INTEGER)=:id
                )
                SQL,
            'buque' => <<<'SQL'
                SELECT EXISTS(
                    SELECT 1 FROM tbl_2_movimientos
                    WHERE modulo='m04' AND CAST(json_extract(detalle_json,'$.buque_id') AS INTEGER)=:id
                )
                SQL,
            'contenedor' => <<<'SQL'
                SELECT EXISTS(
                    SELECT 1 FROM tbl_2_m4_base AS visita, json_each(visita.datos_json,'$.manifiesto.contenedores') AS unidad
                    WHERE CAST(unidad.value AS INTEGER)=:id
                    UNION ALL
                    SELECT 1 FROM tbl_2_m4_base AS visita, json_each(visita.datos_json,'$.secuencia') AS paso
                    WHERE CAST(json_extract(CASE WHEN paso.type='object' THEN paso.value END,'$.contenedor_id') AS INTEGER)=:id
                    UNION ALL
                    SELECT 1 FROM tbl_2_m1_base AS plan, json_each(plan.datos_json,'$.celdas') AS celda
                    WHERE CAST(json_extract(CASE WHEN celda.type='object' THEN celda.value END,'$.contenedor_id') AS INTEGER)=:id
                )
                SQL,
        };
        $consulta = Db::conexion()->prepare($sql);
        $consulta->bindValue(':id', $id, PDO::PARAM_INT);
        $consulta->execute();
        return (bool) $consulta->fetchColumn();
    }

    private static function camposNaviera(array $entrada): array
    {
        $codigo = strtoupper(self::texto($entrada, 'codigo'));
        if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,31}$/D', $codigo)) {
            throw new InvalidArgumentException('Escriba un código de naviera de hasta 32 caracteres con letras, números, guion o guion bajo.');
        }
        return ['codigo' => $codigo, 'nombre' => self::nombre($entrada)];
    }

    private static function camposBuque(array $entrada): array
    {
        $imo = self::texto($entrada, 'imo');
        if (!preg_match('/^[0-9]{7}$/D', $imo)) {
            throw new InvalidArgumentException('Escriba un número IMO de 7 dígitos.');
        }
        $dimensiones = [
            'eslora' => self::texto($entrada, 'eslora'),
            'calado' => self::texto($entrada, 'calado'),
        ];
        $regla = 'requerido|decimal';
        if (Validador::validar($dimensiones, ['eslora' => $regla, 'calado' => $regla])
            || (float) $dimensiones['eslora'] <= 0 || (float) $dimensiones['calado'] <= 0) {
            throw new InvalidArgumentException('Ingrese una eslora y un calado mayores que cero, en metros.');
        }
        return [
            'imo' => $imo,
            'nombre' => self::nombre($entrada),
            'naviera_id' => self::naviera($entrada),
            'eslora' => (float) $dimensiones['eslora'],
            'calado' => (float) $dimensiones['calado'],
        ];
    }

    private static function camposContenedor(array $entrada): array
    {
        $numero = strtoupper(self::texto($entrada, 'numero'));
        $tamano = self::texto($entrada, 'tamano');
        if (!preg_match('/^[A-Z]{3}[UJZ][0-9]{7}$/D', $numero)) {
            throw new InvalidArgumentException('Escriba el número del contenedor con cuatro letras y siete dígitos. La cuarta letra debe ser U, J o Z.');
        }
        if (!in_array($tamano, ['20', '40'], true)) {
            throw new InvalidArgumentException('Seleccione un tamaño de 20 o 40 pies.');
        }
        $reefer = (int) (($entrada['es_reefer'] ?? null) === '1');
        return [
            'numero' => $numero,
            'tipo' => $reefer ? 'Reefer' : 'Dry',
            'tamano' => (int) $tamano,
            'naviera_id' => self::naviera($entrada, opcional: true),
            'es_reefer' => $reefer,
            'es_hazmat' => (int) (($entrada['es_hazmat'] ?? null) === '1'),
            'vacio' => (int) (($entrada['vacio'] ?? null) === '1'),
        ];
    }

    private static function naviera(array $entrada, bool $opcional = false): ?int
    {
        $valor = $entrada['naviera_id'] ?? '';
        if ($opcional && $valor === '') {
            return null;
        }
        $id = is_string($valor) ? filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if ($id === false) {
            throw new InvalidArgumentException('Seleccione una naviera válida.');
        }
        $consulta = Db::conexion()->prepare('SELECT 1 FROM tbl_2_navieras WHERE id=?');
        $consulta->execute([$id]);
        if (!$consulta->fetchColumn()) {
            throw new InvalidArgumentException('La naviera seleccionada ya no está disponible.');
        }
        return $id;
    }

    private static function nombre(array $entrada): string
    {
        $nombre = self::texto($entrada, 'nombre');
        if ($nombre === '' || mb_strlen($nombre) > 120) {
            throw new InvalidArgumentException('Escriba un nombre de hasta 120 caracteres.');
        }
        return $nombre;
    }

    private static function texto(array $entrada, string $campo): string
    {
        $valor = $entrada[$campo] ?? '';
        return is_string($valor) ? trim($valor) : '';
    }
}
