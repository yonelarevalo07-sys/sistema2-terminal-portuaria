import * as THREE from '../three/three.module.min.js';

// Los mapas fotográficos se sirven desde la instalación, sin CDN en ejecución.
const directorio = new URL('../texturas/', import.meta.url);
const cargador = new THREE.TextureLoader();
const fuentes = new Map();
const mapas = new Map();
const materiales = new Map();
const neutros = new Map();
const superficies = {
  asfalto: { archivo: 'asphalt_02', metros: 3, color: 0xffffff, normal: .62 },
  hormigon: { archivo: 'concrete_floor_02', metros: 2, color: 0xe6e4dd, normal: .48 },
  terreno: { archivo: 'gravel_ground_01', metros: 3, color: 0xe6dfd0, normal: .72 },
};

function limitar(valor, minimo, maximo, defecto) {
  return Number.isFinite(Number(valor)) ? Math.max(minimo, Math.min(maximo, Number(valor))) : defecto;
}

function repeticion(valor, defecto = [1, 1]) {
  return [limitar(valor?.[0], .001, 2000, defecto[0]), limitar(valor?.[1], .001, 2000, defecto[1])];
}

function claveDe(valor) {
  if (valor?.isTexture) return ['textura', valor.uuid];
  if (valor?.isColor) return ['color', valor.getHexString()];
  if (valor?.isVector2) return [valor.x, valor.y];
  if (Array.isArray(valor)) return valor.map(claveDe);
  if (valor && typeof valor === 'object') {
    return Object.keys(valor).sort().map(clave => [clave, claveDe(valor[clave])]);
  }
  return valor;
}

function claveMaterial(tipo, color, opciones) {
  return JSON.stringify([tipo, new THREE.Color(color).getHexString(), claveDe(opciones)]);
}

function imagenNeutra(papel) {
  if (!neutros.has(papel)) {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 1;
    const contexto = canvas.getContext('2d');
    contexto.fillStyle = papel === 'normal' ? 'rgb(128,128,255)' : '#ffffff';
    contexto.fillRect(0, 0, 1, 1);
    neutros.set(papel, canvas);
  }
  return neutros.get(papel);
}

/** Repeat independiente; Source y almacenamiento GPU compartidos por archivo. */
function mapaLocal(archivo, papel, repetir) {
  const clave = JSON.stringify([archivo, papel, repetir]);
  if (mapas.has(clave)) return mapas.get(clave);
  if (!fuentes.has(archivo)) {
    const fuente = { textura: null, imagen: null, source: new THREE.Source(imagenNeutra(papel)), copias: new Set() };
    fuentes.set(archivo, fuente);
    fuente.textura = cargador.load(new URL(archivo, directorio).href, textura => {
      fuente.imagen = textura.image;
      // Liberar TODAS las variantes antes de reemplazar el almacenamiento de 1 px.
      for (const copia of fuente.copias) copia.dispose();
      fuente.source.data = textura.image;
      for (const copia of fuente.copias) {
        copia.userData.cargada = true;
        copia.needsUpdate = true;
      }
    }, undefined, () => {
      console.warn('No se pudo cargar la textura local: ' + archivo);
    });
  }
  const fuente = fuentes.get(archivo);
  const textura = new THREE.Texture();
  textura.source = fuente.source;
  textura.name = archivo;
  textura.wrapS = textura.wrapT = THREE.RepeatWrapping;
  textura.repeat.set(...repetir);
  textura.anisotropy = 8;
  textura.colorSpace = papel === 'color' ? THREE.SRGBColorSpace : THREE.NoColorSpace;
  textura.userData.cargada = Boolean(fuente.imagen);
  fuente.copias.add(textura);
  textura.needsUpdate = true;
  mapas.set(clave, textura);
  return textura;
}

let pintura;

/** Micrograno periódico: no introduce manchas gigantes ni cambia el color del equipo. */
function mapasPintura() {
  if (pintura) return pintura;
  const lado = 256, alturas = new Float32Array(lado * lado);
  const color = new Uint8Array(lado * lado * 4);
  const rugosidad = new Uint8Array(lado * lado * 4);
  const normal = new Uint8Array(lado * lado * 4);
  let semilla = 0x36d791b5;
  const azar = () => {
    semilla = (Math.imul(semilla, 1664525) + 1013904223) >>> 0;
    return semilla / 4294967296;
  };
  for (let y = 0; y < lado; y++) {
    for (let x = 0; x < lado; x++) {
      const i = y * lado + x, p = i * 4;
      const grano = azar(), fino = azar();
      const roce = Math.pow(Math.max(0, Math.sin(x * .14 + Math.sin(y * .073) * 1.7)), 26);
      const tono = Math.round(246 - grano * 7 - roce * 9);
      alturas[i] = grano * .22 + fino * .06 - roce * .1;
      color.set([tono, tono, tono, 255], p);
      const r = Math.round(221 + fino * 22 - roce * 13);
      rugosidad.set([r, r, r, 255], p);
    }
  }
  const altura = (x, y) => alturas[((y + lado) % lado) * lado + (x + lado) % lado];
  for (let y = 0; y < lado; y++) {
    for (let x = 0; x < lado; x++) {
      const dx = altura(x - 1, y) - altura(x + 1, y);
      const dy = altura(x, y - 1) - altura(x, y + 1);
      const n = new THREE.Vector3(dx, dy, 1).normalize();
      normal.set([Math.round((n.x * .5 + .5) * 255), Math.round((n.y * .5 + .5) * 255), Math.round((n.z * .5 + .5) * 255), 255], (y * lado + x) * 4);
    }
  }
  const crear = (datos, nombre, esColor = false) => {
    const mapa = new THREE.DataTexture(datos, lado, lado, THREE.RGBAFormat);
    mapa.name = nombre;
    mapa.wrapS = mapa.wrapT = THREE.RepeatWrapping;
    mapa.magFilter = THREE.LinearFilter;
    mapa.minFilter = THREE.LinearMipmapLinearFilter;
    mapa.generateMipmaps = true;
    mapa.anisotropy = 4;
    mapa.colorSpace = esColor ? THREE.SRGBColorSpace : THREE.NoColorSpace;
    mapa.needsUpdate = true;
    return mapa;
  };
  pintura = {
    map: crear(color, 'pintura-microdesgaste-color', true),
    roughnessMap: crear(rugosidad, 'pintura-microdesgaste-rugosidad'),
    normalMap: crear(normal, 'pintura-microdesgaste-normal'),
  };
  return pintura;
}

