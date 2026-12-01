import * as THREE from '../three/three.module.min.js';
import { materialIndustrial } from './materiales-industriales.js';

const materiales = new Map();
export function material(color, opciones = {}) {
  const clave = JSON.stringify([color, opciones]);
  if (!materiales.has(clave)) materiales.set(clave, materialIndustrial(color, opciones));
  return materiales.get(clave);
}
export function caja(grupo, x, y, z, l, h, a, color, opciones) {
  const m = new THREE.Mesh(new THREE.BoxGeometry(l, h, a), material(color, opciones));
  m.position.set(x, y, z); m.castShadow = true; m.receiveShadow = true; grupo.add(m); return m;
}
export function cilindro(grupo, x, y, z, radio, alto, color, segmentos = 18) {
  const m = new THREE.Mesh(new THREE.CylinderGeometry(radio, radio, alto, segmentos), material(color));
  m.position.set(x, y, z); m.castShadow = true; grupo.add(m); return m;
}
export function viga(grupo, desde, hasta, grosor, color) {
  const a = new THREE.Vector3(...desde), b = new THREE.Vector3(...hasta);
  const m = new THREE.Mesh(new THREE.BoxGeometry(grosor, a.distanceTo(b), grosor), material(color));
  m.position.copy(a).add(b).multiplyScalar(.5);
  m.quaternion.setFromUnitVectors(new THREE.Vector3(0, 1, 0), b.sub(a).normalize());
  m.castShadow = true; grupo.add(m); return m;
}

// Los perfiles y tubos conservan huecos y espesores propios de la estructura metálica.
function tubo(grupo, desde, hasta, radio, color) {
  const a = new THREE.Vector3(...desde), b = new THREE.Vector3(...hasta);
  const m = cilindro(grupo, 0, 0, 0, radio, a.distanceTo(b), color, 8);
  m.position.copy(a).add(b).multiplyScalar(.5);
  m.quaternion.setFromUnitVectors(new THREE.Vector3(0, 1, 0), b.sub(a).normalize());
  return m;
}
function perfilI(grupo, desde, hasta, ancho, color) {
  const a = new THREE.Vector3(...desde), b = new THREE.Vector3(...hasta);
  const largo = a.distanceTo(b), centro = a.clone().add(b).multiplyScalar(.5);
  const giro = new THREE.Quaternion().setFromUnitVectors(new THREE.Vector3(0, 1, 0), b.sub(a).normalize());
  const espesor = Math.max(.045, ancho * .12);
  for (const [l, fondo, dz] of [[espesor, ancho, 0], [ancho, espesor, (ancho - espesor) / 2], [ancho, espesor, -(ancho - espesor) / 2]]) {
    const m = caja(grupo, 0, 0, 0, l, largo, fondo, color);
    m.quaternion.copy(giro); m.position.copy(centro).add(new THREE.Vector3(0, 0, dz).applyQuaternion(giro));
  }
}
function barandilla(grupo, desde, hasta, color = 0xc8cdd0, altura = 1.05) {
  const a = new THREE.Vector3(...desde), b = new THREE.Vector3(...hasta);
  for (const h of [altura * .52, altura]) tubo(grupo, [a.x, a.y + h, a.z], [b.x, b.y + h, b.z], .025, color);
  const n = Math.max(1, Math.ceil(a.distanceTo(b) / 2.3));
  for (let i = 0; i <= n; i++) {
    const p = a.clone().lerp(b, i / n); tubo(grupo, [p.x, p.y, p.z], [p.x, p.y + altura, p.z], .033, color);
  }
}
function pasarela(grupo, x, y, z0, z1, ancho = .8) {
  caja(grupo, x, y, (z0 + z1) / 2, ancho, .12, Math.abs(z1 - z0), 0x616a70, { roughness: .86, metalness: .65 });
  for (const s of [-1, 1]) {
    caja(grupo, x + s * ancho / 2, y + .1, (z0 + z1) / 2, .04, .2, Math.abs(z1 - z0), 0x778087);
    barandilla(grupo, [x + s * ancho / 2, y + .12, z0], [x + s * ancho / 2, y + .12, z1]);
  }
}
function escalera(grupo, x, z, desde, hasta, color = 0xa5afb6) {
  for (const s of [-1, 1]) tubo(grupo, [x + s * .34, desde, z], [x + s * .34, hasta, z], .045, color);
  for (let y = desde + .25; y < hasta; y += .4) tubo(grupo, [x - .34, y, z], [x + .34, y, z], .035, color);
  if (hasta - desde > 5) {
    for (let y = desde + 2.5; y < hasta; y += 2) {
      const aro = new THREE.Mesh(new THREE.TorusGeometry(.53, .022, 5, 16), material(color));
      aro.rotation.x = Math.PI / 2; aro.position.set(x, y, z + .3); aro.castShadow = true; grupo.add(aro);
    }
    for (const [dx, dz] of [[-.53, .3], [.53, .3], [0, .83]]) tubo(grupo, [x + dx, desde + 2.5, z + dz], [x + dx, hasta, z + dz], .021, color);
  }
}
function rueda(grupo, x, y, z, radio, ancho, eje = 'x', acero = false) {
  const giro = m => { if (eje === 'x') m.rotation.z = Math.PI / 2; else m.rotation.x = Math.PI / 2; return m; };
  giro(cilindro(grupo, x, y, z, radio, ancho, acero ? 0x343b41 : 0x171c21, 20));
  for (const s of [-1, 1]) {
    const px = x + (eje === 'x' ? s * (ancho / 2 + .02) : 0), pz = z + (eje === 'z' ? s * (ancho / 2 + .02) : 0);
    giro(cilindro(grupo, px, y, pz, radio * (acero ? .82 : .55), .05, acero ? 0x737d83 : 0x89949a, 18));
    giro(cilindro(grupo, px + (eje === 'x' ? s * .04 : 0), y, pz + (eje === 'z' ? s * .04 : 0), radio * .22, .1, 0x414c54, 12));
  }
}
function cabina(grupo, x, y, z, largo, alto, ancho) {
  const blanco = 0xd9dfe3, vidrio = 0x294852, cristal = { roughness: .16, metalness: .35, textura: false };
  caja(grupo, x, y - alto * .32, z, largo, alto * .36, ancho, blanco);
  caja(grupo, x, y + alto * .48, z, largo * 1.09, .16, ancho * 1.06, 0xaeb8bf);
  for (const s of [-1, 1]) {
    caja(grupo, x + s * (largo / 2 - .055), y + .2, z, .065, alto * .57, ancho * .93, vidrio, cristal);
    caja(grupo, x, y + .2, z + s * (ancho / 2 - .055), largo * .94, alto * .57, .065, vidrio, cristal);
    for (const t of [-1, 1]) caja(grupo, x + s * (largo / 2 - .06), y + .15, z + t * (ancho / 2 - .06), .1, alto * .74, .1, blanco);
    for (const t of [-.22, .22]) caja(grupo, x + s * largo / 2, y + .2, z + t * ancho, .09, alto * .6, .07, blanco);
  }
  caja(grupo, x, y - alto / 2, z, largo * 1.06, .14, ancho * 1.06, 0x46545e);
}
function spreaderModelo(color) {
  const g = new THREE.Group();
  for (const z of [-1.24, 1.24]) caja(g, 0, 0, z, 6.4, .32, .26, color);
  for (const x of [-3, -1.8, 1.8, 3]) caja(g, x, 0, 0, .25, .33, 2.6, color);
  caja(g, 0, .17, 0, 2.8, .35, .8, 0x424e57);
  for (const x of [-3, 3]) for (const z of [-1.2, 1.2]) {
    caja(g, x, -.29, z, .25, .3, .24, 0x2b333a);
    cilindro(g, x, .24, z, .12, .12, 0xa4afb4, 10);
  }
  for (const z of [-.6, .6]) tubo(g, [-1.8, .3, z], [1.8, .3, z], .05, 0x252d34);
  return compactar(g);
}

