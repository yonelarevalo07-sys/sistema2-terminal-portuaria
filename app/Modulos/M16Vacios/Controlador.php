<?php

namespace App\Modulos\M16Vacios;

use App\Nucleo\{Csrf, Permisos, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    public function lista(?string $error = null): void
    {
        $pagina = $_GET['pagina'] ?? '1';
        if (Validador::validar(['pagina' => $pagina], ['pagina' => 'requerido|entero|min:1|max:100000'])) {
            $pagina = '1';
            http_response_code(422);
        }
        $filas = Modelo::listar((int) $pagina);
        Vista::mostrar(
            'm16/lista',
            [
                'titulo' => 'Contenedores vacíos',
                'filas' => array_slice($filas, 0, 20),
                'pagina' => (int) $pagina,
                'siguiente' => count($filas) > 20,
                'stock' => Modelo::stockPorNaviera(),
                'disponibles' => Permisos::puede('m16', 'crear') ? Modelo::disponibles() : [],
                'error' => $error,
            ]
        );
    }

    public function guardar(): void
    {
        Csrf::verificar();
        $d = ['contenedor_id' => $_POST['contenedor_id'] ?? null, 'condicion' => $_POST['condicion'] ?? null];
        if (!is_string($d['contenedor_id']) || !is_string($d['condicion'])) {
            http_response_code(422);
            $this->lista('Seleccione un contenedor y su condición.');
            return;
        }
        if (Validador::validar($d, ['contenedor_id' => 'requerido|entero|min:1', 'condicion' => 'requerido'])) {
            http_response_code(422);
            $this->lista('Seleccione un contenedor y su condición.');
            return;
        }
        try {
            Modelo::registrar((int) $d['contenedor_id'], (string) $d['condicion']);
            header('Location: /m16', true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->lista($e->getMessage());
        }
    }

    public function entregar(string $id): void
    {
        Csrf::verificar();
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Registro de vacío inexistente.');
        }
        try {
            Modelo::entregar((int) $id);
            header('Location: /m16', true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->lista($e->getMessage());
        }
    }

    public function condicion(string $id): void
    {
        Csrf::verificar();
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Registro de vacío inexistente.');
        }
        if (!is_string($_POST['condicion'] ?? null)) {
            http_response_code(422);
            $this->lista('Seleccione una condición válida.');
            return;
        }
        try {
            Modelo::cambiarCondicion((int) $id, $_POST['condicion']);
            header('Location: /m16', true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->lista($e->getMessage());
        }
    }

    public function detalle(string $id): void
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Registro de vacío inexistente.');
        }
        Vista::mostrar('m16/detalle', ['titulo' => 'Detalle de vacío', 'fila' => Modelo::obtener((int) $id)]);
    }

    public static function rutas(): array
    {
        return [
         ['GET','/m16',[Controlador::class,'lista'],'m16.ver'],
         ['GET','/m16/{id}',[Controlador::class,'detalle'],'m16.ver'],
         ['POST','/m16',[Controlador::class,'guardar'],'m16.crear'],
         ['POST','/m16/{id}/condicion',[Controlador::class,'condicion'],'m16.editar'],
         ['POST','/m16/{id}/entregar',[Controlador::class,'entregar'],'m16.editar'],
        ];
    }
}
