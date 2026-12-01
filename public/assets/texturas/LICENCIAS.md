# Texturas de los escenarios 3D

Los nueve mapas JPG 1K de esta carpeta son recursos originales de Poly Haven,
descargados sin modificaciones el 15 de noviembre de 2026. Se incluyen localmente
para que el visor no dependa de servicios externos en ejecución.

| Recurso | Autor | Página oficial | Escala del original |
| --- | --- | --- | --- |
| Asphalt 02 | Rob Tuytel | https://polyhaven.com/a/asphalt_02 | 3 × 3 m |
| Concrete Floor 02 | Rob Tuytel | https://polyhaven.com/a/concrete_floor_02 | 2 × 2 m |
| Gravel Ground 01 | Rob Tuytel | https://polyhaven.com/a/gravel_ground_01 | 3 × 3 m |

Licencia de todos estos recursos: **CC0 1.0 Universal**.

- Declaración oficial del proveedor: https://polyhaven.com/license
- Resumen oficial de CC0: https://creativecommons.org/publicdomain/zero/1.0/
- Texto legal: https://creativecommons.org/publicdomain/zero/1.0/legalcode

CC0 permite copiar, modificar y redistribuir los recursos, incluidos usos
comerciales, sin exigir atribución. Se conserva este reconocimiento voluntario
para documentar la procedencia.

Cada recurso incluye albedo (`diff`, sRGB), normal OpenGL (`nor_gl`, datos lineales)
y rugosidad (`rough`, datos lineales). No se descargan imágenes de vista previa
ni contenido editorial del sitio. `fuentes.json` registra el enlace exacto de cada
mapa, su tamaño y el MD5 publicado en la API oficial. Los nueve archivos se
comprobaron contra ese manifiesto al descargarlos.

Manifiestos oficiales utilizados:

- https://api.polyhaven.com/files/asphalt_02
- https://api.polyhaven.com/files/concrete_floor_02
- https://api.polyhaven.com/files/gravel_ground_01

El micrograno de la pintura metálica se genera de forma determinista en
`materiales-industriales.js`; es código del proyecto y no requiere recursos ni
licencias adicionales.