/** Unifica piezas inmóviles por material. Conserva los grupos de carro y carga. */
export function compactar(grupo) {
  const lotes = new Map();
  for (const m of [...grupo.children]) {
    if (!m.isMesh || m.isInstancedMesh || Array.isArray(m.material) || m.name) continue;
    m.updateMatrix();
    const geo = m.geometry.clone().applyMatrix4(m.matrix);
    if (!lotes.has(m.material)) lotes.set(m.material, []);
    lotes.get(m.material).push(geo);
    grupo.remove(m); m.geometry.dispose();
  }
  for (const [mat, geometrias] of lotes) {
    const posiciones = [], normales = [], uv = [], indices = [];
    let base = 0;
    for (const geo of geometrias) {
      posiciones.push(...geo.attributes.position.array);
      normales.push(...geo.attributes.normal.array);
      if (geo.attributes.uv) uv.push(...geo.attributes.uv.array);
      else for (let i = 0; i < geo.attributes.position.count; i++) uv.push(0, 0);
      if (geo.index) for (const i of geo.index.array) indices.push(i + base);
      else for (let i = 0; i < geo.attributes.position.count; i++) indices.push(i + base);
      base += geo.attributes.position.count; geo.dispose();
    }
    const geo = new THREE.BufferGeometry();
    geo.setAttribute('position', new THREE.Float32BufferAttribute(posiciones, 3));
    geo.setAttribute('normal', new THREE.Float32BufferAttribute(normales, 3));
    geo.setAttribute('uv', new THREE.Float32BufferAttribute(uv, 2)); geo.setIndex(indices);
    const m = new THREE.Mesh(geo, mat); m.castShadow = true; m.receiveShadow = true;
    m.userData.geometriaPropia = true; grupo.add(m);
  }
  return grupo;
}

export function rotulo(texto, ancho = 12, color = '#e9f3e7', fondo = null) {
  const canvas = document.createElement('canvas'); canvas.width = 512; canvas.height = 96;
  const c = canvas.getContext('2d');
  if (fondo) { c.fillStyle = fondo; c.fillRect(0, 0, 512, 96); }
  c.fillStyle = color; c.font = '600 47px Segoe UI, sans-serif'; c.textAlign = 'center'; c.textBaseline = 'middle'; c.fillText(texto, 256, 49, 490);
  const mapa = new THREE.CanvasTexture(canvas); mapa.colorSpace = THREE.SRGBColorSpace;
  const sprite = new THREE.Sprite(new THREE.SpriteMaterial({ map: mapa, transparent: true, depthWrite: false }));
  sprite.scale.set(ancho, ancho * 96 / 512, 1); return sprite;
}

let materialesCaja;
function texturaCaja(tipo) {
  const canvas = document.createElement('canvas'); canvas.width = 1024; canvas.height = 256;
  const c = canvas.getContext('2d'); c.fillStyle = '#dfe3e5'; c.fillRect(0, 0, 1024, 256);
  const paso = tipo === 'techo' ? 32 : 27;
  for (let x = 12; x < 1015; x += paso) {
    const relieve = c.createLinearGradient(x, 0, x + paso, 0);
    relieve.addColorStop(0, '#aab3ba'); relieve.addColorStop(.17, '#c2c9ce');
    relieve.addColorStop(.3, '#e4e7e9'); relieve.addColorStop(.72, '#e4e7e9'); relieve.addColorStop(1, '#b8c1c7');
    c.fillStyle = relieve; c.fillRect(x, 10, paso, 236);
  }
  c.strokeStyle = '#727f88'; c.lineWidth = 5; c.strokeRect(5, 5, 1014, 246);
  c.strokeStyle = '#eef0f1'; c.lineWidth = 3; c.strokeRect(10, 11, 1004, 234);
  if (tipo === 'puerta') {
    c.strokeStyle = '#59656e'; c.lineWidth = 5;
    c.beginPath(); c.moveTo(512, 7); c.lineTo(512, 249); c.stroke();
    for (const x of [190, 380, 644, 834]) {
      c.fillStyle = '#66737e'; c.fillRect(x, 18, 8, 218); c.fillStyle = '#e8ecef'; c.fillRect(x + 3, 18, 3, 218);
      for (const y of [43, 113, 196]) { c.fillStyle = '#7b8790'; c.fillRect(x - 10, y, 28, 9); }
      c.fillStyle = '#d2d8dc'; c.fillRect(x - 2, 178, 39, 7);
    }
    for (const x of [12, 986]) for (const y of [30, 112, 207]) { c.fillStyle = '#86939c'; c.fillRect(x, y, 26, 13); }
  }
  // Desgaste fino y repetible; los colores de los registros siguen aplicándose por instancia.
  let semilla = 14721;
  for (let i = 0; i < 1400; i++) {
    semilla = (semilla * 1664525 + 1013904223) >>> 0; const x = semilla % 1024;
    semilla = (semilla * 1664525 + 1013904223) >>> 0; const y = semilla % 256;
    c.fillStyle = i % 5 === 0 ? '#65747d18' : '#ffffff18'; c.fillRect(x, y, 1 + i % 4, 1);
  }
  const suciedad = c.createLinearGradient(0, 214, 0, 256);
  suciedad.addColorStop(0, '#26333d00'); suciedad.addColorStop(1, '#26333d40'); c.fillStyle = suciedad; c.fillRect(0, 214, 1024, 42);
  const textura = new THREE.CanvasTexture(canvas); textura.colorSpace = THREE.SRGBColorSpace; textura.anisotropy = 8; return textura;
}
export function materialesContenedor() {
  if (!materialesCaja) {
    const lateral = texturaCaja('lado'), techo = texturaCaja('techo'), puerta = texturaCaja('puerta');
    const crear = map => new THREE.MeshStandardMaterial({ color: 0xffffff, map, bumpMap: map, bumpScale: .065, roughness: .73, metalness: .28 });
    const lado = crear(lateral), arriba = crear(techo), extremo = crear(puerta);
    materialesCaja = [extremo, extremo, arriba, lado, lado, lado];
  }
  return materialesCaja;
}
export function contenedor(largo, alto, ancho, color = 0x5d928b) {
  const m = new THREE.Mesh(new THREE.BoxGeometry(largo, alto, ancho), materialesContenedor().map(mat => {
    const copia = mat.clone(); copia.color.setHex(color); return copia;
  }));
  m.castShadow = true; m.receiveShadow = true; return m;
}

