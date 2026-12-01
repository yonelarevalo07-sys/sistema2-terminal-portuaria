<?php

namespace App\Modulos\M13Pbip;

use App\Nucleo\{Csrf, Permisos, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    public function lista(?string $error = null): void
    {
        Permisos::exigir('m13', 'ver');
        $q = $_GET['q'] ?? '';
        $estado = $_GET['estado'] ?? '';
        $pagina = $_GET['pagina'] ?? '1';
        $errores = Validador::validar(
            ['q' => $q, 'estado' => $estado, 'pagina' => $pagina],
            ['q' => 'max:100', 'estado' => 'en:Abierto,Cerrado', 'pagina' => 'requerido|entero|min:1|max:100000']
        );
        if ($errores) {
            http_response_code(422);
            $q = '';
            $estado = '';
            $pagina = '1';
            $error = 'Revise los filtros de búsqueda.';
        }
        $filas = Modelo::listar($q, $estado, (int) $pagina);
        $siguiente = count($filas) > 20;
        $filas = array_slice($filas, 0, 20);
        $visitas = Modelo::visitas();
        foreach ($visitas as &$v) {
            $v['autorizado'] = Reglas::buqueAutorizado((int) $v['id']);
        }
        unset($v);
        Vista::mostrar(
            'm13/lista',
            [
                'titulo' => 'Seguridad PBIP / ISPS',
                'filas' => $filas,
                'q' => $q,
                'estado' => $estado,
                'pagina' => (int) $pagina,
                'siguiente' => $siguiente,
                'config' => Modelo::configuracion(),
                'visitas' => $visitas,
                'error' => $error,
            ]
        );
    }

    public function nuevo(): void
    {
        Permisos::exigir('m13', 'crear');
        $this->formulario(
            null,
            [
                'tipo' => 'control',
                'visita_id' => '',
                'nivel_proteccion' => (string) Modelo::configuracion()['nivel'],
                'descripcion' => '',
                'resultado' => '',
                'estado' => 'Abierto',
            ]
        );
    }

    public function editar(string $id): void
    {
        Permisos::exigir('m13', 'editar');
        $fila = Modelo::obtener($this->id($id));
        if (!Reglas::editable($fila['estado'])) {
            http_response_code(409);
            $this->detalle($id, 'Este registro está cerrado. Registre un nuevo control o incidente.');
            return;
        }
        $this->formulario($fila['id'], $fila['datos'] + ['estado' => $fila['estado']]);
    }

    private function formulario(?int $id, array $datos, array $errores = []): void
    {
        $datos = array_map(fn($v) => is_scalar($v) ? (string) $v : '', $datos);
        Vista::mostrar(
            'm13/formulario',
            [
                'titulo' => $id === null ? 'Nuevo registro PBIP' : 'Editar registro PBIP',
                'id' => $id,
                'datos' => $datos,
                'errores' => $errores,
                'visitas' => Modelo::visitas(),
            ]
        );
    }

    public function guardar(): void
    {
        Permisos::exigir('m13', 'crear');
        $this->persistir(null);
    }

    public function actualizar(string $id): void
    {
        Permisos::exigir('m13', 'editar');
        $this->persistir($this->id($id));
    }

    private function persistir(?int $id): void
    {
        Csrf::verificar();
        $datos = array_intersect_key($_POST, array_flip(['tipo', 'visita_id', 'nivel_proteccion', 'descripcion', 'resultado', 'estado']));
        if (is_string($datos['descripcion'] ?? null)) {
            $datos['descripcion'] = trim($datos['descripcion']);
        }
        $errores = Reglas::validar($datos);
        if (!$errores) {
            try {
                $guardado = Modelo::guardar($id, $datos);
                header('Location: /m13/' . $guardado, true, 303);
                return;
            } catch (\DomainException $e) {
                http_response_code(409);
                $this->detalle((string) $id, $e->getMessage());
                return;
            } catch (\InvalidArgumentException $e) {
                $errores['general'][] = $e->getMessage();
            }
        }
        http_response_code(422);
        $this->formulario($id, $datos, $errores);
    }

    public function detalle(string $id, ?string $error = null): void
    {
        Permisos::exigir('m13', 'ver');
        $fila = Modelo::obtener($this->id($id));
        Vista::mostrar(
            'm13/detalle',
            ['titulo' => $fila['codigo'], 'fila' => $fila, 'editable' => Reglas::editable($fila['estado']), 'historial' => Modelo::historial($fila['id']), 'error' => $error]
        );
    }

    public function configurar(): void
    {
        Permisos::exigir('m13', 'editar');
        Csrf::verificar();
        $errores = Validador::validar($_POST, ['nivel' => 'requerido|entero|min:1|max:3']);
        if ($errores) {
            http_response_code(422);
            $this->lista('El nivel de protección debe estar entre 1 y 3.');
            return;
        }
        Modelo::cambiarNivel((int) $_POST['nivel']);
        header('Location: /m13', true, 303);
    }

    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Registro PBIP inexistente.');
        }
        return (int) $id;
    }

    public static function rutas(): array
    {
        return [
            ['GET','/m13',[Controlador::class,'lista'],'m13.ver'],
            ['GET','/m13/nuevo',[Controlador::class,'nuevo'],'m13.crear'],
            ['POST','/m13/guardar',[Controlador::class,'guardar'],'m13.crear'],
            ['POST','/m13/configuracion',[Controlador::class,'configurar'],'m13.editar'],
            ['GET','/m13/{id}',[Controlador::class,'detalle'],'m13.ver'],
            ['GET','/m13/{id}/editar',[Controlador::class,'editar'],'m13.editar'],
            ['POST','/m13/{id}/guardar',[Controlador::class,'actualizar'],'m13.editar'],
        ];
    }
}
