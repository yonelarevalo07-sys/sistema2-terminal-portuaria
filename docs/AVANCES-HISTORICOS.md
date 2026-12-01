> Archivo histórico de entregas anteriores. Para instalar y probar la versión vigente, consulta el [README](../README.md).

# Sistema 2 - Terminal Portuaria Bahía Serena

Avance del 10 de noviembre de 2026. PHP 8.3, SQLite, sin framework.

## Inicio rápido en Windows

Con PHP 8.3 y Composer disponibles, ejecute INICIAR-DEMO.cmd. Abre el servidor en http://127.0.0.1:18765; mantenga la consola abierta. Consulte las contraseñas generadas en storage/accesos-demo.md. El administrador es demo1@tpbs.test; Agente de puerta es demo5@tpbs.test.

## Instalación manual

    composer install
    copy config\config.ejemplo.php config\config.php
    php herramientas/crear_claves.php
    php database/migrar.php
    php database/sembrar.php
    php vendor/phpunit/phpunit/phpunit
    php -S 127.0.0.1:18765 -t public

En Linux use cp en lugar de copy. Extensiones necesarias para este avance: PDO_SQLITE, sqlite3, openssl, mbstring, SimpleXML y soporte Argon2id; PHPUnit requiere dom y xml. Composer comprueba los requisitos.

La semilla solo funciona en desarrollo. Repetir conserva usuarios, contraseñas y cambios de permisos. Nunca copie las claves de otra instalación. El ZIP no contiene claves, configuración privada ni base de datos.

## Lo implementado

- Pasos 0.1 y 0.2 originales conservados.
- 0.3: acceso, sesión JWT RS256 de ocho horas, bloqueo por intentos y CSRF verificados por HTTP.
- 0.4: 11 roles, permisos por acción, rutas protegidas, menú filtrado y administración auditada.
- 0.5: Movimientos, Validador, Auditoria y Vista; módulo de ejemplo con lista, búsqueda, formulario y detalle; manual docs/NUCLEO.md y prueba de secretos.
- Datos de demostración preparados: 11 cuentas, 5 navieras, 8 buques y 300 contenedores ficticios. El núcleo y la semilla están disponibles en desarrollo; faltan integración compartida y SQLCipher real.

PBIP, patio 2D, Gate, EIR y precintos QR están disponibles. La salida Gate verifica inspección de la estadía actual, ausencia de daño grave abierto, patio liberado y precinto firmado vigente; al salir retira el precinto en la misma transacción. Hay 33 tablas: nueve del núcleo y tres por cada esquema m02, m04, m05, m12, m13, m14, m15 y m19. Operaciones de buque permite programar visitas y gestionar estados, con comprobación PBIP y batimetría en el atraque. SQLCipher debe validarse en Linux antes de producción.

## Entrega actual: EIR, precintos y salida

258 pruebas y 660 aserciones aprobadas. Consulte [AVANCE-EIR-PRECINTOS](AVANCE-EIR-PRECINTOS.md) para funciones, decisiones, evidencia y guion actualizado. La demostración local conserva una salida completa de BHSU0000011 y el precinto retirado TPBS-DEMO-0001. El ZIP arranca sin registros operativos ni secretos locales.

## Demostración anterior del núcleo (histórico)

1. Entre como Administrador y explique las cifras de datos ficticios.
2. Abra Usuarios y permisos; cree una cuenta y compruebe su registro en auditoría.
3. Salga y entre como Agente de puerta; compare los módulos del menú.
4. Escriba /admin en la dirección: recibirá 403.
5. Abra Módulo de ejemplo, cree un registro y consulte su detalle. Muestre docs/evidencia y explique que los módulos portuarios siguen pendientes.

## Pruebas

Resultado verificado: 228 pruebas y 605 aserciones. Véase docs/evidencia/phpunit.txt y http.txt.

