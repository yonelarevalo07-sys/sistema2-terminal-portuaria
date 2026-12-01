<?php

namespace App\Modulos\M00Acceso;

use App\Nucleo\{Csrf, Vista};

class Controlador
{
    public function mostrar(): void
    {
        if ($this->redirigirSiAutenticado()) return;
        $this->pantalla(null, '');
    }

    public function entrar(): void
    {
        Csrf::verificar();
        if ($this->redirigirSiAutenticado()) return;
        $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        $clave = is_string($_POST['clave'] ?? null) ? $_POST['clave'] : '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $clave === '') {
            http_response_code(422);
            $this->pantalla('Completa el correo y la contraseña.', $email);
            return;
        }

        $r = Modelo::intentar($email, $clave);
        if ($r['resultado'] === 'ok') {
            Modelo::iniciarSesion($r['usuario']);
            header('Location: /', true, 303);
            return;
        }

        $mensaje = match ($r['resultado']) {
            'bloqueado' => 'Cuenta bloqueada por 15 minutos.',
            default => 'Correo o contraseña incorrectos, o cuenta pendiente de activación.',
        };
        $this->pantalla($mensaje, $email);
    }

    public function mostrarRegistro(): void
    {
        if ($this->redirigirSiAutenticado()) return;
        $this->pantallaRegistro(null, []);
    }

    public function registrar(): void
    {
        Csrf::verificar();
        if ($this->redirigirSiAutenticado()) return;
        $datos = [
            'nombre' => is_string($_POST['nombre'] ?? null) ? trim($_POST['nombre']) : '',
            'email' => is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '',
            'rol_id' => $this->rolEnviado(),
        ];
        try {
            Modelo::solicitar($_POST);
            http_response_code(201);
            $this->pantallaRegistro(null, [], true);
        } catch (\InvalidArgumentException $e) {
            http_response_code(422);
            $this->pantallaRegistro($e->getMessage(), $datos);
        }
    }

    public function salir(): void
    {
        Csrf::verificar();
        Modelo::cerrarSesion();
        header('Location: /login', true, 303);
    }

    private function pantalla(?string $mensaje, string $email): void
    {
        Vista::mostrar('acceso', compact('mensaje', 'email') + [
            'titulo' => 'Acceso de empleados', 'aviso' => null,
        ]);
    }

    private function pantallaRegistro(?string $mensaje, array $datos, bool $completado = false): void
    {
        Vista::mostrar('registro', compact('mensaje', 'datos', 'completado') + [
            'titulo' => 'Crear cuenta', 'roles' => Modelo::roles(),
        ]);
    }

    private function rolEnviado(): int
    {
        $valor = $_POST['rol_id'] ?? null;
        if (!is_string($valor) && !is_int($valor)) return 0;
        return (int) (filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
    }

    private function redirigirSiAutenticado(): bool
    {
        if (Modelo::usuario() === null) return false;
        header('Location: /', true, 303);
        return true;
    }

    public static function rutas(): array
    {
        return [
            ['GET', '/login', [Controlador::class, 'mostrar'], 'publico'],
            ['POST', '/login', [Controlador::class, 'entrar'], 'publico'],
            ['GET', '/registro', [Controlador::class, 'mostrarRegistro'], 'publico'],
            ['POST', '/registro', [Controlador::class, 'registrar'], 'publico'],
            // Público porque cerrar sesión no exige permisos; igual exige el token CSRF.
            ['POST', '/salir', [Controlador::class, 'salir'], 'publico'],
        ];
    }
}
