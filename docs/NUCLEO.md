> Estado actualizado: [EIR, precintos y salida Gate](AVANCE-EIR-PRECINTOS.md). Se implementaron M12/M19: 27 tablas, 258 pruebas y 660 aserciones. Las referencias a controles pendientes y conteos anteriores de este documento describen la entrega histórica.

# Contrato del núcleo - Sistema 2

Versión del paso 0.5, 10 de noviembre de 2026. PHP 8.3 sin framework. Las firmas existentes se mantienen. Este manual describe las piezas que deben reutilizar los módulos de operaciones, marina, cobros y documentos.

## Instalar y verificar

Ejecuta `INICIAR-REGISTROS.cmd` en Windows. El inicializador utiliza `config/config.registros.php`, migra y prepara el administrador y las cuentas de los once roles. La base reside en `storage/registros/app_data.sqlite`. Guarda las contraseñas que muestra la terminal en el primer arranque.

Para ejecutar las pruebas, usa `php vendor/phpunit/phpunit/phpunit --colors=never` desde la raíz.

## Db: conexión y transacciones

```php
Db::conexion(): PDO
Db::transaccion(callable $fn): mixed
```

```php
use App\Nucleo\Db;
$st = Db::conexion()->prepare('SELECT id,numero FROM tbl_2_contenedores WHERE id=?');
$st->execute([$id]);
$fila = $st->fetch();
Db::transaccion(function () use ($id) {
    // Cambio de negocio y auditoría deben confirmarse juntos.
});
```

Se aplican foreign_keys=ON, journal_mode=WAL, synchronous=NORMAL, temp_store=MEMORY y busy_timeout=5000. La transacción externa utiliza BEGIN IMMEDIATE. Las transacciones anidadas se unen a la externa; no crean savepoints. Si la externa captura una excepción interna, sus cambios pueden confirmarse: propagar las excepciones cuando deba anularse toda la operación. Nunca usar PDO::beginTransaction.

Usar consultas preparadas para valores. Los nombres de tablas y columnas son constantes del código, nunca valores recibidos del cliente. created_at está en UTC y debe convertirse únicamente al mostrarlo.

## Auth: sesión

```php
Auth::usuario(): ?array
```

```php
use App\Nucleo\Auth;
$usuario = Auth::usuario(); // null o id, nombre, email, rol_id, rol
$usuarioId = $usuario['id'] ?? null;
```

El token JWT RS256 identifica al usuario; el rol y el estado activo se consultan en la base. No tomar rol_id ni usuario_id del formulario como identidad del solicitante. Contraseñas Argon2id, sesión de ocho horas y bloqueo de quince minutos tras cinco fallos. La cookie es HttpOnly, SameSite=Strict y Secure fuera de desarrollo. Cerrar sesión elimina la cookie del navegador; no existe una lista central de revocación de tokens.

## Permisos y rutas

```php
Permisos::exigir(string $modulo, string $accion): void
Permisos::puede(string $modulo, string $accion): bool
```

```php
use App\Nucleo\Permisos;
Permisos::exigir('m05', 'crear'); // ErrorHttp(403) si no está autorizado
if (Permisos::puede('m05', 'ver')) { /* Mostrar enlace */ }
```

Acciones: ver, crear, editar y borrar. El Administrador tiene acceso a todos los módulos portuarios. Gerencia recibe lectura en m17 y m20.

El método estático `rutas()` de cada `Controlador.php` devuelve:

```php
return [
    ['GET', '/m05', [Controlador::class, 'lista'], 'm05.ver'],
    ['POST', '/m05/guardar', [Controlador::class, 'guardar'], 'm05.crear'],
    ['GET', '/m05/{id}', [Controlador::class, 'detalle'], 'm05.ver'],
];
```

