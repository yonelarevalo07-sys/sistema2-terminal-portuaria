// Coordenadas operativas comunes en metros. El entorno no añade registros de operación.
import { caja, cilindro, viga, compactar, material } from './modelos3d.js';
import { materialSuperficie } from './materiales-industriales.js';
import { crearAgua } from './agua-marina.js';
export const CONT={largo:6.06,ancho:2.44,alto:2.59};
export const PASO={columna:6.6,fila:2.8,altura:2.59};
export const BLOQUES='ABCDEFGH'.split('');
export const MUELLE_Z=-40;
export function origenBloque(bloque) {
  const i=BLOQUES.indexOf(bloque);if(i<0)return null;
  return {x:-160+(i%4)*80,z:Math.floor(i/4)*70};
}
export function posicionPatio(bloque,fila,columna,altura) {
  const o=origenBloque(bloque);if(!o)return null;
  return {x:o.x+(columna-.5)*PASO.columna,y:(altura-.5)*PASO.altura,z:o.z+(fila-.5)*PASO.fila};
}
export function agua(THREE,escena,largo=12000,ancho=6000,z=-3050,opciones={}) {
  return crearAgua(escena,largo,ancho,z,opciones);
}
export function decorado(THREE,escena) {
  const g=new THREE.Group();escena.add(g);
  const matrix=new THREE.Matrix4();
  function suelo(x,y,z,ancho,largo,tipo,color) {
    const plano=new THREE.Mesh(new THREE.PlaneGeometry(ancho,largo),materialSuperficie(tipo,{metros:[ancho,largo],polygonOffset:true,polygonOffsetFactor:-1,polygonOffsetUnits:-2,...(color?{color}:{})}));
    plano.rotation.x=-Math.PI/2;plano.position.set(x,y,z);plano.receiveShadow=true;g.add(plano);return plano;
  }
  function pintar(texto,x,z,ancho,largo) {
    const lienzo=document.createElement('canvas');lienzo.width=512;lienzo.height=128;
    const c=lienzo.getContext('2d');c.fillStyle='#d5d3bd';c.font='700 92px Arial';c.textAlign='center';c.textBaseline='middle';c.fillText(texto,256,68);
    const textura=new THREE.CanvasTexture(lienzo);textura.colorSpace=THREE.SRGBColorSpace;textura.anisotropy=4;
    const plano=new THREE.Mesh(new THREE.PlaneGeometry(ancho,largo),new THREE.MeshStandardMaterial({map:textura,transparent:true,depthWrite:false,roughness:1,polygonOffset:true,polygonOffsetFactor:-2}));
    plano.rotation.x=-Math.PI/2;plano.position.set(x,.095,z);plano.name='marca-pintada';g.add(plano);
    (escena.userData.liberarRecursos??=[]).push(()=>{textura.dispose();plano.material.dispose();plano.geometry.dispose();});
  }
  function nave(x,z,ancho,largo,alto) {
    caja(g,x,alto/2,z,ancho,alto,largo,0x9caaad,{metalness:.25,roughness:.78});
    // Cubierta a dos aguas, remates, bajantes y chapa con nervaduras.
    for(const lado of [-1,1]) {
      const techo=caja(g,x+lado*ancho/4,alto+.7,z,ancho/2+.7,.18,largo+1.5,0x60727b,{metalness:.58,roughness:.6});techo.rotation.z=-lado*.06;
      for(let dz=-largo/2;dz<largo/2;dz+=2.1)caja(g,x+lado*ancho/4,alto+.85,z+dz,ancho/2+.7,.06,.07,0x829095,{metalness:.65});
    }
    for(let dx=-ancho/2+1;dx<ancho/2;dx+=1.7)caja(g,x+dx,alto/2,z-largo/2-.035,.055,alto,.07,0x798b93,{metalness:.4});
    for(const lado of [-1,1])viga(g,[x+lado*(ancho/2-.4),.2,z-largo/2-.15],[x+lado*(ancho/2-.4),alto,z-largo/2-.15],.15,0x566c76);
    for(const dx of [-ancho*.29,0,ancho*.29]) {
      caja(g,x+dx,3.7,z-largo/2-.12,ancho*.23,7.4,.18,0x455a64,{metalness:.45});
      for(let y=1;y<7.5;y+=.55)caja(g,x+dx,y,z-largo/2-.23,ancho*.23,.035,.035,0x788b92);
      caja(g,x+dx,.35,z-largo/2-.8,ancho*.25,.7,1.3,0x646968);
      for(const s of [-1,1])cilindro(g,x+dx+s*ancho*.13,.65,z-largo/2-1.2,.14,1.3,0xe3b934,10);
    }
    caja(g,x,alto-2,z-largo/2-.09,ancho*.82,1.2,.12,0x263c49,{metalness:.65,roughness:.22});
    for(let dx=-ancho*.4;dx<ancho*.41;dx+=2)caja(g,x+dx,alto-2,z-largo/2-.18,.08,1.25,.07,0xa6b1b3);
    for(const dx of [-ancho*.25,ancho*.25]) {
      caja(g,x+dx,alto+1.1,z+largo*.15,4,1.4,3,0x748087,{metalness:.4});
      caja(g,x+dx,alto+1.85,z+largo*.15,4.3,.12,3.3,0x3b4d57);
    }
  }
  // Plataforma continua de grava y viales del recinto industrial hasta el horizonte.
  caja(g,0,-2.5,2950,12000,2,6000,0x6a6d67);
  suelo(0,-.285,2950,12000,6000,'terreno');
  suelo(0,-.16,216,1800,20,'asfalto');
  for(const x of [-235,235])suelo(x,-.15,680,16,1100,'asfalto');
  for(const x of [-340,-230,250,370]) {
    suelo(x,-.18,275,91,94,'hormigon');nave(x,285,70,48,18);
  }
  for(const x of [-620,-480,510,650])nave(x,470+(Math.abs(x)%70),90,75,22);
  // Barrera perimetral y cerca de malla, sin árboles de geometría esférica.
  for(let x=-205;x<210;x+=16)caja(g,x,.55,193,12,1.1,.75,0x9fa6a3);
  for(let x=-210;x<=210;x+=10)viga(g,[x,0,185],[x,2.8,185],.09,0x637780);
  for(const y of [.3,2.5])viga(g,[-215,y,185],[215,y,185],.07,0x819095);
  const red=document.createElement('canvas');red.width=64;red.height=64;
  const rc=red.getContext('2d');rc.strokeStyle='#9dabad';rc.lineWidth=2;rc.beginPath();rc.moveTo(0,32);rc.lineTo(32,0);rc.lineTo(64,32);rc.lineTo(32,64);rc.closePath();rc.stroke();
  const redMapa=new THREE.CanvasTexture(red);redMapa.wrapS=redMapa.wrapT=THREE.RepeatWrapping;redMapa.repeat.set(430,2.6);redMapa.anisotropy=8;
  const cerca=new THREE.Mesh(new THREE.PlaneGeometry(430,2.6),new THREE.MeshStandardMaterial({map:redMapa,alphaTest:.4,side:THREE.DoubleSide,roughness:.68,metalness:.6}));cerca.position.set(0,1.4,185);cerca.name='cerca';g.add(cerca);
  (escena.userData.liberarRecursos??=[]).push(()=>{redMapa.dispose();cerca.material.dispose();cerca.geometry.dispose();});
  // Hormigón del muelle y patios; asfalto de circulación con escala de textura métrica.
  caja(g,0,-1.05,59,430,1.5,238,0x9d9e94);
  suelo(0,-.045,59,430,238,'hormigon');
  const frente=caja(g,0,-1.4,-46,430,2.6,15,0x87918e);frente.material=materialSuperficie('hormigon',{metros:[430,15],color:0x8b918b});
  suelo(0,-.075,-46,430,15,'hormigon',0xc6c9c4);
  agua(THREE,escena);
  suelo(0,.04,-24,420,16,'asfalto');
  suelo(0,.04,63,420,12,'asfalto');
  for(const x of [-176,-87,-7,73,164])suelo(x,.05,61,9,161,'asfalto');
  const marcas=new THREE.InstancedMesh(new THREE.BoxGeometry(5,.025,.15),material(0xd9d5bc,{metalness:0,roughness:1}),110);let k=0;
  for(const z of [-24,63])for(let x=-200;x<205;x+=9)marcas.setMatrixAt(k++,matrix.makeTranslation(x,.08,z));
  marcas.count=k;g.add(marcas);
  for(const z of [-32,-16])caja(g,0,.075,z,418,.025,.15,0xd2ac39,{metalness:0});
  for(const z of [-44,-39]) {
    caja(g,0,.065,z,418,.085,.15,0x3e484b,{metalness:.75,roughness:.55});
    for(let x=-208;x<210;x+=2.2)caja(g,x,.018,z, .32,.06,.7,0x858b85);
  }
  const vertices=[];
  for(const b of BLOQUES) {
    const o=origenBloque(b),w=10*PASO.columna,h=20*PASO.fila;
    suelo(o.x+w/2,.055,o.z+h/2,w,h,'hormigon',0xc1c4bc);
    for(let fila=0;fila<=20;fila++)vertices.push(o.x,.085,o.z+fila*PASO.fila,o.x+w,.085,o.z+fila*PASO.fila);
    for(let col=0;col<=10;col++)vertices.push(o.x+col*PASO.columna,.085,o.z,o.x+col*PASO.columna,.085,o.z+h);
    pintar('BLOQUE '+b,o.x+w/2,o.z+h+3.5,15,3.7);
  }
  const rejilla=new THREE.BufferGeometry();rejilla.setAttribute('position',new THREE.Float32BufferAttribute(vertices,3));g.add(new THREE.LineSegments(rejilla,new THREE.LineBasicMaterial({color:0xccc8a7,transparent:true,opacity:.46})));
  // Juntas, drenajes y defensas de caucho: el canto del muelle tiene escala y peso.
  for(let x=-210;x<215;x+=10)caja(g,x,-.08,-53.5,.035,2.4,.025,0x505c5d);
  for(let x=-195;x<=195;x+=26) {
    caja(g,x,-.85,-53.7,2.3,2.7,.5,0x26353b,{metalness:.18});
    for(const dx of [-.68,0,.68]) {const f=cilindro(g,x+dx,-.8,-54.2,.32,2.7,0x17242b,12);f.material=material(0x17242b,{metalness:0,roughness:.92});}
    cilindro(g,x,.18,-39,.85,.3,0x5b6464,12);
    cilindro(g,x,.65,-39,.28,.7,0xcfae36,12);
    caja(g,x,.92,-39,1.05,.22,.4,0xb19a34);
  }
  for(const z of [-34.3,143.3]) {
    caja(g,0,.07,z,420,.03,.4,0x353f41);
    const drenajes=new THREE.InstancedMesh(new THREE.BoxGeometry(.05,.025,.4),material(0x7e8886,{metalness:.75}),1050);
    for(let i=0;i<1050;i++)drenajes.setMatrixAt(i,matrix.makeTranslation(-210+i*.4,.092,z));g.add(drenajes);
  }
  for(const x of [-177,-87,73,164])for(const z of [-7,136]) {
    cilindro(g,x,.35,z,.7,.7,0x858d88,10);
    cilindro(g,x,10.5,z,.17,21,0x8c9da3,10);
    caja(g,x,21,z,7,.16,.45,0x556b77,{metalness:.6});
    for(const dx of [-2.5,-.8,.8,2.5]) {
      const lampara=caja(g,x+dx,20.8,z,.9,.25,.65,0x283e4b,{metalness:.5});lampara.rotation.x=-.15;
      caja(g,x+dx,20.65,z,.75,.04,.5,0xdde2d9,{emissive:0xcbd3d1,emissiveIntensity:.15,metalness:.1});
    }
  }
  for(const x of [-140,-55,55,135])nave(x,162,45,21,11);
  pintar('BAHÍA SERENA',0,144,23,4.2);
  compactar(g);return g;
}
