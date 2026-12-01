<?php

namespace App\Modulos\M11Mantenimiento;

use App\Modulos\M03Maquinas\Modelo as Maquinas;
use App\Nucleo\{Csrf, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Orden inexistente.');
        }
        return (int) $id;
    }

    public function lista(?string $error = null): void
    {
        $pagina = $_GET['pagina'] ?? '1';
        if (Validador::validar(['pagina' => $pagina], ['pagina' => 'requerido|entero|min:1|max:100000'])) {
            $pagina = '1';
            http_response_code(422);
        }
        $filas = Modelo::listar((int) $pagina);
        $maquinas = Maquinas::todas();
        $avisos = [];
        foreach ($maquinas as $m) {
            $avisos[$m['id']] = Modelo::aviso((int) $m['id']);
        }
        Vista::mostrar(
            'm11/lista',
            [
                'titulo' => 'Mantenimiento',
                'filas' => array_slice($filas, 0, 20),
                'pagina' => (int) $pagina,
                'siguiente' => count($filas) > 20,
                'maquinas' => $maquinas,
                'avisos' => $avisos,
                'error' => $error,
            ]
        );
    }

    public function abrir(): void
    {
        Csrf::verificar();
        $id = $_POST['maquina_id'] ?? null;
        $tipo = $_POST['tipo'] ?? null;
        $descripcion = $_POST['descripcion'] ?? null;
        if (!is_string($id) || !ctype_digit($id) || !is_string($tipo) || !is_string($descripcion)) {
            http_response_code(422);
            $this->lista('Revise la máquina y los datos de la orden.');
            return;
        }
        try {
            $orden = Modelo::abrir((int) $id, $tipo, $descripcion);
            header('Location: /m11/' . $orden, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->lista($e->getMessage());
        }
    }

    public function detalle(string $id, ?string $error = null): void
    {
        Vista::mostrar('m11/detalle', ['titulo' => 'Orden de mantenimiento', 'fila' => Modelo::obtener($this->id($id)), 'error' => $error]);
    }

    public function avanzar(string $id): void
    {
        Csrf::verificar();
        try {
            Modelo::avanzar($this->id($id));
            header('Location: /m11/' . $id, true, 303);
        } catch (\DomainException $e) {
            http_response_code(409);
            $this->detalle($id, $e->getMessage());
        }
    }

    public static function rutas(): array
    {
        return [
         ['GET','/m11',[Controlador::class,'lista'],'m11.ver'],
         ['POST','/m11',[Controlador::class,'abrir'],'m11.crear'],
         ['GET','/m11/{id}',[Controlador::class,'detalle'],'m11.ver'],
         ['POST','/m11/{id}/avanzar',[Controlador::class,'avanzar'],'m11.editar'],
        ];
    }
}
