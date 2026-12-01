<?php

namespace App\Modulos\M00Admin;

use App\Compartido\DatosPrueba;
use App\Nucleo\{Vista, Permisos, Csrf, RutaNoEncontrada};
class Controlador
{
    public function lista(?string $error = null): void
    {
        Permisos::exigir('admin', 'ver');
        Vista::mostrar(
            'admin',
            [
                'titulo' => 'Usuarios y permisos',
                'error' => $error,
            ] + Modelo::datos()
        );
    }

    public function guardarUsuario(): void
    {
        try {
            Modelo::guardarUsuario($_POST);
            header('Location: /admin', true, 303);
        } catch (\InvalidArgumentException $e) {
            http_response_code(422);
            $this->lista($e->getMessage());
        }
    }

    public function guardarPermiso(): void
    {
        try {
            Modelo::guardarPermiso($_POST);
            header('Location: /admin', true, 303);
        } catch (\InvalidArgumentException $e) {
            http_response_code(422);
            $this->lista($e->getMessage());
        }
    }

    public function activarSolicitud(string $id): void
    {
        Csrf::verificar();
        Permisos::exigir('admin', 'editar');
        try {
            $usuarioId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $rolEnviado = $_POST['rol_id'] ?? null;
            $rol = is_string($rolEnviado) || is_int($rolEnviado)
                ? filter_var($rolEnviado, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($usuarioId === false || $rol === false) {
                throw new \InvalidArgumentException('Selecciona una solicitud y un tipo de empleado válidos.');
            }
            Modelo::activarSolicitud($usuarioId, $rol);
            header('Location: /admin', true, 303);
        } catch (\InvalidArgumentException $e) {
            http_response_code(422);
            $this->lista($e->getMessage());
        }
    }

    public function catalogo(?string $error = null, string $formulario = '', array $entrada = []): void
    {
        Permisos::exigir('admin', 'ver');
        $guardado = $_GET['guardado'] ?? '';
        $guardado = $error === null && is_string($guardado) && isset(Modelo::ALTAS_CATALOGO[$guardado]) ? $guardado : '';
        $eliminado = $_GET['eliminado'] ?? '';
        $eliminado = $error === null && is_string($eliminado) && isset(Modelo::ALTAS_CATALOGO[$eliminado]) ? $eliminado : '';
        $busqueda = $this->busquedaCatalogo();
        Vista::mostrar('admin/catalogo', [
            'titulo' => 'Catálogo operativo',
            'busqueda' => $busqueda,
            'guardado' => $guardado,
            'eliminado' => $eliminado,
            'aviso' => Modelo::ALTAS_CATALOGO[$guardado] ?? null,
            'pruebasCargadas' => $error === null && ($_GET['guardado'] ?? '') === 'pruebas',
            'puedeCargarPruebas' => DatosPrueba::pendiente(),
            'error' => $error,
            'formulario' => $formulario,
            'entrada' => $entrada,
        ] + Modelo::catalogo($busqueda));
    }

    public function guardarCatalogo(string $tipo): void
    {
        Csrf::verificar();
        if (!isset(Modelo::ALTAS_CATALOGO[$tipo])) {
            throw new RutaNoEncontrada();
        }
        try {
            Modelo::crearEnCatalogo($tipo, $_POST);
            header('Location: /admin/catalogo?guardado=' . $tipo . '#' . $tipo, true, 303);
        } catch (\InvalidArgumentException $e) {
            http_response_code(422);
            $this->catalogo($e->getMessage(), $tipo, $_POST);
        }
    }

    public function cargarPruebas(): void
    {
        Csrf::verificar();
        try {
            DatosPrueba::cargar();
            header('Location: /admin/catalogo?guardado=pruebas', true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code(409);
            $this->catalogo($e->getMessage());
        }
    }

    public function confirmarEliminacion(string $tipo, string $id): void
    {
        $numero = $this->catalogoId($tipo, $id);
        $registro = Modelo::fichaCatalogo($tipo, $numero) ?? throw new RutaNoEncontrada();
        $identificador = match ($tipo) {
            'naviera' => $registro['codigo'] . ' · ' . $registro['nombre'],
            'buque' => $registro['imo'] . ' · ' . $registro['nombre'],
            'contenedor' => $registro['numero'],
        };
        Vista::mostrar('admin/eliminar_catalogo', [
            'titulo' => 'Eliminar ' . $tipo,
            'identificador' => $identificador,
            'tipo' => $tipo,
            'id' => $numero,
            'busqueda' => $this->busquedaCatalogo(),
        ]);
    }

    public function eliminarCatalogo(string $tipo, string $id): void
    {
        Csrf::verificar();
        $numero = $this->catalogoId($tipo, $id);
        try {
            Modelo::eliminarDeCatalogo($tipo, $numero);
            $busqueda = $this->busquedaCatalogo();
            $consulta = $busqueda === '' ? '' : '&q=' . rawurlencode($busqueda);
            header('Location: /admin/catalogo?eliminado=' . $tipo . $consulta . '#' . $tipo, true, 303);
        } catch (\DomainException $e) {
            http_response_code(409);
            $this->catalogo($e->getMessage());
        }
    }

    private function busquedaCatalogo(): string
    {
        $valor = $_GET['q'] ?? '';
        return is_string($valor) ? mb_substr(trim($valor), 0, 100) : '';
    }

    private function catalogoId(string $tipo, string $id): int
    {
        $numero = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!isset(Modelo::ALTAS_CATALOGO[$tipo]) || $numero === false) {
            throw new RutaNoEncontrada();
        }
        return $numero;
    }

    public static function rutas(): array
    {
        return [
            ['GET', '/admin', [Controlador::class, 'lista'], 'admin.ver'],
            ['POST', '/admin/usuarios', [Controlador::class, 'guardarUsuario'], 'admin.editar'],
            ['POST', '/admin/permisos', [Controlador::class, 'guardarPermiso'], 'admin.editar'],
            ['POST', '/admin/solicitudes/{id}/activar', [Controlador::class, 'activarSolicitud'], 'admin.editar'],
            ['GET', '/admin/catalogo', [Controlador::class, 'catalogo'], 'admin.ver'],
            ['POST', '/admin/catalogo/pruebas', [Controlador::class, 'cargarPruebas'], 'admin.editar'],
            ['POST', '/admin/catalogo/{tipo}', [Controlador::class, 'guardarCatalogo'], 'admin.editar'],
            ['GET', '/admin/catalogo/{tipo}/{id}/eliminar', [Controlador::class, 'confirmarEliminacion'], 'admin.editar'],
            ['POST', '/admin/catalogo/{tipo}/{id}/eliminar', [Controlador::class, 'eliminarCatalogo'], 'admin.editar'],
        ];
    }
}
