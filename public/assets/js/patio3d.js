// M02 · Patio en 3D. Lee GET /api/3d/patio cada 5 s; las cajas son las posiciones Ocupadas de la base.
import { THREE, crearEscena, alHacerClic, ficha, pedirJson, soportaWebGL, mensaje } from './visor3d.js?v=20261123-camara';
import { decorado, origenBloque, PASO } from './puerto3d.js';

import { crearCajasPatio } from './patio-cajas.js';

async function iniciar() {
  const cont = document.getElementById('patio-3d');
  if (!cont) return;
  const estado = document.getElementById('patio-estado');
  if (!soportaWebGL()) { mensaje(cont, 'Este navegador no admite WebGL. Use la grilla 2D.'); estado.textContent = 'Sin WebGL'; return; }
  const ctx = crearEscena(cont, { distancia: 260, objetivo: [0, 0, 50] });
  decorado(THREE, ctx.escena);
  const encuadre = new THREE.Box3(new THREE.Vector3(-178, 0, -35), new THREE.Vector3(164, 18, 146));
  ctx.encuadrar(encuadre);
  const modelo = crearCajasPatio(ctx.escena);
  const cajas = modelo.cajas;
  const filtro = document.getElementById('patio-bloque');
  const dl = document.getElementById('patio-ficha');
  const lista = document.getElementById('patio-historial');
  const ocupadas = document.getElementById('patio-ocupadas');
  let visibles = [];
  let seleccion = null;
  let ultimaConsulta = '';

  function dibujar(datos) {
    visibles = modelo.pintar(datos, filtro.value, seleccion);
    ocupadas.textContent = String(datos.length);
    estado.textContent = visibles.length + ' contenedores visibles' + (ultimaConsulta ? ' · Datos de ' + ultimaConsulta : '');
    if (seleccion !== null && !visibles.some(c => c.contenedor_id === seleccion)) {
      seleccion = null;
      ficha(dl, [['Estado', 'Seleccione un contenedor.']]);
      lista.textContent = '';
    }
  }

  let ultimo = [];
  async function actualizar() {
    try {
      ultimo = await pedirJson(cont.dataset.api);
      ultimaConsulta = new Date().toLocaleTimeString('es-PE');
      dibujar(ultimo);
    } catch {
      estado.textContent = 'No se pudo actualizar; se reintentará en 5 s.';
    }
  }

  filtro.addEventListener('change', () => {
    dibujar(ultimo);
    const o = filtro.value ? origenBloque(filtro.value) : null;
    if (o) ctx.encuadrar(new THREE.Box3(new THREE.Vector3(o.x - 7, 0, o.z - 7), new THREE.Vector3(o.x + 10 * PASO.columna + 7, 18, o.z + 20 * PASO.fila + 7)));
    else ctx.encuadrar(encuadre);
  });

  alHacerClic(ctx, () => [cajas], async (hit) => {
    if (!hit || hit.instanceId === undefined) return;
    const c = visibles[hit.instanceId];
    seleccion = c.contenedor_id;
    dibujar(ultimo);
    ficha(dl, [['Contenedor', c.numero], ['Posición', c.bloque + '-' + String(c.fila).padStart(2, '0') + '-' + String(c.columna).padStart(2, '0') + '-' + c.altura], ['Tipo', c.tipo]]);
    lista.textContent = '';
    try {
      const f = await pedirJson(cont.dataset.ficha + encodeURIComponent(c.contenedor_id));
      if (seleccion !== c.contenedor_id) return;
      ficha(dl, [['Contenedor', f.numero], ['Posición', f.posicion.codigo], ['Tipo', f.tipo], ['Tamaño', f.tamano + ' pies'], ['Naviera', f.naviera]]);
      for (const h of f.historial) {
        const li = document.createElement('li');
        li.textContent = h.fecha_utc + ' UTC · ' + h.evento + ' (' + h.modulo + ')';
        lista.appendChild(li);
      }
    } catch {
      if (seleccion !== c.contenedor_id) return;
      const li = document.createElement('li');
      li.textContent = 'No se pudo cargar el historial (¿el contenedor salió del patio?).';
      lista.appendChild(li);
    }
  });

  await actualizar();
  setInterval(actualizar, 5000);
}

iniciar();
