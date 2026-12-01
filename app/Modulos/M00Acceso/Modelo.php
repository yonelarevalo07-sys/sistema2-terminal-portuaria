<?php

namespace App\Modulos\M00Acceso;

use App\Compartido\RegistroEmpleados;
use App\Nucleo\Auth;

final class Modelo
{
    public static function intentar(string $email, string $clave): array
    {
        return Auth::intentar($email, $clave);
    }

    public static function iniciarSesion(array $usuario): void
    {
        Auth::iniciarSesion($usuario);
    }

    public static function cerrarSesion(): void
    {
        Auth::cerrarSesion();
    }

    public static function usuario(): ?array
    {
        return Auth::usuario();
    }

    public static function solicitar(array $datos): void
    {
        RegistroEmpleados::solicitar($datos);
    }

    public static function roles(): array
    {
        return RegistroEmpleados::roles();
    }
}