// Auxiliares navales: piezas estructurales sin alterar el plan de contenedores.
function contornoNaval(x, largo, ancho, chaflan = .5, z = 0) {
  const a = largo / 2, b = ancho / 2, c = Math.min(chaflan, a * .35, b * .35);
  return [[x-a+c,z-b],[x+a-c,z-b],[x+a,z-b+c],[x+a,z+b-c],[x+a-c,z+b],[x-a+c,z+b],[x-a,z+b-c],[x-a,z-b+c]];
}
function volumenNaval(grupo, inferior, y0, superior, y1, color, opciones = {}) {
  const posiciones = [], uv = [];
  const agregar = (p, u, v) => { posiciones.push(...p); uv.push(u, v); };
  for (let i = 0; i < inferior.length; i++) {
    const j = (i + 1) % inferior.length;
    const a = [inferior[i][0],y0,inferior[i][1]], b = [inferior[j][0],y0,inferior[j][1]];
    const c = [superior[j][0],y1,superior[j][1]], d = [superior[i][0],y1,superior[i][1]];
    for (const [p,u,v] of [[a,0,0],[d,0,1],[b,1,0],[b,1,0],[d,0,1],[c,1,1]]) agregar(p,u,v);
  }
  for (const [contorno,y,invertir] of [[inferior,y0,true],[superior,y1,false]]) {
    const triangulos = THREE.ShapeUtils.triangulateShape(contorno.map(([x,z]) => new THREE.Vector2(x,z)), []);
    for (const t of triangulos) for (const indice of invertir ? [...t].reverse() : t) {
      const [x,z] = contorno[indice]; agregar([x,y,z],x*.12,z*.12);
    }
  }
  const geo = new THREE.BufferGeometry(); geo.setAttribute('position',new THREE.Float32BufferAttribute(posiciones,3));
  geo.setAttribute('uv',new THREE.Float32BufferAttribute(uv,2)); geo.computeVertexNormals();
  const mesh = new THREE.Mesh(geo,material(color,{side:THREE.DoubleSide,...opciones}));
  mesh.castShadow = true; mesh.receiveShadow = true; grupo.add(mesh); return mesh;
}
function ventanaNaval(grupo, x, y, z, ancho, alto, costado = 0) {
  const m = new THREE.Mesh(new THREE.PlaneGeometry(ancho,alto), material(0x294650,{roughness:.13,metalness:.42,envMapIntensity:1.3,textura:false}));
  m.position.set(x,y,z); m.rotation.y = costado; grupo.add(m);
  // Visera superior y marco ligero: el vidrio queda a ras del mamparo.
  const sobre = caja(grupo,x,y+alto/2+.045,z,ancho+.12,.065,.14,0xb8c3cb);
  sobre.rotation.y = costado;
  return m;
}
function bitaNaval(grupo,x,y,z,u) {
  caja(grupo,x,y+.1*u,z,1.85*u,.2*u,.85*u,0x45545f);
  for (const dx of [-.5,.5]) {
    cilindro(grupo,x+dx*u,y+.5*u,z,.23*u,.8*u,0x394852,16);
    cilindro(grupo,x+dx*u,y+.93*u,z,.33*u,.12*u,0x394852,16);
  }
}
function wincheNaval(grupo,x,y,z,u) {
  caja(grupo,x,y+.12*u,z,2.6*u,.24*u,1.8*u,0x4c5b64);
  for (const s of [-1,1]) caja(grupo,x,y+.7*u,z+s*.8*u,1.25*u,1.1*u,.16*u,0xa6b1b9);
  const tambor = cilindro(grupo,x,y+.82*u,z,.48*u,1.42*u,0x677780,20); tambor.rotation.x = Math.PI/2;
  for (let i=-4;i<=4;i++) {
    const vuelta = new THREE.Mesh(new THREE.TorusGeometry(.485*u,.025*u,5,20),material(0x434f57));
    vuelta.position.set(x,y+.82*u,z+i*.145*u); grupo.add(vuelta);
  }
  const motor = cilindro(grupo,x,y+.78*u,z+1.1*u,.33*u,.5*u,0x83939b,16); motor.rotation.x=Math.PI/2;
  caja(grupo,x+.85*u,y+.55*u,z, .45*u,.65*u,.9*u,0x9daab1);
}
function salvavidasNaval(grupo,x,y,z,u,largo) {
  const ancho = 2.25*u, casco = [];
  for(let i=0;i<16;i++) {
    const angulo=i/16*Math.PI*2, proa=Math.cos(angulo);
    casco.push([x+proa*largo/2,z+Math.sin(angulo)*ancho/2*(proa>.2?.84:1)]);
  }
  const escalar = (f,dx=0) => casco.map(([px,pz])=>[x+(px-x)*f+dx,z+(pz-z)*f]);
  volumenNaval(grupo,escalar(.64),y-.75*u,casco,y-.13*u,0xc8642e,{roughness:.56,metalness:.12});
  volumenNaval(grupo,casco,y-.13*u,escalar(.83,-.12*u),y+.6*u,0xe58238,{roughness:.5,metalness:.1});
  volumenNaval(grupo,escalar(.83,-.12*u),y+.6*u,escalar(.58,-.24*u),y+1.12*u,0xdb7736,{roughness:.5,metalness:.1});
  for(let i=0;i<casco.length;i++) tubo(grupo,[casco[i][0],y-.13*u,casco[i][1]],[casco[(i+1)%casco.length][0],y-.13*u,casco[(i+1)%casco.length][1]],.045*u,0x35434d);
  const s=Math.sign(z);
  for(const dx of [-.9,0,.9]) ventanaNaval(grupo,x+dx*u,y+.65*u,z+s*ancho*.355,.55*u,.38*u,s<0?Math.PI:0);
  // Pescantes con cuello curvado, apoyados sobre la cubierta del costado.
  for(const dx of [-largo*.31,largo*.31]) {
    const curva = new THREE.CatmullRomCurve3([
      new THREE.Vector3(x+dx,y-2.8*u,z-s*1.8*u),new THREE.Vector3(x+dx,y+1.3*u,z-s*1.8*u),
      new THREE.Vector3(x+dx,y+1.8*u,z-s*.9*u),new THREE.Vector3(x+dx,y+1.7*u,z)
    ]);
    const pescante=new THREE.Mesh(new THREE.TubeGeometry(curva,16,.085*u,8,false),material(0xc2cbd1)); pescante.castShadow=true;grupo.add(pescante);
    tubo(grupo,[x+dx,y+1.7*u,z],[x+dx,y+1.05*u,z],.019*u,0x485963);
    caja(grupo,x+dx,y-2.7*u,z-s*1.8*u,.65*u,.2*u,.65*u,0x6f7e87);
  }
}
function anclaNaval(grupo,x,y,z,u) {
  const forma=new THREE.Shape();
  const puntos=[[0,1.15],[.13,1.15],[.13,-.16],[.5,-.42],[.77,-.13],[.72,-.65],[.12,-.91],[-.12,-.91],[-.72,-.65],[-.77,-.13],[-.5,-.42],[-.13,-.16],[-.13,1.15]];
  puntos.forEach(([px,py],i)=>i?forma.lineTo(px*u,py*u):forma.moveTo(px*u,py*u));forma.closePath();
  const geo=new THREE.ExtrudeGeometry(forma,{depth:.17*u,bevelEnabled:true,bevelSegments:1,steps:1,bevelSize:.025*u,bevelThickness:.025*u});
  const ancla=new THREE.Mesh(geo,material(0x333f47,{metalness:.65,roughness:.75}));ancla.position.set(x,y,z);ancla.rotation.z=-.15;ancla.castShadow=true;grupo.add(ancla);
  const s=Math.sign(z), escoben=new THREE.Mesh(new THREE.TorusGeometry(.31*u,.085*u,7,20),material(0x566872,{metalness:.7}));
  escoben.position.set(x+.12*u,y+1.17*u,z+s*.05*u);escoben.scale.set(1.3,1,1);grupo.add(escoben);
}

