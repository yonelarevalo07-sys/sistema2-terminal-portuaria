<?php

namespace App\Modulos\M02Patio3D;

use App\Nucleo\{Permisos, RutaNoEncontrada, Vista};
class Controlador
{
    public function vista(): void
    {
        Permisos::exigir('m02', 'ver');
        Vista::mostrar('m02/patio3d', ['titulo' => 'Patio · Gemelo 3D'] + Modelo::resumen());
    }

    public function ficha(string $id): void
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Contenedor inexistente.');
        }
        Vista::json(Modelo::datosFicha((int) $id));
    }

    public static function rutas(): array
    {
        // Solo vista 3D: lee las mismas posiciones de M02 y no modifica tablas ni reglas del patio.
        return [
            ['GET','/m02/3d',[Controlador::class,'vista'],'m02.ver'],
            ['GET','/api/3d/patio/contenedor/{id}',[Controlador::class,'ficha'],'m02.ver'],
        ];
    }
}