En este sandbox Windows, is_readable devuelve false incluso si fopen lee el archivo. Para ejecutar PHPUnit aquí se usó un adaptador fuera del proyecto, sin cambiar PHPUnit. Se incluye una copia opcional en herramientas/phpunit-sandbox.php:

    php -d disable_functions=is_readable herramientas/phpunit-sandbox.php

En un equipo normal utilice el comando estándar. No se modifican los archivos de vendor. La creación, el detalle y el listado del módulo de ejemplo se verificaron en el navegador integrado. Véase docs/evidencia/navegador-0.5.txt.

## Base de datos y seguridad

Migraciones repetibles: solo CREATE TABLE IF NOT EXISTS, CREATE INDEX IF NOT EXISTS e INSERT OR IGNORE. No ALTER, UPDATE ni DELETE en archivos de migración. Los cambios de usuarios y permisos usan consultas preparadas y transacciones normales; el registro de auditoría se confirma junto al cambio.

Las transacciones anidadas se unen a la externa; no usar PDO::beginTransaction. created_at está en UTC. Las rutas literales tienen prioridad sobre parámetros. Firmas existentes del núcleo conservadas. Gerencia tiene lectura en m17 y m20; ampliar acceso de lectura requiere decisión del equipo.

En Windows el SQLite de desarrollo no cifra la base; el aviso rojo permanece visible. Todo entorno distinto de desarrollo exige SQLCipher y falla cerrado si falta. No publique storage/accesos-demo.md ni claves/.

## Guía para continuar

El estado vigente está en docs/AVANCE-GATE-PATIO.md. El avance PBIP se conserva en docs/AVANCE-M13.md. El historial del núcleo se conserva en docs/AVANCE-0.5.md. El contrato y las reglas de integración están en docs/NUCLEO.md. El ejemplo /ejemplo está disponible solo en desarrollo para el Administrador y usa filas separadas de tbl_2_estatus; no modifica estados de otros módulos ni agrega tablas al esquema previsto.

## Demostración de seguridad PBIP

Abra /m13 como Administrador o como Oficial de seguridad y marina (demo10@tpbs.test; contraseña local en storage/accesos-demo.md). Registre un control para una visita DEMO, seleccione Aprobado y Cerrado. La visita aparecerá aprobada solo en la revisión PBIP. Un nuevo control abierto o rechazado revoca esa decisión. Los registros cerrados no se editan. El nivel vigente se puede cambiar entre 1 y 3 con auditoría y versión. Las tres visitas son ficticias y no representan atraques programados.

## Presentación visual

La interfaz se renovó para la exposición: portada con guía del avance, navegación compacta por rol, panel PBIP con decisiones por visita y login adaptable a móvil. El CSS está centralizado en public/assets/css/app.css; la ilustración y los iconos SVG son locales. Consulte docs/AVANCE-VISUAL.md. Las funciones, cuentas y permisos se conservan.

## Gate y patio 2D

Abra /m05 para registrar una entrada (06:00 a 22:00, hora de Lima; cierre excluido). Abra /m02 para asignar un contenedor ingresado, moverlo o liberar su posición. Planificador de patio: demo3@tpbs.test; Agente de puerta: demo5@tpbs.test; Administrador puede demostrar ambos. Las contraseñas existentes no cambiaron.

La semilla agrega 8.000 posiciones y se puede repetir sin borrar ocupaciones. GET /api/3d/patio exige m02.ver y devuelve solo posiciones ocupadas. No hay vista 3D todavía. Las salidas de Gate se bloquean mientras falten los verificadores de inspección EIR o de precintos. No se usan permisos ficticios ni un modo de omitir comprobaciones.

## Desarrollo actual de marina

