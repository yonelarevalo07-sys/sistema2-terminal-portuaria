<?php

namespace App\Compartido;

use App\Nucleo\{Auditoria, Auth, Db, Permisos};
use InvalidArgumentException;

/** Solicitudes públicas de empleados; Administración revisa el rol y habilita el acceso. */
class RegistroEmpleados
{
    private const TABLA = 'tbl_2_usuarios';
    private const ULTIMA_ACCION = "(SELECT a.accion FROM tbl_2_auditoria a"
        . " WHERE a.tabla = 'tbl_2_usuarios' AND a.registro_id = u.id"
        . " AND a.accion IN ('solicitar_cuenta', 'crear_usuario', 'editar_usuario', 'activar_cuenta')"
        . ' ORDER BY a.id DESC LIMIT 1)';

    /** @return array<array{id: int, nombre: string}> */
    public static function roles(bool $incluirAdministrador = false): array
    {
        $sql = 'SELECT id, nombre FROM tbl_2_roles';
        if (!$incluirAdministrador) {
            $sql .= " WHERE nombre <> 'Administrador'";
        }
        $filas = Db::conexion()->query($sql . ' ORDER BY id')->fetchAll();
        foreach ($filas as &$fila) {
            $fila['id'] = (int) $fila['id'];
        }
        return $filas;
    }

    /** Guarda una solicitud inactiva, sin iniciar sesión ni aceptar privilegios enviados. */
    public static function solicitar(array $d): int
    {
        $nombre = is_string($d['nombre'] ?? null) ? trim($d['nombre']) : '';
        $email = is_string($d['email'] ?? null) ? strtolower(trim($d['email'])) : '';
        $clave = $d['clave'] ?? null;
        $confirmacion = $d['confirmacion_clave'] ?? null;
        $rol = self::idRol($d['rol_id'] ?? null);

        if ($nombre === '' || !mb_check_encoding($nombre, 'UTF-8') || mb_strlen($nombre) > 120
            || preg_match('/[\x00-\x1F\x7F]/u', $nombre)) {
            throw new InvalidArgumentException('Ingrese su nombre (máximo 120 caracteres).');
        }
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Ingrese un correo electrónico válido.');
        }
        if (!is_string($clave) || strlen($clave) < 12 || strlen($clave) > 1024 || str_contains($clave, "\0")) {
            throw new InvalidArgumentException('La contraseña debe tener entre 12 y 1024 caracteres.');
        }
        if (!is_string($confirmacion) || $clave !== $confirmacion) {
            throw new InvalidArgumentException('La confirmación de la contraseña no coincide.');
        }

        return Db::transaccion(function () use ($nombre, $email, $clave, $rol): int {
            self::exigirRolEmpleado($rol);
            $pdo = Db::conexion();
            $q = $pdo->prepare('SELECT id FROM tbl_2_usuarios WHERE lower(email) = lower(?)');
            $q->execute([$email]);
            if ($q->fetch() !== false) {
                throw new InvalidArgumentException('El correo ya está registrado.');
            }
            $pdo->prepare('INSERT INTO tbl_2_usuarios (nombre, email, password_hash, rol_id, activo) VALUES (?, ?, ?, ?, 0)')
                ->execute([$nombre, $email, Auth::crearHash($clave), $rol]);
            $id = (int) $pdo->lastInsertId();
            Auditoria::registrar('solicitar_cuenta', self::TABLA, $id, null, [
                'nombre' => $nombre, 'email' => $email, 'rol_id' => $rol, 'activo' => 0,
            ]);
            return $id;
        });
    }

    /** @return array<array{id: int, nombre: string, email: string, rol_id: int, rol: string, created_at: string}> */
    public static function pendientes(): array
    {
        Permisos::exigir('admin', 'ver');
        $filas = Db::conexion()->query(
            'SELECT u.id, u.nombre, u.email, u.rol_id, r.nombre AS rol, u.created_at'
            . ' FROM tbl_2_usuarios u JOIN tbl_2_roles r ON r.id = u.rol_id'
            . " WHERE u.activo = 0 AND " . self::ULTIMA_ACCION . " = 'solicitar_cuenta'"
            . ' ORDER BY u.created_at, u.id'
        )->fetchAll();
        foreach ($filas as &$fila) {
            $fila['id'] = (int) $fila['id'];
            $fila['rol_id'] = (int) $fila['rol_id'];
        }
        return $filas;
    }

    /** Activa una solicitud vigente con el rol revisado por Administración. */
    public static function activar(int $id, int $rol): void
    {
        Permisos::exigir('admin', 'editar');
        Db::transaccion(function () use ($id, $rol): void {
            self::exigirRolEmpleado($rol);
            $pdo = Db::conexion();
            $q = $pdo->prepare(
                'SELECT u.id, u.nombre, u.email, u.rol_id, u.activo FROM tbl_2_usuarios u'
                . ' WHERE u.id = ? AND u.activo = 0 AND ' . self::ULTIMA_ACCION . " = 'solicitar_cuenta'"
            );
            $q->execute([$id]);
            $antes = $q->fetch();
            if ($antes === false) {
                throw new InvalidArgumentException('La solicitud ya no está pendiente de activación.');
            }
            $pdo->prepare('UPDATE tbl_2_usuarios SET activo = 1, rol_id = ? WHERE id = ?')->execute([$rol, $id]);
            $despues = array_replace($antes, ['rol_id' => $rol, 'activo' => 1]);
            Auditoria::registrar('activar_cuenta', self::TABLA, $id, $antes, $despues);
        });
    }

    private static function idRol(mixed $valor): int
    {
        if ((!is_int($valor) && !is_string($valor)) || !preg_match('/^[1-9][0-9]*$/D', (string) $valor)) {
            throw new InvalidArgumentException('Seleccione un tipo de empleado válido.');
        }
        $id = filter_var($valor, FILTER_VALIDATE_INT);
        if ($id === false) {
            throw new InvalidArgumentException('Seleccione un tipo de empleado válido.');
        }
        return $id;
    }

    private static function exigirRolEmpleado(int $rol): void
    {
        $q = Db::conexion()->prepare("SELECT id FROM tbl_2_roles WHERE id = ? AND nombre <> 'Administrador'");
        $q->execute([$rol]);
        if ($q->fetch() === false) {
            throw new InvalidArgumentException('Seleccione un tipo de empleado válido distinto de Administrador.');
        }
    }
}
