<?php

namespace App\Modulos\M05Gate;

use App\Nucleo\{Csrf, Permisos, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    private Modelo $repo;

    public function __construct(?Modelo $repo = null)
    {
        $this->repo = $repo ?? new Modelo();
    }

    public function lista(): void
    {
        Permisos::exigir('m05', 'ver');
        $d = ['q' => $_GET['q'] ?? '', 'pagina' => $_GET['pagina'] ?? '1'];
        $error = null;
        if (Validador::validar($d, ['q' => 'max:100', 'pagina' => 'requerido|entero|min:1|max:100000'])) {
            http_response_code(422);
            $d = ['q' => '', 'pagina' => '1'];
            $error = 'Revise los filtros de búsqueda.';
        }
        $filas = $this->repo->listar($d['q'], (int) $d['pagina']);
        $siguiente = count($filas) > 20;
        Vista::mostrar(
            'm05/lista',
            [
                'titulo' => 'Gate · Entrada y salida',
                'filas' => array_slice($filas, 0, 20),
                'resumen' => $this->repo->resumen(),
                'horario' => $this->repo->horario(),
                'q' => $d['q'],
                'pagina' => (int) $d['pagina'],
                'siguiente' => $siguiente,
                'error' => $error,
            ]
        );
    }

    public function nuevo(): void
    {
        Permisos::exigir('m05', 'crear');
        $this->formulario(['tipo' => 'entrada', 'carril' => '1']);
    }

    private function formulario(array $datos, array $errores = []): void
    {
        $datos = array_map(fn($v) => is_scalar($v) ? (string) $v : '', $datos);
        Vista::mostrar(
            'm05/formulario',
            [
                'titulo' => 'Nuevo paso Gate',
                'datos' => $datos,
                'errores' => $errores,
                'contenedores' => $this->repo->contenedores(),
                'horario' => $this->repo->horario(),
            ]
        );
    }

    public function guardar(): void
    {
        Permisos::exigir('m05', 'crear');
        Csrf::verificar();
        $d = array_intersect_key($_POST, array_flip(['contenedor_id', 'tipo', 'placa', 'carril', 'chofer']));
        if (is_string($d['placa'] ?? null)) {
            $d['placa'] = strtoupper(trim($d['placa']));
        }
        if (is_string($d['chofer'] ?? null)) {
            $d['chofer'] = trim($d['chofer']);
        }
        $errores = Reglas::validar($d);
        if (!$errores) {
            try {
                $id = $this->repo->registrar($d);
                header('Location: /m05/' . $id, true, 303);
                return;
            } catch (\DomainException $e) {
                http_response_code(409);
                $this->formulario($d, ['general' => [$e->getMessage()]]);
                return;
            } catch (\InvalidArgumentException $e) {
                $errores['general'][] = $e->getMessage();
            }
        }
        http_response_code(422);
        $this->formulario($d, $errores);
    }

    public function detalle(string $id, ?string $error = null): void
    {
        Permisos::exigir('m05', 'ver');
        $numero = $this->id($id);
        Vista::mostrar(
            'm05/detalle',
            [
                'titulo' => 'Detalle Gate',
                'fila' => $this->repo->obtener($numero),
                'historial' => $this->repo->historial($numero),
                'error' => $error,
            ]
        );
    }

    public function anular(string $id): void
    {
        Permisos::exigir('m05', 'borrar');
        Csrf::verificar();
        $numero = $this->id($id);
        if (Validador::validar($_POST, ['motivo' => 'requerido|min:5|max:500'])) {
            http_response_code(422);
            $this->detalle($id, 'Indique un motivo de 5 a 500 caracteres.');
            return;
        }
        try {
            $this->repo->anular($numero, $_POST['motivo']);
            header('Location: /m05/' . $numero, true, 303);
        } catch (\DomainException|\InvalidArgumentException $e) {
            http_response_code(409);
            $this->detalle($id, $e->getMessage());
        }
    }

    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Paso Gate inexistente.');
        }
        return (int) $id;
    }

    public static function rutas(): array
    {
        return [
            ['GET','/m05',[Controlador::class,'lista'],'m05.ver'],
            ['GET','/m05/nuevo',[Controlador::class,'nuevo'],'m05.crear'],
            ['POST','/m05/guardar',[Controlador::class,'guardar'],'m05.crear'],
            ['GET','/m05/{id}',[Controlador::class,'detalle'],'m05.ver'],
            ['POST','/m05/{id}/anular',[Controlador::class,'anular'],'m05.borrar'],
        ];
    }
}
