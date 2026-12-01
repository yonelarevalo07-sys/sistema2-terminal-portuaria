<?php
namespace App\Nucleo;

use InvalidArgumentException;
use Throwable;

class Vista
{
    private const MODULOS = [
        'acceso' => 'M00Acceso',
        'registro' => 'M00Acceso',
        'admin' => 'M00Admin',
        'inicio' => 'M00Inicio',
        'm01' => 'M01Estiba',
        'm02' => 'M02Patio',
        'm02/patio3d' => 'M02Patio3D',
        'm03' => 'M03Maquinas',
        'm04' => 'M04OperacionesBuque',
        'm05' => 'M05Gate',
        'm06' => 'M06Reefer',
        'm07' => 'M07Hazmat',
        'm08' => 'M08Cfs',
        'm09' => 'M09Tasas',
        'm10' => 'M10Demoras',
        'm11' => 'M11Mantenimiento',
        'm12' => 'M12Eir',
        'm13' => 'M13Pbip',
        'm14' => 'M14Batimetria',
        'm15' => 'M15Practicaje',
        'm16' => 'M16Vacios',
        'm17' => 'M17Reportes',
        'm18' => 'M18Tickets',
        'm19' => 'M19Precintos',
        'm20' => 'M20Tiempos',
    ];

    public static function mostrar(string $plantilla, array $datos = []): void
    {
        if (!preg_match('/^[a-zA-Z0-9_\/]+$/D', $plantilla)) throw new InvalidArgumentException('Plantilla inválida.');
        $modulo = self::MODULOS[$plantilla] ?? self::MODULOS[explode('/', $plantilla, 2)[0]] ?? null;
        $archivo = $modulo === null
            ? __DIR__ . '/../vistas/' . $plantilla . '.php'
            : __DIR__ . '/../Modulos/' . $modulo . '/Vista.php';
        if (!is_file($archivo)) throw new \RuntimeException('Plantilla inexistente.');
        $usuario = Auth::usuario();
        self::renderizar($archivo, $datos, $usuario, $usuario ? Permisos::menu() : [],
            Http::avisoCifrado(Db::cifrada(), (string) Config::get('entorno')), $plantilla);
    }

    /** El error conserva el marco incluso si la conexión o la sesión fallaron. */
    public static function mostrarError(int $codigo): void
    {
        $codigo = in_array($codigo, [403,404,419], true) ? $codigo : 500;
        $usuario = null; $menu = [];
        $aviso = Http::avisoCifrado(false, (string) Config::get('entorno'));
        try {
            $usuario = Auth::usuario();
            $menu = $usuario ? Permisos::menu() : [];
            $aviso = Http::avisoCifrado(Db::cifrada(), (string) Config::get('entorno'));
        } catch (Throwable) { $usuario = null; $menu = []; }
        self::renderizar(__DIR__ . '/../vistas/errores/' . $codigo . '.php',
            ['titulo' => 'Aviso del sistema'], $usuario, $menu, $aviso);
    }

    private static function renderizar(string $archivo, array $variables, ?array $usuario, array $menu, string $avisoCifrado, ?string $seccionVista = null): void
    {
        extract($variables, EXTR_SKIP);
        $nivel = ob_get_level();
        ob_start();
        try {
            require $archivo;
            $contenido = ob_get_clean();
        } catch (Throwable $error) {
            while (ob_get_level() > $nivel) ob_end_clean();
            throw $error;
        }
        require __DIR__ . '/../vistas/marco.php';
    }

    public static function json(array $datos, int $codigo = 200): void
    {
        if ($codigo < 100 || $codigo > 599) throw new InvalidArgumentException('Código HTTP inválido.');
        $json = json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        echo $json;
    }
}
