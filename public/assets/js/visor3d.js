// Escenas y controles compartidos. Three.js y recursos locales, sin servicios externos.
import * as THREE from '../three/three.module.min.js';
import { OrbitControls } from '../three/OrbitControls.js';
import { RGBELoader } from '../three/RGBELoader.js';
export { THREE };

// El HDR de cielo puro no contiene tierra: prolongar su horizonte con la misma
// bruma del mar evita mostrar el hemisferio inferior gris al inclinar la cámara.
function cieloMarino(textura,color) {
  const mat=new THREE.ShaderMaterial({
    uniforms:{mapa:{value:textura},bruma:{value:new THREE.Color(color)}},
    vertexShader:`varying vec3 direccion;void main(){direccion=position;gl_Position=projectionMatrix*modelViewMatrix*vec4(position,1.0);}`,
    fragmentShader:`
      uniform sampler2D mapa;uniform vec3 bruma;varying vec3 direccion;
      void main(){
        vec3 d=normalize(direccion);float y=max(d.y,.015);
        vec2 uv=vec2(atan(d.z,d.x)*.159154943+.5,asin(clamp(y,-1.0,1.0))*.318309886+.5);
        vec3 cielo=texture2D(mapa,uv).rgb*.7;
        cielo=mix(cielo,bruma,smoothstep(0.0,.16,-d.y));
        gl_FragColor=vec4(cielo,1.0);
        #include <tonemapping_fragment>
        #include <colorspace_fragment>
      }`,
    side:THREE.BackSide,depthWrite:false,depthTest:false,
  });
  const dome=new THREE.Mesh(new THREE.SphereGeometry(3500,32,16),mat);
  dome.name='cielo-marino';dome.frustumCulled=false;dome.renderOrder=-1000;
  dome.onBeforeRender=(_renderer,_escena,camara)=>{dome.position.copy(camara.position);dome.updateMatrixWorld();};
  return dome;
}

