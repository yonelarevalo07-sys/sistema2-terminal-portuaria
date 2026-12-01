<?php

namespace App\Nucleo;

use LogicException;

/**
 * Enrutador: resuelve método + URI a una acción y su permiso.
 * No instancia controladores ni valida permisos; solo devuelve lo resuelto.
 * Formato de ruta: [METODO, '/ruta/{param}', [Clase::class, 'accion'], 'mXX.accion']
 */
class Enrutador
{
    /** @var array<int, array{metodo: string, patron: string, forma: string, regex: string, accion: array, permiso: string, nparams: int}> */
    private static array $rutas = [];

    /** Borra todas las rutas registradas (útil en pruebas). */
    public static function vaciar(): void
    {
        self::$rutas = [];
    }

    public static function registrar(array $rutas): void
    {
        foreach ($rutas as $definicion) {
            if (!is_array($definicion) || count($definicion) < 4 || !is_string($definicion[0] ?? null)
                || !is_string($definicion[1] ?? null) || !is_array($definicion[2] ?? null) || !is_string($definicion[3] ?? null)) {
                $nombre = is_array($definicion) && is_string($definicion[1] ?? null) ? $definicion[1] : '(desconocida)';
                throw new LogicException("Ruta mal formada: $nombre (se espera [METODO, patron, [Clase, accion], permiso])");
            }
            [$metodo, $patron, $accion, $permiso] = $definicion;
            if ($permiso !== 'publico' && !preg_match('/^[a-z][a-z0-9]*\.(ver|crear|editar|borrar)$/D', $permiso)) {
                throw new LogicException("Permiso de ruta inválido: $permiso");
            }
            $metodo = strtoupper($metodo);
            $patron = self::normalizar($patron);
            // Forma sin nombres de parámetro: /m05/{id} y /m05/{codigo} son la misma ruta.
            $forma = preg_replace('#\{\w+\}#', '{}', $patron);
            foreach (self::$rutas as $existente) {
                if ($existente['metodo'] === $metodo && $existente['forma'] === $forma) {
                    throw new LogicException("Ruta duplicada: $metodo $patron");
                }
            }
            // Se escapan las partes literales; solo {nombre} queda como grupo de captura.
            $partes = preg_split('#(\{\w+\})#', $patron, -1, PREG_SPLIT_DELIM_CAPTURE);
            $regex = '';
            foreach ($partes as $i => $parte) {
                $regex .= $i % 2 === 1
                    ? '(?P<' . substr($parte, 1, -1) . '>[^/]+)'
                    : preg_quote($parte, '#');
            }
            self::$rutas[] = [
                'metodo' => $metodo,
                'patron' => $patron,
                'forma' => $forma,
                'regex' => '#^' . $regex . '$#',
                'accion' => $accion,
                'permiso' => $permiso,
                'nparams' => substr_count($forma, '{}'),
            ];
        }
        // Prioridad: menos parámetros primero (un literal gana a {id}); usort es estable, se conserva el orden de registro.
        usort(self::$rutas, fn(array $a, array $b) => $a['nparams'] <=> $b['nparams']);
    }

    /** Registra las rutas declaradas por el controlador de cada módulo. */
    public static function cargarModulos(string $carpeta, string $espacio = 'App\\Modulos'): void
    {
        $archivos = glob(rtrim($carpeta, '/\\\\') . '/*/Controlador.php') ?: [];
        sort($archivos);
        foreach ($archivos as $archivo) {
            require_once $archivo;
            $controlador = $espacio . '\\' . basename(dirname($archivo)) . '\\Controlador';
            self::registrar($controlador::rutas());
        }
    }

    /** @return array{accion: array, params: array<string, string>, permiso: string} */
    public static function resolver(string $metodo, string $uri): array
    {
        $metodo = strtoupper($metodo);
        if ($metodo === 'HEAD') {
            $metodo = 'GET';
        }
        $ruta = self::normalizar(explode('?', $uri, 2)[0]);

        foreach (self::$rutas as $r) {
            if ($r['metodo'] === $metodo && preg_match($r['regex'], $ruta, $m)) {
                $params = array_map('rawurldecode', array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY));
                return ['accion' => $r['accion'], 'params' => $params, 'permiso' => $r['permiso']];
            }
        }
        throw new RutaNoEncontrada("No hay ruta para $metodo $ruta");
    }

    /** Quita la barra final (salvo en la raíz). */
    private static function normalizar(string $ruta): string
    {
        return $ruta === '/' ? '/' : (rtrim($ruta, '/') ?: '/');
    }
}
