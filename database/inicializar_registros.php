<?php

use App\Modulos\M19Precintos\Firma;
use App\Nucleo\{Auth, Claves, Config, Contexto, Db, Migrador, Roles};

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$raiz = dirname(__DIR__);
require $raiz . '/vendor/autoload.php';
Config::cargar($raiz . '/config/config.registros.php');

const CORREO_PLANTILLA = 'entrega@demo.invalid';

try {
    $preparar = ($argv[1] ?? null) === '--preparar-entrega';
    $carpetaClaves = dirname(Config::get('claves.jwt_privada'));
    foreach ([$carpetaClaves, Config::get('logs.ruta')] as $carpeta) {
        if (!is_dir($carpeta) && !@mkdir($carpeta, 0700, true) && !is_dir($carpeta)) {
            throw new RuntimeException('No se pudo preparar el espacio para los registros.');
        }
    }

    $bloqueo = fopen(dirname(Config::get('db.ruta')) . '/inicio.lock', 'c');
    if ($bloqueo === false || !flock($bloqueo, LOCK_EX)) {
        throw new RuntimeException('No se pudo bloquear la inicialización.');
    }

    try {
        Claves::crear($carpetaClaves);
        if (!is_file(Config::get('claves.jwt_privada')) || !is_file(Config::get('claves.jwt_publica'))) {
            throw new RuntimeException('Falta una parte del par de claves de acceso.');
        }

        Migrador::ejecutar(__DIR__ . '/migraciones');
        Roles::sembrar();
        $pdo = Db::conexion();
        if (!(bool) $pdo->query('SELECT 1 FROM tbl_2_m2_base LIMIT 1')->fetchColumn()) {
            Db::transaccion(static function (): void {
                require __DIR__ . '/semillas/m02_patio.php';
            });
        }

        $vacia = !(bool) $pdo->query('SELECT 1 FROM tbl_2_usuarios LIMIT 1')->fetchColumn();
        $buscar = $pdo->prepare('SELECT id FROM tbl_2_usuarios WHERE email=? AND rol_id=1 AND activo=0');
        $buscar->execute([CORREO_PLANTILLA]);
        $plantilla = (int) $buscar->fetchColumn();
        if ($preparar && !$vacia) {
            throw new RuntimeException('La base para empaquetar debe partir de una instalación nueva.');
        }

        if ($vacia || $plantilla) {
            $nombre = 'Administración de práctica';
            $correo = CORREO_PLANTILLA;
            if (!$preparar) {
                echo 'Nombre de la cuenta administradora: ';
                $nombre = trim((string) fgets(STDIN));
                echo 'Correo: ';
                $correo = mb_strtolower(trim((string) fgets(STDIN)));
                if ($nombre === '' || mb_strlen($nombre) > 120 || !filter_var($correo, FILTER_VALIDATE_EMAIL)
                    || str_ends_with($correo, '@demo.invalid')) {
                    throw new InvalidArgumentException('Ingresa un nombre y un correo válido de administración.');
                }
            }

            $accesos = Db::transaccion(static function () use ($pdo, $nombre, $correo, $plantilla, $preparar): array {
                $clave = bin2hex(random_bytes(12));
                $hash = Auth::crearHash($clave);
                if ($plantilla) {
                    $pdo->prepare('UPDATE tbl_2_usuarios SET nombre=?,email=?,password_hash=?,activo=1 WHERE id=?')
                        ->execute([$nombre, $correo, $hash, $plantilla]);
                    // En la plantilla todos los precintos son de práctica y se firman con la clave local.
                    $actualizar = $pdo->prepare('UPDATE tbl_2_m19_base SET datos_json=? WHERE id=?');
                    foreach ($pdo->query('SELECT id,datos_json FROM tbl_2_m19_base')->fetchAll() as $fila) {
                        $datos = json_decode($fila['datos_json'], true, 512, JSON_THROW_ON_ERROR);
                        $datos['firma_hmac'] = Firma::calcular($datos['payload']);
                        $actualizar->execute([Firma::json($datos), $fila['id']]);
                    }
                } else {
                    $pdo->prepare('INSERT INTO tbl_2_usuarios (nombre,email,password_hash,rol_id) VALUES (?,?,?,1)')
                        ->execute([$nombre, $correo, $hash]);
                    $admin = (int) $pdo->lastInsertId();
                    echo "\nPreparando las operaciones de práctica.\n";
                    $cookie = Config::get('cookies.sesion', Auth::COOKIE);
                    $_COOKIE[$cookie] = Auth::emitirToken(['id' => $admin]);
                    Auth::reiniciar();
                    Contexto::establecerModulo('admin');
                    try {
                        $cargar = require __DIR__ . '/semillas/operacion_inicial.php';
                        $cargar();
                    } finally {
                        unset($_COOKIE[$cookie]);
                        Auth::reiniciar();
                        Contexto::reiniciar();
                    }
                    if ($preparar) {
                        $pdo->prepare('UPDATE tbl_2_usuarios SET activo=0 WHERE id=?')->execute([$admin]);
                        return [];
                    }
                }

                $accesos = [[Roles::NOMBRES[1], $correo, $clave]];
                $insertar = $pdo->prepare('INSERT INTO tbl_2_usuarios (nombre,email,password_hash,rol_id) VALUES (?,?,?,?)');
                foreach (Roles::NOMBRES as $id => $rol) {
                    if ($id === 1) {
                        continue;
                    }
                    $usuario = "rol$id@demo.invalid";
                    $secreto = bin2hex(random_bytes(12));
                    $insertar->execute(["Demo · $rol", $usuario, Auth::crearHash($secreto), $id]);
                    $accesos[] = [$rol, $usuario, $secreto];
                }
                return $accesos;
            });

            if ($accesos) {
                echo "\nGuarda estas credenciales. Se muestran una sola vez.\n";
                foreach ($accesos as [$rol, $usuario, $secreto]) {
                    echo "$rol | Correo: $usuario | Contraseña: $secreto\n";
                }
            }
        }

        echo "Base de registros propios lista.\n";
    } finally {
        flock($bloqueo, LOCK_UN);
        fclose($bloqueo);
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