export function crearEscena(contenedor, { distancia = 240, objetivo = [0, 0, 35], fondo = 0xb9c9d0, margen = 1.13 } = {}) {
  contenedor.textContent = '';
  const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: false });
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.75));
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = .9;
  renderer.shadowMap.enabled = true;
  renderer.shadowMap.type = THREE.PCFSoftShadowMap;
  const lienzo = renderer.domElement;
  lienzo.tabIndex = 0;
  lienzo.setAttribute('aria-label', 'Escenario 3D. Usa Mover o las flechas para desplazarte y haz doble clic para cambiar el centro de giro.');
  contenedor.appendChild(lienzo);
  const escena = new THREE.Scene();
  escena.background = new THREE.Color(fondo);
  escena.fog = new THREE.Fog(fondo, 950, 2600);
  escena.environmentIntensity = .5;
  // Cielo HDR fotografiado y mapas locales: metal, vidrio y pintura reflejan el entorno.
  const pmrem = new THREE.PMREMGenerator(renderer);
  pmrem.compileEquirectangularShader();
  let entorno = null, cielo = null, cupula = null, cerrado = false;
  new RGBELoader().load(new URL('../entorno/kloofendal_48d_partly_cloudy_puresky_1k.hdr',import.meta.url).href, hdr => {
    if(cerrado){hdr.dispose();return;}
    hdr.mapping = THREE.EquirectangularReflectionMapping;
    cielo = hdr; entorno = pmrem.fromEquirectangular(hdr);
    escena.environment = entorno.texture;
    cupula=cieloMarino(hdr,fondo);escena.add(cupula);
    pmrem.dispose();
  },undefined,()=>{pmrem.dispose();});
  (escena.userData.liberarRecursos??=[]).push(()=>{cerrado=true;entorno?.dispose();cielo?.dispose();cupula?.geometry.dispose();cupula?.material.dispose();pmrem.dispose();});
  const camara = new THREE.PerspectiveCamera(40, 1, 1, 4000);
  const direccionInicial = new THREE.Vector3(1.05,.95,1.2).normalize();
  let direccionHome = direccionInicial.clone();
  camara.position.copy(new THREE.Vector3(...objetivo)).addScaledVector(direccionInicial, distancia);
  const controles = new OrbitControls(camara, lienzo);
  controles.target.set(...objetivo);
  controles.enableDamping = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  controles.zoomToCursor = true;
  controles.listenToKeyEvents(lienzo);
  lienzo.addEventListener('pointerdown', () => lienzo.focus({ preventScroll: true }));
  controles.dampingFactor = .09; controles.maxPolarAngle = Math.PI * .485;
  controles.minDistance = 8; controles.maxDistance = 1800;
  escena.add(new THREE.HemisphereLight(0xdce9f1, 0x5b6260, .35));
  const sol = new THREE.DirectionalLight(0xfff3dc, 2.6);
  sol.position.set(-170,250,-160); sol.target.position.set(0,0,35); escena.add(sol.target);
  const sombra = window.matchMedia('(max-width: 700px)').matches ? 2048 : 4096;
  sol.castShadow = true; sol.shadow.mapSize.set(sombra,sombra);
  Object.assign(sol.shadow.camera, {left:-260,right:260,top:240,bottom:-240,near:1,far:650});
  sol.shadow.camera.updateProjectionMatrix();
  sol.shadow.normalBias = .25; sol.shadow.bias = -.00015; sol.shadow.radius = 2;
  escena.add(sol);
  let limites = new THREE.Box3(new THREE.Vector3(-195,-2,-115), new THREE.Vector3(190,45,145));
  const ctx = { escena, camara, renderer, controles, animando: !window.matchMedia('(prefers-reduced-motion: reduce)').matches };

  function fijarVista(centro, posicion) {
    if (controles.enableDamping) {
      controles.enableDamping = false;
      controles.update();
      controles.enableDamping = true;
    }
    controles.target.copy(centro);
    camara.position.copy(posicion);
    controles.update();
  }

  ctx.centrar = punto => {
    const posicion = camara.position.clone().sub(controles.target).add(punto);
    fijarVista(punto, posicion);
  };

  // Ajusta las ocho esquinas al campo de visión real, incluido el lienzo móvil.
  function encuadrar(caja = limites, direccion = direccionInicial) {
    limites = caja.clone();
    const centro = limites.getCenter(new THREE.Vector3());
    const dir = direccion.clone().normalize();
    const derecha = new THREE.Vector3().crossVectors(new THREE.Vector3(0,1,0),dir).normalize();
    const arriba = new THREE.Vector3().crossVectors(dir,derecha).normalize();
    const tangenteY = Math.tan(THREE.MathUtils.degToRad(camara.fov/2));
    const tangenteX = tangenteY * camara.aspect;
    let d = 10;
    for (const x of [limites.min.x,limites.max.x]) for (const y of [limites.min.y,limites.max.y]) for (const z of [limites.min.z,limites.max.z]) {
      const p = new THREE.Vector3(x,y,z).sub(centro);
      d = Math.max(d,p.dot(dir)+Math.abs(p.dot(derecha))/tangenteX,p.dot(dir)+Math.abs(p.dot(arriba))/tangenteY);
    }
    fijarVista(centro, centro.clone().addScaledVector(dir, d * Math.max(1, margen)));
  }
  ctx.encuadrar = (caja, direccion = direccionInicial) => { direccionHome=direccion.clone(); encuadrar(caja,direccion); };
  const caption = document.createElement('span'); caption.className = 'viewer-caption'; caption.textContent = 'BAHÍA SERENA / ESCENARIO 3D'; contenedor.appendChild(caption);
  const barra = document.createElement('div'); barra.className = 'viewer-controls'; barra.setAttribute('role','group'); barra.setAttribute('aria-label','Controles de cámara'); contenedor.appendChild(barra);
  function boton(texto, etiqueta, accion) {
    const b = document.createElement('button'); b.type='button'; b.textContent=texto; b.setAttribute('aria-label',etiqueta); b.title=etiqueta;
    b.addEventListener('click',accion); barra.appendChild(b); return b;
  }
  const girar = boton('Girar', 'Girar la cámara al arrastrar', () => modoMovimiento(false));
  const mover = boton('Mover', 'Desplazar la cámara al arrastrar', () => modoMovimiento(true));
  function modoMovimiento(activo) {
    controles.mouseButtons.LEFT = activo ? THREE.MOUSE.PAN : THREE.MOUSE.ROTATE;
    controles.touches.ONE = activo ? THREE.TOUCH.PAN : THREE.TOUCH.ROTATE;
    girar.setAttribute('aria-pressed', String(!activo));
    mover.setAttribute('aria-pressed', String(activo));
    lienzo.style.cursor = activo ? 'grab' : '';
  }
  modoMovimiento(false);

  const vista = boton('Superior', 'Vista superior', () => {
    const centro = controles.target.clone();
    const distanciaActual = camara.position.distanceTo(centro);
    const posicion = centro.clone().addScaledVector(new THREE.Vector3(.001, 1, .001).normalize(), distanciaActual);
    fijarVista(centro, posicion);
    vista.setAttribute('aria-pressed', 'true');
  });
  vista.setAttribute('aria-pressed','false');
  boton('−','Alejar',()=>{camara.position.sub(controles.target).multiplyScalar(1.2).add(controles.target); controles.update();});
  boton('+','Acercar',()=>{camara.position.sub(controles.target).multiplyScalar(.8).add(controles.target); controles.update();});
  boton('Restablecer','Restablecer cámara',()=>{encuadrar(limites,direccionHome); vista.setAttribute('aria-pressed','false');});
  const ampliar = boton('Ampliar','Ampliar visor',()=>expandir(!contenedor.classList.contains('is-expanded')));
  function expandir(valor) {
    contenedor.classList.toggle('is-expanded',valor); ampliar.textContent=valor?'Cerrar':'Ampliar'; ampliar.setAttribute('aria-label',valor?'Cerrar visor ampliado':'Ampliar visor'); ampliar.setAttribute('aria-pressed',String(valor));
    if (valor) ampliar.focus(); ajustar();
  }
  const teclado = e => {
    if(document.querySelector('dialog[open]'))return;
    if(!contenedor.classList.contains('is-expanded'))return;
    if(e.key==='Escape')expandir(false);
    if(e.key==='Tab') {
      const lista=[lienzo,...barra.querySelectorAll('button')],primero=lista[0],ultimo=lista.at(-1);
      if(e.shiftKey&&document.activeElement===primero){e.preventDefault();ultimo.focus();}
      else if(!e.shiftKey&&document.activeElement===ultimo){e.preventDefault();primero.focus();}
    }
  };
  document.addEventListener('keydown',teclado);
  controles.addEventListener('start',()=>vista.setAttribute('aria-pressed','false'));
  ctx.control = (texto,etiqueta,accion) => boton(texto,etiqueta,accion);
  function ajustar() {
    const ancho = Math.max(1,contenedor.clientWidth), alto = Math.max(1,contenedor.clientHeight);
    renderer.setSize(ancho,alto,false); camara.aspect=ancho/alto; camara.updateProjectionMatrix();
  }
  ajustar();
  encuadrar();
  const observador = new ResizeObserver(ajustar); observador.observe(contenedor);
  const tareas = [], reloj = new THREE.Clock();
  ctx.cadaCuadro = f => tareas.push(f);
  renderer.setAnimationLoop(() => {
    const dt = Math.min(reloj.getDelta(), .08);
    if (document.hidden) return;
    for (const animacion of escena.userData.animacionesAmbientales || []) animacion(dt,ctx.animando);
    for (const tarea of tareas) tarea(dt);
    controles.update(); renderer.render(escena,camara);
  });
  window.addEventListener('pagehide',()=>{ observador.disconnect(); renderer.setAnimationLoop(null); controles.dispose(); for(const liberar of escena.userData.liberarRecursos||[])liberar(); renderer.dispose(); document.removeEventListener('keydown',teclado); },{once:true});
  return ctx;
}
export function alHacerClic(ctx, objetos, accion) {
  const lienzo = ctx.renderer.domElement;
  const rayo = new THREE.Raycaster();
  const puntero = new THREE.Vector2();
  const suelo = new THREE.Plane(new THREE.Vector3(0, 1, 0), 0);
  let inicio = null;

  function apuntar(e) {
    const r = lienzo.getBoundingClientRect();
    puntero.set((e.clientX - r.left) / r.width * 2 - 1, -(e.clientY - r.top) / r.height * 2 + 1);
    rayo.setFromCamera(puntero, ctx.camara);
    return rayo.intersectObjects(objetos(), true)[0] ?? null;
  }

  const modificadorActivo = e => e.shiftKey || e.ctrlKey || e.metaKey || e.altKey;
  lienzo.addEventListener('pointerdown', e => {
    inicio = e.isPrimary && e.button === 0 && !modificadorActivo(e)
      ? { id: e.pointerId, x: e.clientX, y: e.clientY }
      : null;
  });
  lienzo.addEventListener('pointermove', e => {
    if (inicio?.id === e.pointerId && Math.hypot(e.clientX - inicio.x, e.clientY - inicio.y) > 5) inicio = null;
  });
  lienzo.addEventListener('pointercancel', () => { inicio = null; });
  lienzo.addEventListener('pointerup', e => {
    if (inicio?.id !== e.pointerId) return;
    const esClic = Math.hypot(e.clientX - inicio.x, e.clientY - inicio.y) <= 5 && !modificadorActivo(e);
    inicio = null;
    if (esClic) accion(apuntar(e));
  });
  lienzo.addEventListener('dblclick', e => {
    if (e.button !== 0 || modificadorActivo(e)) return;
    const punto = apuntar(e)?.point ?? rayo.ray.intersectPlane(suelo, new THREE.Vector3());
    if (punto && rayo.ray.origin.distanceTo(punto) < ctx.camara.far) ctx.centrar(punto);
  });
}
export function ficha(dl,pares) {
  dl.textContent='';
  for(const [t,v] of pares) {
    const dt=document.createElement('dt'); dt.textContent=t;
    const dd=document.createElement('dd'); dd.textContent=v===null||v===undefined||v===''?'—':String(v); dl.append(dt,dd);
  }
}
export async function pedirJson(url) {
  const r=await fetch(url,{credentials:'same-origin',headers:{Accept:'application/json'}});
  if(!r.ok) throw new Error('HTTP '+r.status); return r.json();
}
export function soportaWebGL() {
  try {const c=document.createElement('canvas');return !!(window.WebGLRenderingContext&&(c.getContext('webgl2')||c.getContext('webgl')));} catch {return false;}
}
export function mensaje(contenedor,texto) {
  contenedor.textContent='';const p=document.createElement('p');p.className='viewer-fallback';p.textContent=texto;contenedor.appendChild(p);
}