El front controller aplica permisos antes de llamar al controlador. Sin sesión redirige a /login con 303; sin permiso responde 403. `publico` no exige sesión. Los permisos mal formados fallan al cargar la ruta. Las rutas fijas ganan a las rutas con `{param}`: declarar /nuevo no permite confundirlo con un ID. No confiar únicamente en ocultar botones; los servicios de modificación también deben exigir permiso.

El contexto del módulo se fija al despachar la ruta. Para tareas CLI o pruebas, fijarlo explícitamente con `Contexto::establecerModulo('m05')`. Nunca recibirlo del formulario. Al finalizar una tarea CLI persistente, llamar a Contexto::reiniciar.

## CSRF

```php
Csrf::campo(): string
Csrf::verificar(): void
```

```php
<form method="post" action="/m05/guardar">
    <?= \App\Nucleo\Csrf::campo() ?>
    <button>Guardar</button>
</form>
```

```php
Csrf::verificar(); // ErrorHttp(419) si cookie y campo no coinciden
```

El front controller verifica todos los POST. Un controlador reutilizado fuera del front controller también debe verificarlo. GET no debe modificar datos.

## Auditoria

```php
Auditoria::registrar(string $accion, string $tabla, int $id, ?array $antes, ?array $despues): void
```

```php
use App\Nucleo\Auditoria;
Db::transaccion(function () use ($id, $antes, $despues) {
    // Guardar el cambio de negocio con consulta preparada.
    Auditoria::registrar('editar', 'tbl_2_m5_base', $id, $antes, $despues);
});
```

Guarda el usuario de la sesión, REMOTE_ADDR, JSON anterior y posterior y fecha UTC. Sin sesión, usuario_id es null: se reserva para tareas del sistema. No guardar contraseñas, JWT ni claves. Los campos password_hash, clave y token de primer nivel se excluyen; quien llama debe preparar listas de campos seguros, también en estructuras anidadas. Las pantallas administrativas ya preparan esas listas.

## Movimientos

```php
Movimientos::registrar(int $contenedorId, string $evento, array $datos = []): void
```

```php
use App\Nucleo\{Contexto,Movimientos};
// En HTTP, Contexto ya lo fijó la ruta m05.crear.
// En CLI: Contexto::establecerModulo('m05');
Db::transaccion(function () use ($contenedorId) {
    // Guardar paso Gate y sus validaciones de negocio.
    Movimientos::registrar($contenedorId, 'gate_entrada', ['carril' => 2]);
});
```

El módulo se toma del contexto del servidor y usuario_id de Auth::usuario. Valores con esos nombres dentro de datos solo son metadatos: no sustituyen las columnas. Exige contexto m01 a m20 y contenedor existente por clave foránea. El evento admite letras minúsculas, dígitos y guion bajo, hasta 80 caracteres. Usa JSON_THROW_ON_ERROR. Se une a la transacción externa. No valida por sí solo reglas portuarias: el módulo debe validar su operación antes de registrarla.

## Vista y escape

```php
Vista::mostrar(string $plantilla, array $datos = []): void
Vista::json(array $datos, int $codigo = 200): void
e(?string $texto): string
```

```php
use App\Nucleo\Vista;
Vista::mostrar('ejemplo/detalle', ['titulo' => 'Detalle', 'fila' => $fila]);
Vista::json(['registros' => $filas], 200); // Usar en una acción distinta
```

```php
<h1><?= e($fila['nombre']) ?></h1>
```

Las plantillas son fragmentos en app/vistas; no incluir otro html, head o body. Vista añade el marco, el menú por rol y el aviso de desarrollo sin cifrado. Las páginas 403/404/419/500 también lo usan, con una alternativa sin sesión si la base falla. La respuesta JSON no añade HTML. No pasar una ruta de plantilla del cliente. Usar e() en texto y atributos; no aplicarlo a HTML de confianza generado por Csrf::campo.

CSS y JavaScript locales bajo public/assets. CSP default-src 'self', X-Content-Type-Options nosniff, X-Frame-Options DENY y Referrer-Policy same-origin. Sin scripts ni estilos en línea.

