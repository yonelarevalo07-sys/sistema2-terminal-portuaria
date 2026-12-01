<?php

namespace App\Modulos\M02Patio;

use App\Nucleo\{Csrf, Permisos, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    public function grilla(?string $error = null): void
    {
        Permisos::exigir('m02', 'ver');
        $d = ['bloque' => $_GET['bloque'] ?? 'A', 'altura' => $_GET['altura'] ?? '1'];
        if (Validador::validar($d, ['bloque' => 'requerido|en:A,B,C,D,E,F,G,H', 'altura' => 'requerido|entero|min:1|max:5'])) {
            http_response_code(422);
            $d = ['bloque' => 'A', 'altura' => '1'];
            $error = 'Seleccione un bloque y altura válidos.';
        }
        $celdas = [];
        foreach (Modelo::grilla($d['bloque'], (int) $d['altura']) as $f) {
            $celdas[$f['datos']['fila']][$f['datos']['columna']] = $f;
        }
        Vista::mostrar(
            'm02/grilla',
            [
                'titulo' => 'Patio · Grilla 2D',
                'bloque' => $d['bloque'],
                'altura' => (int) $d['altura'],
                'celdas' => $celdas,
                'resumen' => Modelo::resumen(),
                'maxima' => Modelo::alturaMaxima(),
                'error' => $error,
                'disponibles' => Permisos::puede('m02', 'crear') ? Modelo::contenedoresDisponibles() : [],
                'asignados' => filter_var($_GET['asignados'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 200]]) ?: 0,
            ]
        );
    }

    public function asignarVarios(): void
    {
        Permisos::exigir('m02', 'crear');
        Csrf::verificar();
        $bloque = $_POST['bloque_destino'] ?? null;
        $contenedores = $_POST['contenedores'] ?? null;
        try {
            if (!is_string($bloque) || !is_array($contenedores)) {
                throw new \InvalidArgumentException('Seleccione el bloque y los contenedores.');
            }
            $resultado = Modelo::asignarVarios($contenedores, $bloque);
            header('Location: /m02?bloque=' . rawurlencode($bloque) . '&altura=1&asignados=' . count($resultado), true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->grilla($e->getMessage());
        }
    }

    public function detalle(string $id, ?string $error = null): void
    {
        Permisos::exigir('m02', 'ver');
        $f = Modelo::obtener($this->id($id));
        Vista::mostrar(
            'm02/detalle',
            [
                'titulo' => 'Posición ' . $f['codigo'],
                'fila' => $f,
                'disponibles' => Modelo::contenedoresDisponibles(),
                'historial' => $f['contenedor_id'] === null ? [] : Modelo::historial((int) $f['contenedor_id']),
                'error' => $error,
            ]
        );
    }

    public function asignar(string $id): void
    {
        Permisos::exigir('m02', 'crear');
        Csrf::verificar();
        $numero = $this->id($id);
        if (Validador::validar($_POST, ['contenedor_id' => 'requerido|entero|min:1'])) {
            http_response_code(422);
            $this->detalle($id, 'Seleccione un contenedor con entrada activa.');
            return;
        }
        $this->operar($id, fn() => Modelo::asignar($numero, (int) $_POST['contenedor_id']));
    }

    public function mover(string $id): void
    {
        Permisos::exigir('m02', 'editar');
        Csrf::verificar();
        $numero = $this->id($id);
        if (Reglas::validarCoordenadas($_POST)) {
            http_response_code(422);
            $this->detalle($id, 'Revise las coordenadas del destino.');
            return;
        }
        $this->operar(
            $id,
            function () use ($numero) {
                $destino = Modelo::destinoId($_POST);
                Modelo::mover($numero, $destino);
            }
        );
    }

    public function liberar(string $id): void
    {
        Permisos::exigir('m02', 'editar');
        Csrf::verificar();
        $numero = $this->id($id);
        $this->operar($id, fn() => Modelo::liberar($numero));
    }

    public function bloquear(string $id): void
    {
        Permisos::exigir('m02', 'editar');
        Csrf::verificar();
        $numero = $this->id($id);
        if (Validador::validar($_POST, ['accion' => 'requerido|en:bloquear,desbloquear'])) {
            http_response_code(422);
            $this->detalle($id, 'Acción de posición inválida.');
            return;
        }
        $this->operar($id, fn() => Modelo::bloquear($numero, $_POST['accion'] === 'bloquear'));
    }

    private function operar(string $id, callable $accion): void
    {
        try {
            $accion();
            header('Location: /m02/posicion/' . $id, true, 303);
        } catch (\DomainException|\InvalidArgumentException $e) {
            http_response_code(409);
            $this->detalle($id, $e->getMessage());
        }
    }

    public function api(): void
    {
        Permisos::exigir('m02', 'ver');
        Vista::json(Modelo::posicionesOcupadas());
    }

    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Posición inexistente.');
        }
        return (int) $id;
    }

    public static function rutas(): array
    {
        return [
            ['GET','/m02',[Controlador::class,'grilla'],'m02.ver'],
            ['POST','/m02/asignar-varios',[Controlador::class,'asignarVarios'],'m02.crear'],
            ['GET','/api/3d/patio',[Controlador::class,'api'],'m02.ver'],
            ['GET','/m02/posicion/{id}',[Controlador::class,'detalle'],'m02.ver'],
            ['POST','/m02/posicion/{id}/asignar',[Controlador::class,'asignar'],'m02.crear'],
            ['POST','/m02/posicion/{id}/mover',[Controlador::class,'mover'],'m02.editar'],
            ['POST','/m02/posicion/{id}/liberar',[Controlador::class,'liberar'],'m02.editar'],
            ['POST','/m02/posicion/{id}/bloquear',[Controlador::class,'bloquear'],'m02.editar'],
        ];
    }
}
