import { THREE } from './visor3d.js';
import { CONT, posicionPatio } from './puerto3d.js';
import { materialesContenedor } from './modelos3d.js';
const COLOR = { normal: 0x578d7e, reefer: 0x649bb5, hazmat: 0xd8ab58, vacio: 0xdce2c9 };
export const MAX_PATIO = 8000;
export function crearCajasPatio(escena) {
  const cajas = new THREE.InstancedMesh(new THREE.BoxGeometry(CONT.largo, CONT.alto * 0.96, CONT.ancho), materialesContenedor(), MAX_PATIO);
  cajas.castShadow = true; cajas.receiveShadow = true;
  cajas.count = 0; escena.add(cajas);
  const matriz = new THREE.Matrix4(), color = new THREE.Color();
  return { cajas, pintar(datos, bloque = '', seleccion = null) {
    const visibles = datos.filter(c => !bloque || c.bloque === bloque).slice(0, MAX_PATIO);
    visibles.forEach((c, i) => { const p = posicionPatio(c.bloque, c.fila, c.columna, c.altura); matriz.makeTranslation(p.x, p.y, p.z); cajas.setMatrixAt(i, matriz); cajas.setColorAt(i, color.setHex(c.contenedor_id === seleccion ? 0xf1c85f : COLOR[c.tipo] ?? COLOR.normal)); });
    cajas.count = visibles.length; cajas.instanceMatrix.needsUpdate = true;
    if (cajas.instanceColor) cajas.instanceColor.needsUpdate = true;
    cajas.computeBoundingSphere(); return visibles;
  }};
}