## Validador

```php
Validador::validar(array $datos, array $reglas): array
```

```php
use App\Nucleo\Validador;
$errores = Validador::validar($_POST, [
    'nombre' => 'requerido|max:80',
    'orden' => ['requerido', 'entero', 'min:0', 'max:999'],
    'correo' => 'email',
    'fecha' => 'fecha',
    'estado' => 'en:activo,inactivo',
    'datos_json' => 'json',
]);
// [] si no hay errores; en caso contrario [campo => [mensajes]].
```

Reglas: requerido, entero, decimal, fecha, email, min, max, en:a,b,c y json. Opcionales vacíos se omiten. Cero es un valor válido para requerido. min/max comparan valor si se incluye entero o decimal; en otro caso comparan longitud Unicode. fecha exige YYYY-MM-DD y una fecha real. decimal usa punto, sin separador de miles ni notación científica. entero respeta los límites del entero de PHP. No usar decimal para dinero: almacenar y calcular centavos enteros.

No convierte ni sanea los datos. Después de validar, convertir los enteros, aplicar trim a los textos que lo requieran y escapar al mostrar. Las reglas desconocidas lanzan InvalidArgumentException para evitar errores silenciosos de programación. La validación no reemplaza permisos, CSRF, restricciones de base, existencia del registro ni reglas de negocio.

## Migraciones

Solo CREATE TABLE IF NOT EXISTS, CREATE INDEX IF NOT EXISTS e INSERT OR IGNORE. Nunca ALTER, UPDATE ni DELETE en los archivos de migración. Cada archivo se ejecuta de nuevo en cada corrida; no hay tabla de control. No renombrar ni eliminar tablas o campos del docente. Para cambiar CREATE TABLE durante el desarrollo, recrear únicamente una base desechable y volver a migrar; no borrar una base con información del usuario. Las restricciones de migraciones no prohíben los UPDATE/DELETE necesarios en las operaciones normales de los módulos.

## Revisión de secretos

`Secretos::detectar($raiz)` busca archivos de claves y patrones de claves privadas, JWT y claves API fuera de las carpetas privadas de claves y datos. La prueba SecretosTest se ejecuta con la suite y falla ante hallazgos. Es una comprobación limitada a patrones conocidos, no una garantía de ausencia de cualquier secreto. El empaquetado también debe excluir esas carpetas privadas, la base y .git.

## Lo pendiente después de esta entrega

Completar las tablas restantes de los módulos, las verificaciones EIR y precintos, operaciones de buque, 3D, cobros y documentos. Probar SQLCipher en Linux. Revisar con el docente las nueve tablas del núcleo propuestas y la inconsistencia de reportes y tablas de origen. El núcleo funcional y los datos demo no equivalen a un TOS completo ni a un despliegue de producción.

## Interfaces de Gate y patio

M05Gate\Repositorio::estaDentro(int $contenedorId): bool consulta la presencia usando el último paso Registrado; ignora Anulado. Los movimientos gate_anulado son compensaciones: los consumidores de entradas/salidas deben consultar los pasos activos del repositorio para no cobrar o medir eventos anulados.

M02Patio\Repositorio::posicionesOcupadas(): array y GET /api/3d/patio están disponibles con m02.ver. La API devuelve una lista de contenedor_id, numero, tipo (normal/reefer/hazmat/vacio), bloque, fila, columna y altura. No devuelve datos del conductor ni de cuentas.

Los servicios usan Contexto m05 o m02 según la ruta; los scripts CLI deben fijarlo explícitamente. Las salidas de Gate consultan M12Eir\Reglas::bloqueaSalida y M19Precintos\Reglas::precintoValido. Si falta una clase, se rechaza la salida. La sustitución de verificadores existe únicamente en pruebas aisladas, mediante una interfaz de servidor; no hay una bandera HTTP ni de configuración para omitir controles.
