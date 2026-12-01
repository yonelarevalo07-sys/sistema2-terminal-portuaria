<?php

namespace App\Modulos\M01Estiba;

use App\Nucleo\{Csrf, Permisos, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Plan de estiba inexistente.');
        }
        return (int) $id;
    }

    public function lista(?string $error = null): void
    {
        Permisos::exigir('m01', 'ver');
        $pagina = $_GET['pagina'] ?? '1';
        $estado = $_GET['estado'] ?? '';
        if (Validador::validar(
            ['pagina' => $pagina, 'estado' => $estado],
            ['pagina' => 'requerido|entero|min:1|max:100000', 'estado' => 'en:Borrador,Aprobado,Cerrado']
        )) {
            http_response_code(422);
            $pagina = '1';
            $estado = '';
            $error ??= 'Revise los filtros.';
        }
        $filas = Modelo::listar((int) $pagina, $estado);
        Vista::mostrar(
            'm01/lista',
            [
                'titulo' => 'Estiba y estabilidad',
                'filas' => array_slice($filas, 0, 20),
                'pagina' => (int) $pagina,
                'siguiente' => count($filas) > 20,
                'estado' => $estado,
                'visitas' => Modelo::visitasPlanificables(),
                'config' => Modelo::configuracion(),
                'limites' => Modelo::limites(),
                'n' => Reglas::numero(...),
                'error' => $error,
            ]
        );
    }

    public function crear(): void
    {
        Permisos::exigir('m01', 'crear');
        Csrf::verificar();
        if (Validador::validar($_POST, ['visita_id' => 'requerido|entero|min:1', 'descripcion' => 'requerido|min:3|max:500'])) {
            http_response_code(422);
            $this->lista('Seleccione una visita y escriba una descripción de 3 a 500 caracteres.');
            return;
        }
        try {
            $id = Modelo::crear((int) $_POST['visita_id'], (string) $_POST['descripcion']);
            header('Location: /m01/' . $id, true, 303);
        } catch (\DomainException|\InvalidArgumentException $e) {
            http_response_code(409);
            $this->lista($e->getMessage());
        }
    }

    public function configurar(): void
    {
        Permisos::exigir('m01', 'editar');
        Csrf::verificar();
        $parametro = $_POST['parametro'] ?? null;
        $valor = $_POST['valor'] ?? null;
        if (!is_string($parametro) || !is_string($valor)) {
            http_response_code(422);
            $this->lista('Revise el parámetro.');
            return;
        }
        try {
            Modelo::configurar($parametro, $valor);
            header('Location: /m01', true, 303);
        } catch (\InvalidArgumentException $e) {
            http_response_code(422);
            $this->lista($e->getMessage());
        }
    }

    public function detalle(string $id, ?string $error = null): void
    {
        Permisos::exigir('m01', 'ver');
        $plan = Modelo::obtener($this->id($id));
        $evaluacion = Modelo::evaluacion($plan);
        $lim = $evaluacion['limites'];
        $motivos = $plan['estado'] === 'Borrador' ? Modelo::motivosNoAprobar($plan) : [];
        Vista::mostrar(
            'm01/detalle',
            [
                'titulo' => 'Plan ' . $plan['codigo'],
                'plan' => $plan,
                'asignados' => filter_var($_GET['asignados'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 200]]) ?: 0,
                'limites' => $lim,
                'n' => Reglas::numero(...),
                'visita' => Modelo::visitaDe($plan),
                'celdas' => Modelo::celdasDescritas($plan),
                'pendientes' => Modelo::pendientesDeEstiba($plan),
                'estabilidad' => $evaluacion['estabilidad'],
                'evaluacion' => $evaluacion,
                'motivos' => $motivos,
                'historial' => Modelo::historial((int) $plan['id']),
                'error' => $error,
            ]
        );
    }

    private function operar(string $id, callable $accion): void
    {
        try {
            $accion();
            header('Location: /m01/' . $id, true, 303);
        } catch (\DomainException|\InvalidArgumentException $e) {
            http_response_code(409);
            $this->detalle($id, $e->getMessage());
        }
    }

    private function coords(): ?array
    {
        if (Validador::validar(
            $_POST,
            [
                'revision' => 'requerido|entero|min:0',
                'bahia' => 'requerido|entero|min:1|max:40',
                'fila' => 'requerido|entero|min:1|max:24',
                'nivel' => 'requerido|entero|min:1|max:12',
            ]
        )) {
            return null;
        }
        return [(int) $_POST['revision'], (int) $_POST['bahia'], (int) $_POST['fila'], (int) $_POST['nivel']];
    }

    public function asignar(string $id): void
    {
        Permisos::exigir('m01', 'editar');
        Csrf::verificar();
        $n = $this->id($id);
        $c = $this->coords();
        if ($c === null || Validador::validar($_POST, ['contenedor_id' => 'requerido|entero|min:1', 'peso_t' => 'requerido|max:10'])) {
            http_response_code(422);
            $this->detalle($id, 'Revise bahía, fila, nivel, contenedor y peso.');
            return;
        }
        $this->operar(
            $id,
            fn() => Modelo::asignar($n, $c[0], $c[1], $c[2], $c[3], (int) $_POST['contenedor_id'], Reglas::peso($_POST['peso_t']))
        );
    }

    public function asignarVarios(string $id): void
    {
        Permisos::exigir('m01', 'editar');
        Csrf::verificar();
        $numero = $this->id($id);
        try {
            $revision = $_POST['revision'] ?? null;
            $contenedores = $_POST['contenedores'] ?? null;
            if ((!is_string($revision) && !is_int($revision))
                || filter_var($revision, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false
                || !is_array($contenedores)) {
                throw new \InvalidArgumentException('Revise la selección de contenedores y la revisión del plan.');
            }
            $peso = Reglas::peso($_POST['peso_t'] ?? null);
            Modelo::asignarVarios($numero, (int) $revision, $contenedores, $peso);
            header('Location: /m01/' . $numero . '?asignados=' . count($contenedores) . '#asignacion-multiple', true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->detalle($id, $e->getMessage());
        }
    }

    public function retirar(string $id): void
    {
        Permisos::exigir('m01', 'editar');
        Csrf::verificar();
        $n = $this->id($id);
        $c = $this->coords();
        if ($c === null) {
            http_response_code(422);
            $this->detalle($id, 'Celda inválida.');
            return;
        }
        $this->operar($id, fn() => Modelo::retirar($n, $c[0], $c[1], $c[2], $c[3]));
    }

    public function aprobar(string $id): void
    {
        Permisos::exigir('m01', 'editar');
        Csrf::verificar();
        $n = $this->id($id);
        if (Validador::validar($_POST, ['revision' => 'requerido|entero|min:0'])) {
            http_response_code(422);
            $this->detalle($id, 'Revisión inválida.');
            return;
        }
        $this->operar($id, fn() => Modelo::aprobar($n, (int) $_POST['revision']));
    }

    public function cerrar(string $id): void
    {
        Permisos::exigir('m01', 'editar');
        Csrf::verificar();
        $n = $this->id($id);
        $motivo = $_POST['motivo'] ?? '';
        if (!is_string($motivo)) {
            http_response_code(422);
            $this->detalle($id, 'Indique un motivo.');
            return;
        }
        $this->operar($id, fn() => Modelo::cerrar($n, $motivo));
    }

    public function api(string $id): void
    {
        Permisos::exigir('m01', 'ver');
        Vista::json(Modelo::datos3d($this->id($id)));
    }

    public static function rutas(): array
    {
        return [
            ['GET','/m01',[Controlador::class,'lista'],'m01.ver'],
            ['POST','/m01',[Controlador::class,'crear'],'m01.crear'],
            ['POST','/m01/configuracion',[Controlador::class,'configurar'],'m01.editar'],
            ['GET','/api/3d/buque/{id}',[Controlador::class,'api'],'m01.ver'],
            ['GET','/m01/{id}',[Controlador::class,'detalle'],'m01.ver'],
            ['POST','/m01/{id}/asignar',[Controlador::class,'asignar'],'m01.editar'],
            ['POST','/m01/{id}/asignar-varios',[Controlador::class,'asignarVarios'],'m01.editar'],
            ['POST','/m01/{id}/retirar',[Controlador::class,'retirar'],'m01.editar'],
            ['POST','/m01/{id}/aprobar',[Controlador::class,'aprobar'],'m01.editar'],
            ['POST','/m01/{id}/cerrar',[Controlador::class,'cerrar'],'m01.editar'],
        ];
    }
}
