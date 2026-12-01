<?php

namespace App\Compartido;

use App\Nucleo\{Auth, Config, Contexto, Db, Permisos};
use DomainException;

final class DatosPrueba
{
    private const MARCA = 'datos_prueba_registros_v1';
    public const MARCA_OPERATIVA = 'practica_operativa_3_buques_2_patios_20261123';

    public static function pendiente(): bool
    {
        if (!Config::get('registros_propios', false)) {
            return false;
        }

        $consulta = Db::conexion()->prepare('SELECT 1 FROM tbl_2_m4_config WHERE parametro IN (?,?)');
        $consulta->execute([self::MARCA, self::MARCA_OPERATIVA]);
        return $consulta->fetchColumn() === false;
    }

    public static function cargar(): bool
    {
        Permisos::exigir('admin', 'editar');
        if (!Config::get('registros_propios', false)) {
            throw new DomainException('Esta carga está disponible en Registros propios.');
        }

        return Db::transaccion(static function (): bool {
            if (!self::pendiente()) {
                return false;
            }

            $cargarEjemplos = require dirname(__DIR__, 2) . '/database/semillas/registros_prueba.php';
            try {
                $cargarEjemplos((int) Auth::usuario()['id']);
            } finally {
                Contexto::establecerModulo('admin');
            }

            $marcar = Db::conexion()->prepare('INSERT INTO tbl_2_m4_config(parametro,valor) VALUES (?,?)');
            $marcar->execute([self::MARCA, gmdate(DATE_ATOM)]);
            return true;
        });
    }
}