/** Silueta naval con arrufo fuera de la cubierta operativa x±.345 de la eslora. */
export function crearBuque(eslora,manga,nombre='BAHÍA SERENA') {
  const g=new THREE.Group(), blanco=0xdce1e3, gris=0x8b9aa3, oscuro=0x3c4d59;
  const u=THREE.MathUtils.clamp(eslora/170,.65,1.2), nivel=2.55*u;
  const alturaCubierta = x => .08+.95*u*THREE.MathUtils.smoothstep(-x/eslora,.352,.475)
    +1.55*u*THREE.MathUtils.smoothstep(x/eslora,.352,.395)+.7*u*THREE.MathUtils.smoothstep(x/eslora,.395,.5);
  const curva=new THREE.CatmullRomCurve3([
    new THREE.Vector3(-.5,.34,0),new THREE.Vector3(-.492,.58,0),new THREE.Vector3(-.475,.83,0),
    new THREE.Vector3(-.442,.97,0),new THREE.Vector3(-.39,1,0),new THREE.Vector3(-.35,1,0),
    new THREE.Vector3(.35,1,0),new THREE.Vector3(.385,.93,0),new THREE.Vector3(.43,.61,0),
    new THREE.Vector3(.475,.25,0),new THREE.Vector3(.5,.008,0)
  ],false,'centripetal');
  // Las estaciones del tramo operativo son exactamente paralelas, sin overshoot de spline.
  const perfiles=curva.getPoints(96).map(p=>[p.x*eslora,Math.abs(p.x)<=.35?manga/2:Math.min(1,p.y)*manga/2]);
  const seccion=new THREE.CatmullRomCurve3([
    new THREE.Vector3(0,0,-1),new THREE.Vector3(0,-2.8,-.997),new THREE.Vector3(0,-4.7,-.977),
    new THREE.Vector3(0,-5.3,-.96),new THREE.Vector3(0,-7.6,-.81),new THREE.Vector3(0,-9.2,-.42),
    new THREE.Vector3(0,-9.4,0),new THREE.Vector3(0,-9.2,.42),new THREE.Vector3(0,-7.6,.81),
    new THREE.Vector3(0,-5.3,.96),new THREE.Vector3(0,-4.7,.977),new THREE.Vector3(0,-2.8,.997),new THREE.Vector3(0,0,1)
  ],false,'centripetal').getPoints(72);
  const puntoCasco=(x,ancho,p)=>{
    const proa=THREE.MathUtils.smoothstep(x/eslora,.35,.5),fondo=1-proa*.4;
    const y=p.y>=-5.3?p.y+(alturaCubierta(x)-.08)*THREE.MathUtils.smoothstep(p.y,-4.7,0):-5.3+(p.y+5.3)*fondo;
    return [x,y,p.z*ancho];
  };
  const posiciones=[],uv=[],indices=[[],[],[]],columnas=seccion.length;
  perfiles.forEach(([x,ancho],i)=>seccion.forEach((p,j)=>{posiciones.push(...puntoCasco(x,ancho,p));uv.push(i/96,j/72);}));
  for(let i=0;i<perfiles.length-1;i++)for(let j=0;j<columnas-1;j++) {
    const a=i*columnas+j,b=a+columnas,prof=(seccion[j].y+seccion[j+1].y)/2;
    const lote=prof>=-4.7?0:prof>=-5.3?1:2;indices[lote].push(a,b,a+1,a+1,b,b+1);
  }
  const superficie=new THREE.BufferGeometry();superficie.setAttribute('position',new THREE.Float32BufferAttribute(posiciones,3));
  superficie.setAttribute('uv',new THREE.Float32BufferAttribute(uv,2));superficie.setIndex(indices.flat());superficie.computeVertexNormals();
  for(let i=0;i<3;i++) {
    const geo=superficie.clone();geo.setIndex(indices[i]);
    const casco=new THREE.Mesh(geo,material([0x294456,0x854c40,0x754237][i],{roughness:.72,metalness:.18,side:THREE.DoubleSide,repetir:[16,2]}));
    casco.castShadow=true;casco.receiveShadow=true;g.add(casco);
  }
  superficie.dispose();
  for(const extremo of [0,perfiles.length-1]) {
    const [x,ancho]=perfiles[extremo],vertices=[];
    for(let i=0;i<seccion.length;i++) {
      const triangulo=[[x,-3.5,0],puntoCasco(x,ancho,seccion[i]),puntoCasco(x,ancho,seccion[(i+1)%seccion.length])];
      if(extremo)triangulo.reverse();for(const p of triangulo)vertices.push(...p);
    }
    const geo=new THREE.BufferGeometry();geo.setAttribute('position',new THREE.Float32BufferAttribute(vertices,3));geo.computeVertexNormals();
    g.add(new THREE.Mesh(geo,material(0x294456,{roughness:.72,metalness:.18,side:THREE.DoubleSide})));
  }
  // El bulbo y la roda quedan sumergidos a la cota del agua del visor (-5.2 m).
  const bulbo=new THREE.Mesh(new THREE.SphereGeometry(1,24,14),material(0x754237,{roughness:.69,metalness:.35}));
  bulbo.scale.set(eslora*.012,.82*u,manga*.044);bulbo.position.set(eslora*.484,-6.4,0);bulbo.castShadow=true;g.add(bulbo);
  // Cubierta con arrufo en los extremos y exactamente y=.08 en el área de estiba.
  const deck=[],deckUV=[],deckIndices=[];
  perfiles.forEach(([x,ancho],i)=>{
    const y=alturaCubierta(x),camber=Math.abs(x/eslora)>.355?.035*u:0;
    for(const [z,dy]of[[-ancho,0],[0,camber],[ancho,0]]){deck.push(x,y+dy,z);deckUV.push(x/eslora*12,z/manga*3);}
    if(i<perfiles.length-1)for(let j=0;j<2;j++){const a=i*3+j,b=a+3;deckIndices.push(a,a+1,b,a+1,b+1,b);}
  });
  const deckGeo=new THREE.BufferGeometry();deckGeo.setAttribute('position',new THREE.Float32BufferAttribute(deck,3));deckGeo.setAttribute('uv',new THREE.Float32BufferAttribute(deckUV,2));deckGeo.setIndex(deckIndices);deckGeo.computeVertexNormals();
  const cubierta=new THREE.Mesh(deckGeo,material(0x697a80,{roughness:.8,metalness:.35,side:THREE.DoubleSide}));cubierta.receiveShadow=true;g.add(cubierta);
  for(let i=0;i<perfiles.length-1;i++)for(const s of[-1,1]) {
    const [x0,z0]=perfiles[i],[x1,z1]=perfiles[i+1],y0=alturaCubierta(x0),y1=alturaCubierta(x1);
    viga(g,[x0,y0+.12,z0*s],[x1,y1+.12,z1*s],.12,gris);
    const castillo=x0>eslora*.39||x0< -eslora*.482;
    if(castillo) {
      const p=[[x0,y0,z0*s],[x1,y1,z1*s],[x0,y0+.78*u,z0*s],[x1,y1+.78*u,z1*s]],v=[...p[0],...p[2],...p[1],...p[1],...p[2],...p[3]];
      const geo=new THREE.BufferGeometry();geo.setAttribute('position',new THREE.Float32BufferAttribute(v,3));geo.computeVertexNormals();
      g.add(new THREE.Mesh(geo,material(0x243b4b,{side:THREE.DoubleSide,roughness:.68,metalness:.35})));
      tubo(g,[x0,y0+.82*u,z0*s],[x1,y1+.82*u,z1*s],.028*u,gris);
    } else {
      for(const h of[.55,1.06])tubo(g,[x0,y0+h*u,z0*s],[x1,y1+h*u,z1*s],.022*u,blanco);
      if(i%2===0)tubo(g,[x0,y0,z0*s],[x0,y0+1.06*u,z0*s],.028*u,blanco);
    }
    // Juntas de planchas suaves, sobre el costado, sin contornos de dibujo.
    if(i%2===0&&i+2<perfiles.length&&x0>-.47*eslora&&x0<.46*eslora) {
      const [x2,z2]=perfiles[i+2];
      for(const [y,f]of[[-1.7,.999],[-3.65,.991]])tubo(g,[x0,y,z0*f*s],[x2,y,z2*f*s],.009*u,0x334957);
    }
  }
  // Superestructura: cinco cubiertas retranqueadas, lejos del primer contenedor.
  const popa=alturaCubierta(-eslora*.425),centro=-eslora*.421;
  const largoBase=eslora*.108,anchoBase=manga*.67;
  volumenNaval(g,contornoNaval(centro,largoBase,anchoBase,.7*u),popa,contornoNaval(centro,largoBase,anchoBase,.7*u),popa+nivel*1.35,0xb9c4ca);
  const baseAcomodacion=popa+nivel*.7;
  for(let piso=0;piso<5;piso++) {
    const largo=eslora*(.095-piso*.0035),ancho=manga*(.58-piso*.008),cx=centro-piso*eslora*.0013,y=baseAcomodacion+piso*nivel;
    const contorno=contornoNaval(cx,largo,ancho,.65*u);
    volumenNaval(g,contorno,y,contorno,y+nivel,blanco);
    volumenNaval(g,contornoNaval(cx,largo+.45*u,ancho+.5*u,.7*u),y+nivel-.08*u,contornoNaval(cx,largo+.45*u,ancho+.5*u,.7*u),y+nivel+.04*u,gris);
    for(const s of[-1,1])for(let j=0;j<4;j++)ventanaNaval(g,cx+(j-1.5)*largo*.19,y+nivel*.6,s*(ancho/2+.025),.85*u,.86*u,s<0?Math.PI:0);
    if(piso>0&&piso<4)for(const z of[-ancho*.25,0,ancho*.25])ventanaNaval(g,cx+largo/2+.025,y+nivel*.6,z,.85*u,.86*u,Math.PI/2);
  }
  const techoAcomodacion=baseAcomodacion+nivel*5,pisoPuente=techoAcomodacion+.12*u,centroPuente=-eslora*.414;
  const largoPuente=eslora*.077,anchoPuente=manga*.71;
  const inferior=contornoNaval(centroPuente,largoPuente,anchoPuente,.85*u),superior=contornoNaval(centroPuente+.22*u,largoPuente+.38*u,anchoPuente+.3*u,.9*u);
  // Ventanas del puente inclinadas hacia fuera y divididas por montantes reales.
  volumenNaval(g,inferior,pisoPuente,contornoNaval(centroPuente,largoPuente,anchoPuente,.85*u),pisoPuente+.8*u,blanco);
  volumenNaval(g,inferior,pisoPuente+.8*u,superior,pisoPuente+2.35*u,0x294650,{roughness:.15,metalness:.38,textura:false,envMapIntensity:1.4});
  volumenNaval(g,contornoNaval(centroPuente+.22*u,largoPuente+.8*u,anchoPuente+.9*u,1*u),pisoPuente+2.35*u,contornoNaval(centroPuente+.22*u,largoPuente+.8*u,anchoPuente+.9*u,1*u),pisoPuente+2.55*u,gris);
  const frente=centroPuente+largoPuente/2;
  for(let z=-anchoPuente*.4;z<=anchoPuente*.42;z+=1.45*u)tubo(g,[frente+.025,pisoPuente+.8*u,z],[frente+.41*u,pisoPuente+2.35*u,z],.043*u,blanco);
  for(const s of[-1,1])for(let j=-3;j<=3;j++)tubo(g,[centroPuente+j*largoPuente*.125,pisoPuente+.8*u,s*anchoPuente/2],[centroPuente+j*largoPuente*.125+.22*u,pisoPuente+2.35*u,s*(anchoPuente/2+.15*u)],.042*u,blanco);
  // Alas del puente: plataformas abiertas, consolas y barandillas.
  for(const s of[-1,1]) {
    const z=s*manga*.405,largoAla=eslora*.062,anchoAla=manga*.17;
    volumenNaval(g,contornoNaval(centroPuente,largoAla,anchoAla,.35*u,z),pisoPuente-.15*u,contornoNaval(centroPuente,largoAla,anchoAla,.35*u,z),pisoPuente+.03*u,gris);
    barandilla(g,[centroPuente-largoAla/2,pisoPuente+.04*u,s*manga*.49],[centroPuente+largoAla/2,pisoPuente+.04*u,s*manga*.49],blanco,1.03*u);
    for(const dx of[-largoAla/2,largoAla/2])barandilla(g,[centroPuente+dx,pisoPuente+.04*u,s*anchoPuente/2],[centroPuente+dx,pisoPuente+.04*u,s*manga*.49],blanco,1.03*u);
    caja(g,centroPuente+largoAla*.22,pisoPuente+.55*u,s*manga*.43,.65*u,1*u,.65*u,0xa5b3bc);
    caja(g,centroPuente+largoAla*.22,pisoPuente+1.08*u,s*manga*.43,.7*u,.1*u,.7*u,0x334c5b);
    for(const dx of[-largoAla*.3,largoAla*.3])viga(g,[centroPuente+dx,pisoPuente-.2*u,s*manga*.47],[centroPuente+dx,pisoPuente-1.8*u,s*manga*.29],.12*u,gris);
    const lampara=cilindro(g,centroPuente+largoAla*.37,pisoPuente+1.18*u,s*manga*.47,.09*u,.18*u,s>0?0x296a58:0x8c3c38,12);
    lampara.material=material(s>0?0x296a58:0x8c3c38,{roughness:.22,textura:false});
  }
  // Bajada exterior de toldilla y puertas estancas.
  for(const s of[-1,1]) {
    const z=s*(anchoBase/2+.3*u),x=centro-eslora*.035;
    escalera(g,x,z,popa+.2*u,baseAcomodacion+nivel*3);
    caja(g,centro+eslora*.041,popa+1.2*u,s*(anchoBase/2+.025),.8*u,1.8*u,.06*u,0x8f9fa9);
    for(let j=0;j<3;j++) {
      const aro=new THREE.Mesh(new THREE.TorusGeometry(.28*u,.055*u,7,16),material(0xb9c5cd));aro.position.set(centro+eslora*.025-j*1.3*u,popa+2*u,s*(anchoBase/2+.04));g.add(aro);
      const ojo=new THREE.Mesh(new THREE.CircleGeometry(.25*u,16),material(0x284653,{roughness:.15,textura:false}));ojo.position.copy(aro.position);ojo.position.z+=s*.01;ojo.rotation.y=s<0?Math.PI:0;g.add(ojo);
    }
  }
  // Chimenea perfilada hacia popa, zona caliente y escapes independientes.
  const xf=-eslora*.46,zf=-manga*.08,yf=baseAcomodacion+nivel*4.5,altoChimenea=6.3*u;
  const chimenea0=contornoNaval(xf,eslora*.032,manga*.18,.7*u,zf),chimenea1=contornoNaval(xf-.3*u,eslora*.026,manga*.145,.6*u,zf);
  volumenNaval(g,chimenea0,yf,chimenea1,yf+altoChimenea,0xb6c0c7);
  volumenNaval(g,chimenea1,yf+altoChimenea-1.6*u,chimenea1,yf+altoChimenea+.18*u,0x303d47,{roughness:.8,metalness:.45});
  for(const dz of[-.65,.65]) {
    cilindro(g,xf-.35*u,yf+altoChimenea+.6*u,zf+dz*u,.27*u,.95*u,0x3e474e,16);
    const labio=new THREE.Mesh(new THREE.TorusGeometry(.27*u,.035*u,6,16),material(0x77848d));labio.rotation.x=Math.PI/2;labio.position.set(xf-.35*u,yf+altoChimenea+1.08*u,zf+dz*u);g.add(labio);
  }
  for(const s of[-1,1])for(let y=yf+.7*u;y<yf+2.8*u;y+=.35*u)caja(g,xf,y,zf+s*manga*.092,eslora*.019,.09*u,.06*u,0x5c6e79);
  // Mástil, radar de barras, domos y antenas sobre el techo del puente.
  const techoPuente=pisoPuente+2.55*u,xm=centroPuente-.5*u;
  const mastil=new THREE.Mesh(new THREE.CylinderGeometry(.075*u,.2*u,8.1*u,12),material(0xbfc9cf));mastil.position.set(xm,techoPuente+4.05*u,0);mastil.castShadow=true;g.add(mastil);
  for(const z of[-1,1])viga(g,[xm-1.05*u,techoPuente,z*u],[xm,techoPuente+3.2*u,0],.075*u,gris);
  for(const [h,l]of[[3.3,3.8],[5.7,2.5]]) {
    tubo(g,[xm,techoPuente+h*u,-1.5*u],[xm,techoPuente+h*u,1.5*u],.05*u,gris);
    cilindro(g,xm,techoPuente+(h+.25)*u,0,.18*u,.5*u,blanco,12);
    caja(g,xm,techoPuente+(h+.58)*u,0,.22*u,.18*u,l*u,blanco);
  }
  for(const s of[-1,1]) {
    const zd=s*manga*.22;
    cilindro(g,centroPuente-.7*u,techoPuente+.24*u,zd,.47*u,.48*u,0xabb9c2,16);
    const domo=new THREE.Mesh(new THREE.SphereGeometry(.47*u,16,10,0,Math.PI*2,0,Math.PI/2),material(0xe6eaed,{roughness:.4}));domo.position.set(centroPuente-.7*u,techoPuente+.48*u,zd);g.add(domo);
    tubo(g,[centroPuente+1.5*u,techoPuente,s*2.2*u],[centroPuente+1.5*u,techoPuente+3.5*u,s*2.2*u],.018*u,blanco);
  }
  // Botes cerrados y balsas pertenecen al equipamiento fijo, no a la carga.
  for(const s of[-1,1]) {
    salvavidasNaval(g,-eslora*.438,popa+6.4*u,s*manga*.408,u,Math.min(7.2*u,eslora*.045));
    for(let j=0;j<3;j++) {
      const y=popa+nivel*1.35,z=s*(manga*.19+j*.95*u);
      const balsa=cilindro(g,-eslora*.472,y+.43*u,z,.3*u,.75*u,0xcfd8de,16);balsa.rotation.z=Math.PI/2;
      caja(g,-eslora*.472,y+.07*u,z,.65*u,.12*u,.65*u,gris);
    }
  }
  // Amarre de proa y popa sobre sus cubiertas elevadas.
  const anchoEn = x => {let i=1;while(i<perfiles.length&&perfiles[i][0]<x)i++;const a=perfiles[Math.max(0,i-1)],b=perfiles[Math.min(i,perfiles.length-1)];return THREE.MathUtils.lerp(a[1],b[1],b[0]===a[0]?0:(x-a[0])/(b[0]-a[0]));};
  for(const [px,fraccion]of[[-eslora*.489,.59],[eslora*.413,.75]])for(const s of[-1,1]) {
    const ancho=anchoEn(px),y=alturaCubierta(px);bitaNaval(g,px,y,s*ancho*fraccion,u);
    const abertura=new THREE.Mesh(new THREE.TorusGeometry(.34*u,.09*u,7,22),material(0x71838e,{metalness:.6}));
    abertura.position.set(px,y+.38*u,s*(ancho-.07*u));abertura.scale.set(1.7,.72,1);g.add(abertura);
  }
  for(const s of[-1,1]) {
    const px=eslora*.407,y=alturaCubierta(px);wincheNaval(g,px,y+.05*u,s*manga*.175,u);
    wincheNaval(g,-eslora*.484,alturaCubierta(-eslora*.484),s*manga*.115,u*.78);
    const xa=eslora*.455,za=s*(anchoEn(xa)+.08*u),ya=alturaCubierta(xa)-1.5*u;
    anclaNaval(g,xa,ya,za,u);
    tubo(g,[px+.5*u,y+.8*u,s*manga*.175],[xa-.5*u,alturaCubierta(xa)+.15*u,s*(anchoEn(xa)-.3*u)],.045*u,0x354651);
  }
  const xp=eslora*.443,yp=alturaCubierta(xp);
  tubo(g,[xp,yp,0],[xp,yp+6.7*u,0],.075*u,gris);tubo(g,[xp,yp+5.1*u,-1.3*u],[xp,yp+5.1*u,1.3*u],.035*u,blanco);
  for(const z of[-.45,.45])tubo(g,[xp-1.2*u,yp,z*u],[xp,yp+3.4*u,0],.035*u,gris);
  // Identificación pintada en ambos costados, tomada del nombre del registro.
  const texto=rotulo(nombre.toUpperCase(),1,'#e3e9ed');
  const marcaMaterial=new THREE.MeshBasicMaterial({map:texto.material.map,transparent:true,depthWrite:false,side:THREE.DoubleSide,toneMapped:false});texto.material.dispose();
  for(const s of[-1,1]) {
    const marca=new THREE.Mesh(new THREE.PlaneGeometry(Math.min(eslora*.14,nombre.length*.85+2),1.05*u),marcaMaterial);
    marca.position.set(-eslora*.22,-1.65,s*(manga/2+.035));if(s<0)marca.rotation.y=Math.PI;marca.name='nombre-buque';g.add(marca);
  }
  return compactar(g);
}
function placaMaquina(grupo, codigo, ancho, posicion, giro = 0) {
  const texto = rotulo(codigo, 1, '#edf1f4', '#1c2b36');
  const mat = new THREE.MeshStandardMaterial({ map: texto.material.map, roughness: .65, metalness: .25 });
  texto.material.dispose();
  const placa = new THREE.Mesh(new THREE.PlaneGeometry(ancho, ancho * 96 / 512), mat);
  placa.position.set(...posicion); placa.rotation.y = giro;
  placa.name = 'placa-maquina'; placa.userData.geometriaPropia = true;
  // El rótulo es una placa física pequeña; usa el código registrado.
  grupo.add(placa);
}
export function crearMaquina(m, color) {
  const g = new THREE.Group(), oscuro = 0x303e48, claro = 0xdce2e6, herrajes = 0x7a8790;
  if (m.tipo === 'STS') {
    // Cuatro bogies con ruedas ferroviarias, ejes y vigas de reparto.
    for (const x of [-6, 6]) {
      perfilI(g, [x, 1.9, -8], [x, 1.9, 8], .72, color);
      for (const z of [-6, 6]) {
        caja(g, x, 1.1, z, 2.25, .85, 5.4, color);
        caja(g, x, 1.65, z, 1.2, .34, 3.6, oscuro);
        for (const dz of [-1.8, -.6, .6, 1.8]) {
          for (const sx of [-.7, .7]) rueda(g, x + sx, .56, z + dz, .56, .23, 'x', true);
          const eje = cilindro(g, x, .56, z + dz, .14, 1.65, herrajes, 10); eje.rotation.z = Math.PI / 2;
        }
        perfilI(g, [x, 2, z], [x * .7, 32, z * .7], .94, color);
        caja(g, x, 2.4, z, 1.4, .22, 1.5, color);
        for (const sx of [-.52, .52]) for (const sz of [-.55, .55]) cilindro(g, x + sx, 2.57, z + sz, .075, .12, herrajes, 8);
      }
    }
    for (const z of [-5, 5]) {
      perfilI(g, [-5.15, 14.5, z], [5.15, 14.5, z], 1.05, color);
      viga(g, [-5.2, 14.7, z], [4.2, 30.8, z * .84], .36, color);
      viga(g, [5.2, 14.7, z], [-4.2, 30.8, z * .84], .36, color);
      for (const x of [-4.5, 4.5]) caja(g, x, 15.3, z, 1.1, 1.3, .1, color);
      placaMaquina(g, m.codigo, 3.8, [0, 14.55, z + Math.sign(z) * .55], z < 0 ? Math.PI : 0);
    }
    // Pluma reticulada, carriles del carro y tirantes de suspensión.
    for (const x of [-4, 4]) {
      perfilI(g, [x, 33, 17], [x, 33, -48], .7, color);
      viga(g, [x, 36.1, 17], [x, 36.1, -48], .4, color);
      caja(g, x, 33.42, -15.5, .12, .16, 65, herrajes);
      for (let z = -48; z < 17; z += 5) {
        viga(g, [x, 33.3, z], [x, 36.1, z + 5], .18, color);
        viga(g, [x, 36.1, z], [x, 33.3, z + 5], .18, color);
        viga(g, [x, 33.4, z], [x, 36.1, z], .16, color);
      }
      perfilI(g, [x, 34, -4], [x, 47, -4], .57, color);
      for (const fin of [-45, -28, 15]) {
        tubo(g, [x, 46.6, -4], [x, 36.2, fin], .045, 0x65727b);
        tubo(g, [x + .15, 46.6, -4], [x + .15, 36.2, fin], .045, 0x65727b);
      }
      pasarela(g, x + Math.sign(x) * .78, 33, -47, 16, .72);
    }
    for (let z = -46; z <= 16; z += 6.2) {
      viga(g, [-4, 33, z], [4, 33, z], .26, color);
      if (z > -4) viga(g, [-4, 33, z], [4, 33, z + 6], .18, color);
    }
    viga(g, [-4, 46.7, -4], [4, 46.7, -4], .3, color);
    viga(g, [-4, 36, -4], [4, 46.7, -4], .23, color);
    viga(g, [4, 36, -4], [-4, 46.7, -4], .23, color);
    // Sala de motores, ventilación, cubierta transitable y acceso protegido.
    caja(g, 0, 32.45, 6.8, 7.5, 2.9, 7.6, claro);
    caja(g, 0, 34, 6.8, 7.9, .22, 8, herrajes);
    for (const x of [-3.8, 3.8]) for (let z = 3.8; z < 10; z += .48) caja(g, x, 32.4, z, .07, 1.5, .2, oscuro);
    for (const z of [2.75, 10.85]) barandilla(g, [-3.9, 34.15, z], [3.9, 34.15, z]);
    for (const x of [-3.9, 3.9]) barandilla(g, [x, 34.15, 2.75], [x, 34.15, 10.85]);
    escalera(g, 5.35, 5.1, 2, 32.7);
    pasarela(g, 5.1, 14.6, -5, 6.3, .9);
    cabina(g, 5.55, 27, -.4, 2.4, 2.6, 3.6);
    perfilI(g, [4.2, 30.5, -.4], [5.55, 28.3, -.4], .25, oscuro);
    caja(g, 5.55, 25.55, -.4, 2.8, .18, 4.1, oscuro);
    // Los cuatro cables y el spreader conservan las referencias del izado existente.
    const carro = new THREE.Group(); carro.name = 'carro'; carro.position.set(0, 33, -22);
    caja(carro, 0, .15, 0, 7.2, .55, 4.4, oscuro);
    for (const x of [-3.85, 3.85]) for (const z of [-1.6, 1.6]) rueda(carro, x, .45, z, .34, .28, 'x', true);
    for (const x of [-1.8, 1.8]) {
      const tambor = cilindro(carro, x, .85, 0, .46, 2.8, herrajes, 16); tambor.rotation.x = Math.PI / 2;
      caja(carro, x, 1.3, 0, 1.2, .17, 3.3, color);
    }
    const cables = new THREE.Group(); cables.name = 'cables';
    for (const x of [-2.4, 2.4]) for (const z of [-1.05, 1.05]) tubo(cables, [x, 0, z], [x, -11, z], .027, 0x424b52);
    compactar(cables); carro.add(cables);
    const spreader = spreaderModelo(color); spreader.name = 'spreader'; spreader.position.y = -11; carro.add(spreader);
    compactar(carro); g.add(carro);
  } else if (m.tipo === 'RTG') {
    for (const x of [-11, 11]) {
      caja(g, x, 1.65, 0, 1.85, 1.2, 9.2, color);
      for (const z of [-3.2, 3.2]) {
        for (const dz of [-.61, .61]) rueda(g, x, .86, z + dz, .86, 1.25, 'x');
        caja(g, x, 2.4, z, 1.45, .35, 2.1, oscuro);
        perfilI(g, [x, 2.5, z], [x * .91, 15.5, z * .8], .74, color);
      }
      for (const s of [-1, 1]) viga(g, [x, 3.8, s * 3.2], [x * .91, 14.2, -s * 2.6], .22, color);
      caja(g, x, 1.75, 0, 2.1, .42, 2.4, 0xaeb9c0);
    }
    for (const z of [-2.7, 2.7]) {
      caja(g, 0, 16.1, z, 22.2, 1.5, .7, color);
      caja(g, 0, 16.95, z, 22.5, .14, 1.04, 0x9aa6ae);
      for (const x of [-8, -4, 0, 4, 8]) caja(g, x, 16.1, z + Math.sign(z) * .37, .12, 1.5, .12, color);
      barandilla(g, [-11, 17.03, z + Math.sign(z) * .48], [11, 17.03, z + Math.sign(z) * .48]);
      placaMaquina(g, m.codigo, 4.2, [0, 16.1, z + Math.sign(z) * .39], z < 0 ? Math.PI : 0);
    }
    for (const x of [-10, 10]) viga(g, [x, 16, -2.7], [x, 16, 2.7], .45, color);
    caja(g, -3, 17.25, 0, 4.2, .7, 4.9, oscuro);
    for (const x of [-4.1, -1.9]) { const tambor = cilindro(g, x, 17.9, 0, .38, 3.5, herrajes); tambor.rotation.x = Math.PI / 2; }
    for (const x of [-5.4, -.6]) for (const z of [-1.05, 1.05]) tubo(g, [x, 16.7, z], [x, 10, z], .025, oscuro);
    const spreader = spreaderModelo(0xe3b432); spreader.position.set(-3, 10, 0); g.add(spreader);
    cabina(g, 10.7, 14, 0, 2.1, 2.5, 2.9);
    caja(g, 10.7, 12.65, 0, 2.5, .16, 3.35, oscuro);
    perfilI(g, [10, 15.9, 0], [10.7, 15.2, 0], .23, oscuro);
    escalera(g, -11.75, -2.4, 2.7, 17.2);
    caja(g, -11.1, 3.4, 0, 1.7, 1.6, 2.7, claro);
    for (let z = -.9; z <= .9; z += .3) caja(g, -12, 3.45, z, .05, 1, .1, oscuro);
  } else {
    // Chasis bajo, suspensión y ruedas con llanta separada.
    caja(g, 0, 1.1, 0, 7.6, .65, 2.8, oscuro);
    for (const x of [-2.4, 2.4]) {
      const eje = cilindro(g, x, .7, 0, .14, 3.4, herrajes, 10); eje.rotation.x = Math.PI / 2;
      for (const z of [-1.6, 1.6]) {
        rueda(g, x, .7, z, .7, .48, 'z');
        caja(g, x, 1.25, z, 1.75, .23, .62, color);
        viga(g, [x - .45, 1.1, z * .65], [x, .7, z], .12, herrajes);
      }
    }
    caja(g, 0, 1.65, 0, 7.4, .38, 2.9, color);
    caja(g, 0, 1.92, 0, 6.5, .16, 2.65, 0x687680, { roughness: .86, metalness: .6 });
    for (const x of [-3, 3]) for (const z of [-1.15, 1.15]) {
      caja(g, x, 2.05, z, .45, .22, .4, 0xb7c0c6);
      caja(g, x, 2.2, z, .11, .12, .11, 0x303b43);
    }
    for (const x of [-3.78, 3.78]) {
      caja(g, x, 1.1, 0, .22, .35, 2.7, 0x4b5963);
      for (const z of [-1, 1]) caja(g, x + Math.sign(x) * .025, 1.55, z, .08, .18, .36, 0xe9edef, { emissive: 0xaebbc1, emissiveIntensity: .2, textura: false });
      placaMaquina(g, m.codigo, 1.35, [x + Math.sign(x) * .13, 1.6, 0], x > 0 ? Math.PI / 2 : -Math.PI / 2);
    }
    for (const z of [-1.47, 1.47]) {
      caja(g, 0, 1.45, z, 2.9, .5, .08, 0xc2cbd1);
      for (let x = -1.1; x < 1.2; x += .24) caja(g, x, 1.43, z * 1.005, .055, .32, .055, oscuro);
    }
    cilindro(g, 2.8, 2.22, 0, .11, .45, 0xce861b, 14);
    const sensor = cilindro(g, -3.25, 2.1, 0, .18, .28, 0x263d49, 16); sensor.material = material(0x263d49, { roughness: .25, textura: false });
    const carga = contenedor(6.06, 2.59, 2.44, 0x8b9ca5); carga.name = 'carga'; carga.position.y = 3.4; carga.visible = false; g.add(carga);
  }
  compactar(g);
  g.position.set(m.posicion.x, 0, m.posicion.z); g.userData.maquina = m;
  g.traverse(p => { p.userData.maquina = m; }); return g;
}