M14: mediciones por muelle/punto, reemplazo automático conservando historial, profundidad mínima vigente menos margen de 0,5 m. Las fechas futuras o anteriores a la vigente se rechazan. M04: visitas con ETA/ETD locales de Lima, reservas sin cruces por muelle, transición Programada → Atracada → Operando → Zarpó y cancelación desde Programada. ATA/ATD se toman del servidor. El atraque exige PBIP aprobado, profundidad suficiente y muelle desocupado. Los borradores de demostración sin ETA/ETD no reservan un intervalo ni permiten atracar.

Rol 10 registra batimetría; rol 2 programa visitas; rol 4 consulta y cambia estados. Administrador puede operar ambos. Se conservan las cuentas, claves y registros existentes. Las mediciones no se editan ni borran: se reemplazan con otra lectura. El cambio del margen todavía se realiza en configuración, sin pantalla propia. No se implementó caducidad automática de mediciones, mareas ni modelos hidrográficos.

Validación: 277 pruebas y 698 aserciones. Pendientes: secuencias de carga/descarga y sus movimientos por contenedor, practicaje/remolques, módulos restantes y SQLCipher real. Esta entrega no genera informes para el docente.

## Practicaje y remolques

M15 disponible en /m15 para Administrador y Oficial de seguridad y marina. Se programan servicios por visita, práctico, remolcadores 1 a 3 e intervalo de hora local de Lima. Rangos iniciales: hasta 150 m de eslora, 1 remolcador; hasta 250 m, 2; hasta 9.999 m, 3. La visita debe estar vigente, con programación completa y profundidad suficiente según M14. Recursos sin cruces de horario; los intervalos contiguos se permiten. También se evita el solapamiento del mismo nombre de práctico, normalizando espacios y mayúsculas.

Los servicios no se editan ni borran: se cancelan y se programa un reemplazo. Estados Realizado y Cancelado son terminales; ambos exigen resultado o motivo. Para confirmar realización debe haber terminado el intervalo y se revalidan visita, muelle, cantidad y profundidad. Las transacciones incluyen auditoría y asignación al responsable. Los servicios realizados conservan la reserva histórica; los cancelados liberan los recursos.

Validación actual: 296 pruebas, 736 aserciones; permisos y CSRF comprobados por HTTP. Servicio ficticio PRA-BCD3362C34 de DEMO-VIS-1 probado desde el navegador. CSS de selección de remolcadores y tarjetas adaptable a móvil. No se generaron informes para el docente.

Límites: tres remolcadores identificados por número, sin catálogo de potencia/mantenimiento; identificación del práctico por nombre, sin padrón o licencias. M15 no es todavía un requisito adicional del cambio de estado de atraque en M04. Falta integrar secuencias de carga/descarga y sus movimientos por contenedor.

## Secuencia de maniobras M04

Se guarda dentro de datos_json de la visita, sin agregar tablas. Planificador de buques y Administrador agregan, ordenan y retiran contenedores del plan mientras la visita está Programada o Atracada. Máximo 500 maniobras, un registro por contenedor y visita. Al pasar a Operando el plan queda congelado. Los roles con permiso M04 editar, incluido Jefe de operaciones, confirman solo la siguiente maniobra pendiente. Cada confirmación genera buque_carga o buque_descarga con visita, buque, orden, responsable y hora real; movimiento, plan y auditoría se guardan juntos o se revierten juntos. No se registra zarpe con maniobras pendientes. Las visitas sin secuencia pueden mantener el flujo anterior.

Cada acción exige la revisión actual del plan: los cambios concurrentes y reenvíos se rechazan, sin confirmar una maniobra diferente ni duplicar movimientos. El historial de auditoría conserva los cambios del plan. La confirmación es documental: no asigna posiciones de patio, no registra pasos Gate ni modela la presencia del contenedor a bordo. Si el contenedor ocupa patio, se rechaza la confirmación hasta liberar su posición. Esa integración física y el plan de estiba quedan pendientes.

Validación actual: 315 pruebas, 774 aserciones. HTTP: permisos por rol, CSRF 419, campos incompletos/arrays 422 y revisión antigua 409. En la web se planificaron dos maniobras ficticias para DEMO-VIS-1, se reordenaron, se comprobó el bloqueo de zarpe y se confirmaron en orden. No se generó documentación para el docente.

