# Prueba manual del gemelo 3D (11/11/2026)

Instalación limpia en una copia aislada: `crear_claves.php`, `sembrar.php`, `escenario_portable.php` (repetido: «ya estaba cargado») y `php -S 127.0.0.1:18765 -t public`. Navegador Chromium con WebGL por software (Playwright), 1366×900 y 390×844.

| Comprobación | Resultado |
| --- | --- |
| `/m01/{id}` como Administrador | Buque 3D con 2 celdas coloreadas por peso; clic en celda muestra BHSU0000053, 19,8 t, bahía 3 · fila 6 · nivel 1, «Carga de la secuencia». CG 0,049 m a babor, dentro del límite |
| `/api/3d/buque/{id}` | 200, JSON con plan, visita, buque, dimensiones (13×10×8), celdas y estabilidad |
| `/m02/3d` | Mismo número de contenedores que la grilla 2D (1 con el escenario; 291 tras ocupar posiciones de prueba). Filtro por bloque y ficha con historial |
| `/m03/3d` | 26 máquinas del escenario fijo; animadas las 2 maniobras confirmadas con STS-01 (descarga a A-01-01-1 y carga) |
| Jefe de operaciones en `/m03/3d` | 200, sin botón «Cargar escenario» |
| Gerencia en `/m17/{id}` y `/archivo` de un reporte de estiba, `/m01`, `/api/3d/buque/1` | 403 en las cuatro |
| M17 tipo 1 generado desde la web | PDF firmado, detalle con resumen |
| Móvil 390 px en `/m01/{id}` | Sin desplazamiento horizontal (scrollWidth 390) |
| Errores de consola JavaScript | Ninguno |

No se midió fluidez con 8 000 contenedores reales: la semilla solo tiene 300 contenedores. El visor usa `InstancedMesh` con capacidad 8 000.
