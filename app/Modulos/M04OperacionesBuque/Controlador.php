<?php

namespace App\Modulos\M04OperacionesBuque;

use App\Nucleo\{Csrf, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    public function lista(): void
    {
        $pagina = $_GET['pagina'] ?? '1';
        if (Validador::validar(['pagina' => $pagina], ['pagina' => 'requerido|entero|min:1|max:100000'])) {
            $pagina = '1';
            http_response_code(422);
        }
        $filas = Modelo::listar((int) $pagina);
        Vista::mostrar(
            'm04/lista',
            [
                'titulo' => 'Operaciones de buque',
                'filas' => array_slice($filas, 0, 20),
                'pagina' => (int) $pagina,
                'siguiente' => count($filas) > 20,
            ]
        );
    }

    public function nuevo(): void
    {
        $this->formulario(null, []);
    }

    public function editar(string $id): void
    {
        $f = Modelo::obtener($this->id($id));
        if ($f['estado'] !== 'Programada') {
            http_response_code(409);
            $this->detalle($id, 'Solo se reprograman visitas en estado Programada.');
            return;
        }
        $datos = $f['datos'] + ['buque_id' => (string) $f['buque_id'], 'descripcion' => $f['descripcion']];
        foreach (['eta', 'etd'] as $k) {
            $datos[$k] = empty($datos[$k]) ? '' : (new \DateTimeImmutable($datos[$k]))->setTimezone(new \DateTimeZone('America/Lima'))->format('Y-m-d\TH:i');
        }
        $this->formulario((int) $f['id'], $datos);
    }

    private function formulario(?int $id, array $datos, ?string $error = null): void
    {
        Modelo::exigirPlanificador();
        Vista::mostrar(
            'm04/formulario',
            [
                'titulo' => $id ? 'Reprogramar visita' : 'Programar visita',
                'id' => $id,
                'datos' => $datos,
                'error' => $error,
                'buques' => Modelo::buques(),
            ]
        );
    }

    public function guardar(): void
    {
        $this->persistir(null);
    }

    public function actualizar(string $id): void
    {
        $this->persistir($this->id($id));
    }

    private function persistir(?int $id): void
    {
        Csrf::verificar();
        try {
            $guardado = Modelo::guardar($id, $_POST);
            header('Location: /m04/' . $guardado, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->formulario($id, $_POST, $e->getMessage());
        }
    }

    public function detalle(string $id, ?string $error = null): void
    {
        $f = Modelo::obtener($this->id($id));
        Vista::mostrar(
            'm04/detalle',
            [
                'titulo' => 'Detalle de visita',
                'fila' => $f,
                'error' => $error,
                'historial' => Modelo::historial((int) $f['id']),
                'filasManifiesto' => Manifiesto::filas($f),
                'pasos' => Secuencia::describir($f['datos']['secuencia'] ?? []),
                'gruas' => $f['estado'] === 'Operando' ? Secuencia::gruasOperativas() : [],
                'contenedores' => Modelo::contenedores(),
                'pbip' => \App\Modulos\M13Pbip\Reglas::buqueAutorizado((int) $f['id']),
                'capacidad' => \App\Modulos\M14Batimetria\Reglas::capacidad((int) ($f['datos']['muelle'] ?? 0)),
            ]
        );
    }

    public function estado(string $id): void
    {
        Csrf::verificar();
        if (!is_string($_POST['estado'] ?? null)) {
            http_response_code(422);
            $this->detalle($id, 'Seleccione el estado.');
            return;
        }
        try {
            Modelo::cambiarEstado($this->id($id), $_POST['estado']);
            header('Location: /m04/' . $id, true, 303);
        } catch (\DomainException $e) {
            http_response_code(409);
            $this->detalle($id, $e->getMessage());
        }
    }

    public function secuencia(string $id): void
    {
        Csrf::verificar();
        $id = $this->id($id);
        $agregar = ($_POST['accion'] ?? null) === 'agregar';
        if (Validador::validar(
            $_POST,
            [
                'revision' => 'requerido|entero|min:0|max:1000000',
                'accion' => 'requerido|en:agregar,subir,bajar,retirar,ejecutar',
                'contenedor_id' => ($agregar ? 'requerido|' : '') . 'entero|min:1',
                'orden' => ($agregar ? '' : 'requerido|') . 'entero|min:1|max:500',
                'operacion' => ($agregar ? 'requerido|' : '') . 'en:carga,descarga',
            ]
        )) {
            http_response_code(422);
            $this->detalle((string) $id, 'Revise los datos de la maniobra.');
            return;
        }
        try {
            $revision = (int) $_POST['revision'];
            $orden = (int) ($_POST['orden'] ?? 0);
            match ($_POST['accion']) {
                'agregar' => Secuencia::agregar($id, (int) ($_POST['contenedor_id'] ?? 0), $_POST['operacion'] ?? '', $revision),
                'subir', 'bajar' => Secuencia::mover($id, $orden, $_POST['accion'], $revision),
                'retirar' => Secuencia::retirar($id, $orden, $revision),
                'ejecutar' => Secuencia::ejecutar($id, $orden, $revision, self::maquina()),
            };
            header('Location: /m04/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->detalle((string) $id, $e->getMessage());
        }
    }

    private static function maquina(): ?int
    {
        $m = $_POST['maquina_id'] ?? '';
        if ($m === '') {
            return null;
        }
        if (!is_string($m) || !ctype_digit($m) || (int) $m < 1) {
            throw new \InvalidArgumentException('Grúa inválida.');
        }
        return (int) $m;
    }

    public function manifiesto(string $id): void
    {
        Csrf::verificar();
        $id = $this->id($id);
        $confirmar = ($_POST['accion'] ?? null) === 'confirmar';
        $agregar = ($_POST['accion'] ?? null) === 'agregar';
        if (Validador::validar(
            $_POST,
            [
                'revision' => 'requerido|entero|min:0|max:1000000',
                'accion' => 'requerido|en:agregar,retirar,confirmar',
                'contenedor_id' => (($confirmar || $agregar) ? '' : 'requerido|') . 'entero|min:1',
            ]
        )) {
            http_response_code(422);
            $this->detalle((string) $id, 'Revise los datos del manifiesto.');
            return;
        }
        try {
            $revision = (int) $_POST['revision'];
            $seleccion = $_POST['contenedores'] ?? [$_POST['contenedor_id'] ?? null];
            if ($agregar && !is_array($seleccion)) {
                throw new \InvalidArgumentException('Seleccione los contenedores del manifiesto.');
            }
            match ($_POST['accion']) {
                'agregar' => Manifiesto::agregarVarios($id, $seleccion, $revision),
                'retirar' => Manifiesto::retirar($id, (int) $_POST['contenedor_id'], $revision),
                'confirmar' => Manifiesto::confirmar($id, $revision),
            };
            header('Location: /m04/' . $id . '#manifiesto-llegada', true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->detalle((string) $id, $e->getMessage());
        }
    }

    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Visita inexistente.');
        }
        return (int) $id;
    }

    public static function rutas(): array
    {
        return [
         ['GET','/m04',[Controlador::class,'lista'],'m04.ver'],
         ['GET','/m04/nuevo',[Controlador::class,'nuevo'],'m04.crear'],
         ['POST','/m04/guardar',[Controlador::class,'guardar'],'m04.crear'],
         ['GET','/m04/{id}',[Controlador::class,'detalle'],'m04.ver'],
         ['GET','/m04/{id}/editar',[Controlador::class,'editar'],'m04.editar'],
         ['POST','/m04/{id}/guardar',[Controlador::class,'actualizar'],'m04.editar'],
         ['POST','/m04/{id}/estado',[Controlador::class,'estado'],'m04.editar'],
         ['POST','/m04/{id}/secuencia',[Controlador::class,'secuencia'],'m04.editar'],
         ['POST','/m04/{id}/manifiesto',[Controlador::class,'manifiesto'],'m04.editar'],
        ];
    }
}