## Presencia terrestre y marítima

Las maniobras nuevas con presencia_version=1 actualizan una proyección de presencia en App/Nucleo/Presencia.php a partir de movimientos y pasos Gate activos. No se agregan tablas ni se convierten maniobras documentales históricas en traslados físicos. Estado: fuera, terminal o buque. Una descarga crea estadía mar:<id_movimiento>; una entrada terrestre usa gate:<id_paso>. La descarga sin registro previo a bordo se admite como recepción desde un buque externo de la visita operativa. Si ya existe un buque registrado, debe coincidir. No se implementó manifiesto de llegada todavía.

Patio acepta ingresos terrestres y marítimos. EIR y precintos se vinculan a estadia_id; se conserva gate_entrada_id y se interpreta para los documentos anteriores. Gate::entradaActivaId devuelve únicamente el ingreso terrestre vigente; Gate::estaDentro conserva su firma y consulta presencia terminal de ambas vías. VerificadorSalida::registrarSalida recibe ahora string de estadía como segundo argumento. Los ingresos por mar no fabrican pasos de camión.

La carga al buque exige presencia terminal, patio liberado, EIR de esa estadía sin graves abiertos y precinto válido. El precinto se retira en la misma transacción, con visita_salida_id, y el contenedor queda a bordo. No puede asignarse a patio ni ingresar por camión hasta una descarga posterior. No se anulan pasos Gate anteriores a maniobras marítimas integradas. Un rollback preserva presencia, precinto, plan y movimientos.

Validación: 329 pruebas y 802 aserciones; 14 escenarios nuevos de integración y regresión del flujo terrestre. Se mantiene la misma estructura de 33 tablas. Próximos pendientes: manifiestos de llegada, plan de estiba y cargas especiales. Los apartados previos describen entregas históricas cuando difieren de esta sección. No se prepararon informes para el docente.

## Manifiesto de llegada (estado vigente)

M04 incorpora la declaración por visita dentro de datos_json.manifiesto; no se agregan tablas. Administrador y Planificador de buques pueden agregar o retirar hasta 500 contenedores del catálogo mientras la visita está Programada o Atracada y el manifiesto es Borrador. La confirmación exige al menos un contenedor y fija actor, hora y revisión del servidor. Un manifiesto Confirmado no se modifica. Cada cambio y confirmación se audita en la misma transacción. Se rechazan duplicados, contenedores inexistentes, revisiones antiguas, contenedores ya en terminal o registrados a bordo de otro buque.

Solo se agregan descargas de contenedores incluidos en el manifiesto confirmado de esa visita. Se vuelve a validar al iniciar Operando y al ejecutar la descarga. El movimiento y la maniobra guardan manifiesto_revision. El manifiesto distingue recepción confirmada y ausencia de descarga; declarar un contenedor no modifica su presencia, ni exige descargar todos los contenedores declarados. La carga sin descargas no necesita una declaración de llegada. Visitas y movimientos anteriores conservan su historial y no reciben declaraciones inventadas.

Validación: 350 pruebas y 838 aserciones; permisos por rol y CSRF revisados por HTTP. Caso de navegador DEMO-VIS-2: BHSU0000069 y BHSU0000074 declarados, manifiesto confirmado, BHSU0000069 descargado y BHSU0000074 sin descarga. Se conservan las 33 tablas y las claves/cuentas existentes. La captura Web_Manifiesto.png muestra el resultado.

Fuera del alcance de esta entrega: importación masiva y alta de contenedores desde el manifiesto, rectificaciones de declaraciones confirmadas, integración aduanera y plan de estiba. Este módulo es parte de la web; no se prepararon informes para el docente. Los apartados anteriores que indican que falta el manifiesto describen el estado histórico.
