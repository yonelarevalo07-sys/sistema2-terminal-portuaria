# Cielo HDR de la terminal

- Recurso: **Kloofendal 48d Partly Cloudy (Pure Sky)**, 1K Radiance HDR, 1024 x 512.
- Autores: **Greg Zaal** (original) y **Jarod Guest** (edición de cielo).
- Fuente primaria: https://polyhaven.com/a/kloofendal_48d_partly_cloudy_puresky
- Archivo: https://dl.polyhaven.org/file/ph-assets/HDRIs/hdr/1k/kloofendal_48d_partly_cloudy_puresky_1k.hdr
- Metadatos: https://api.polyhaven.com/files/kloofendal_48d_partly_cloudy_puresky
- Licencia: **CC0 1.0 / dominio público**, https://polyhaven.com/license y https://creativecommons.org/publicdomain/zero/1.0/
- Descargado el 15/11/2026. Tamaño: 1 435 119 bytes. MD5 verificado: `c69498687e876bf68d2a8b8a62234eb9`.

El recurso es un cielo de mediodía parcialmente nublado, sin edificios ni terreno fotográfico. Suministra fondo, iluminación ambiental y reflejos de los materiales. No representa la ubicación real de Bahía Serena. Se sirve desde el proyecto, sin dependencia de CDN durante el uso.

## Cargador

`../three/RGBELoader.js` procede de Three.js **r170**, la misma versión de `three.module.min.js` que ya utiliza el proyecto:
https://github.com/mrdoob/three.js/blob/r170/examples/jsm/loaders/RGBELoader.js

Única modificación: el import `three` se cambia por `./three.module.min.js` para resolver la dependencia local. Se conservan comentarios y código original. Licencia MIT de Three.js incluida en `../three/LICENSE.txt`.

## Uso del recurso

RGBELoader interpreta el HDR en espacio lineal; no se debe marcar como sRGB. Para el fondo, se asigna `THREE.EquirectangularReflectionMapping` al mapa original. Para la iluminación y los reflejos se obtiene una textura filtrada con `PMREMGenerator.fromEquirectangular`. El visor conserva ambos recursos hasta cerrarse y entonces los libera.