const variantesPintura = new Map();
function pinturaRepetida(repetir) {
  const clave = JSON.stringify(repetir);
  if (!variantesPintura.has(clave)) {
    const resultado = {};
    for (const [papel, original] of Object.entries(mapasPintura())) {
      const copia = original.clone();
      copia.repeat.set(...repetir);
      copia.needsUpdate = true;
      resultado[papel] = copia;
    }
    variantesPintura.set(clave, resultado);
  }
  return variantesPintura.get(clave);
}

/**
 * Pintura industrial con grano fino. Opciones estándar de MeshStandardMaterial.
 * Extras: textura:false para vidrio/goma; desgaste:0..3; repetir:[u,v].
 * Los materiales devueltos se comparten: usar clone() antes de alterarlos.
 */
export function materialIndustrial(color, opciones = {}) {
  const clave = claveMaterial('industrial', color, opciones);
  if (materiales.has(clave)) return materiales.get(clave);
  const { repetir: repeticionPedida, desgaste = 1, textura = true, ...parametros } = opciones;
  const vidrio = parametros.transparent && Number(parametros.opacity ?? 1) < .95;
  const usarMapas = textura && !vidrio;
  const granularidad = limitar(desgaste, 0, 3, 1);
  const mat = new THREE.MeshStandardMaterial({
    color,
    roughness: vidrio ? .16 : .65,
    metalness: vidrio ? .05 : .25,
    ...(usarMapas ? pinturaRepetida(repeticion(repeticionPedida, [2, 2])) : {}),
    normalScale: new THREE.Vector2(.32 * granularidad, .32 * granularidad),
    ...parametros,
  });
  mat.name = 'industrial-' + new THREE.Color(color).getHexString();
  materiales.set(clave, mat);
  return mat;
}

/**
 * Superficie fotográfica PBR. repetir:[u,v] actúa sobre UV 0..1 originales.
 * metros:[ancho,largo] calcula el repeat físico (asfalto/grava 3 m; hormigón 2 m).
 * Aplicar antes de compactar: los UV se conservan al unir geometrías.
 * Cada malla debe usar el material con repeat acorde a su tamaño, sin escalar
 * posteriormente su geometría. Para ajustes posteriores, clone() del material.
 */
export function materialSuperficie(tipo, opciones = {}) {
  const { repetir: repeticionPedida, metros, color, intensidadNormal, ...parametros } = opciones;
  if (tipo === 'cubierta') {
    return materialIndustrial(color ?? 0x727a7d, {
      roughness: .68, metalness: .42,
      repetir: repeticion(repeticionPedida, metros ? [metros[0] / 3, metros[1] / 3] : [4, 4]),
      ...parametros,
    });
  }
  const superficie = superficies[tipo];
  if (!superficie) throw new Error('Superficie industrial desconocida: ' + tipo);
  const repetir = repeticion(repeticionPedida, metros ? [metros[0] / superficie.metros, metros[1] / superficie.metros] : [1, 1]);
  const tinte = color ?? superficie.color;
  const clave = claveMaterial(tipo, tinte, { repetir, intensidadNormal, ...parametros });
  if (materiales.has(clave)) return materiales.get(clave);
  const ruta = superficie.archivo + '/' + superficie.archivo;
  const fuerza = limitar(intensidadNormal, 0, 3, superficie.normal);
  const mat = new THREE.MeshStandardMaterial({
    color: tinte,
    map: mapaLocal(ruta + '_diff_1k.jpg', 'color', repetir),
    normalMap: mapaLocal(ruta + '_nor_gl_1k.jpg', 'normal', repetir),
    roughnessMap: mapaLocal(ruta + '_rough_1k.jpg', 'rugosidad', repetir),
    normalScale: new THREE.Vector2(fuerza, fuerza),
    roughness: 1,
    metalness: 0,
    ...parametros,
  });
  mat.name = 'superficie-' + tipo;
  // Mantener el desgaste fotografiado con un tono mineral neutro.
  const desaturacion = tipo === 'hormigon' ? .85 : .25;
  mat.onBeforeCompile = shader => {
    shader.fragmentShader = shader.fragmentShader.replace('#include <map_fragment>',
      '#include <map_fragment>\ndiffuseColor.rgb = mix(diffuseColor.rgb, vec3(dot(diffuseColor.rgb, vec3(.2126,.7152,.0722))), ' + desaturacion + ');');
  };
  mat.customProgramCacheKey = () => 'superficie-mineral-' + desaturacion;
  mat.userData.escalaTexturaMetros = superficie.metros;
  materiales.set(clave, mat);
  return mat;
}
