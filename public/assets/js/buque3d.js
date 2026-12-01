// M01: representación del plan guardado. La geometría y los límites vienen de su referencia.
import { THREE, crearEscena, alHacerClic, ficha, pedirJson, soportaWebGL, mensaje } from './visor3d.js?v=20261123-camara';
import { crearBuque, materialesContenedor, rotulo } from './modelos3d.js';
import { crearCubiertaCarga } from './cubierta-buque.js';
import { agua } from './puerto3d.js';
const COLORES=[[10,0x91bda3],[20,0x4e9e89],[28,0xd7a44d],[Infinity,0xb86745]];
const colorPeso=t=>COLORES.find(([max])=>t<max)[1];
const ALTO_NIVEL=2.6;
function barrasBahia() {
  for(const i of document.querySelectorAll('.bay-bar i[data-p]')) i.style.width=Math.max(0,Math.min(100,Number(i.dataset.p)))+'%';
}
function indicador(cg,max,semiancho) {
  const g=document.getElementById('cg-gauge');if(!g)return;
  const escala=Math.max(semiancho,Math.abs(cg),max)||1,pos=v=>50+v/escala*50;
  g.querySelector('.cg-marker').style.left=pos(cg)+'%';
  const limite=g.querySelector('.cg-limit');limite.style.left=pos(-max)+'%';limite.style.width=pos(max)-pos(-max)+'%';
  g.classList.toggle('is-alert',Math.abs(cg)>max+1e-9);
}
async function iniciar() {
  barrasBahia();
  const medidor=document.getElementById('cg-gauge');
  if(medidor) indicador(Number(medidor.dataset.cg),Number(medidor.dataset.max),Number(medidor.dataset.semiancho));
  const cont=document.getElementById('buque-3d');if(!cont)return;
  if(!soportaWebGL()) {mensaje(cont,'Este navegador no admite WebGL. Use la tabla de celdas de esta página.');return;}
  let datos;
  try{datos=await pedirJson(cont.dataset.api);}catch{mensaje(cont,'No se pudo cargar el plan para la vista 3D.');return;}
  const {bahias,filas,niveles,ancho_fila_m:ancho}=datos.dimensiones;
  const eslora=Math.max(datos.buque.eslora_m||bahias*13,bahias*6),manga=filas*ancho+4;
  const largoBahia=eslora*.69/bahias;
  const ctx=crearEscena(cont,{distancia:eslora*1.3,margen:1});
  const buque=crearBuque(eslora,manga,datos.buque.nombre||'BAHÍA SERENA');ctx.escena.add(buque);
  const mar=agua(THREE,ctx.escena,Math.max(12000,eslora*30),Math.max(12000,eslora*30),0,{costa:false,buque:[eslora,manga]});mar.position.y=-5.2;
  const xBahia=b=>-eslora*.345+largoBahia*(b-.5);
  const zFila=f=>(f-(filas+1)/2)*ancho;
  const yNivel=n=>.2+ALTO_NIVEL*(n-.5);
  const matriz=new THREE.Matrix4();
  // Cada ranura y contenedor mantiene su bahía, fila y nivel del plan.
  ctx.escena.add(crearCubiertaCarga(eslora,filas,ancho,bahias));
  const tecnico=new THREE.Group(),rejilla=[];ctx.escena.add(tecnico);
  for(let b=1;b<=bahias;b++) {
    for(let f=1;f<=filas;f++) {
      const x=xBahia(b),z=zFila(f),a=largoBahia*.465,l=ancho*.465;
      for(const dz of [-l,l])rejilla.push(x-a,.245,z+dz,x+a,.245,z+dz);
      for(const dx of [-a,a])rejilla.push(x+dx,.245,z-l,x+dx,.245,z+l);
    }
    const label=rotulo('B'+String(b).padStart(2,'0'),largoBahia*.6,'#d3dce0');label.position.set(xBahia(b),1.1,manga/2+.6);tecnico.add(label);
  }
  const lineas=new THREE.BufferGeometry();lineas.setAttribute('position',new THREE.Float32BufferAttribute(rejilla,3));
  tecnico.add(new THREE.LineSegments(lineas,new THREE.LineBasicMaterial({color:0xdce3d0,transparent:true,opacity:.7})));
  const celdas=datos.celdas;
  const cajas=new THREE.InstancedMesh(new THREE.BoxGeometry(largoBahia*.9,ALTO_NIVEL*.95,ancho*.91),materialesContenedor(),Math.max(celdas.length,1));
  cajas.count=celdas.length;cajas.castShadow=true;cajas.receiveShadow=true;
  const color=new THREE.Color();
  celdas.forEach((c,i)=>{matriz.makeTranslation(xBahia(c.bahia),yNivel(c.nivel),zFila(c.fila));cajas.setMatrixAt(i,matriz);cajas.setColorAt(i,color.setHex(colorPeso(c.peso_t)));});
  if(cajas.instanceColor)cajas.instanceColor.needsUpdate=true;
  ctx.escena.add(cajas);
  const est=datos.estabilidad;
  const alto=Math.max(7,...celdas.map(c=>c.nivel*ALTO_NIVEL+3));
  const eje=new THREE.Mesh(new THREE.BoxGeometry(eslora*.72,.05,.12),new THREE.MeshBasicMaterial({color:0xe8f0d4}));eje.position.y=.27;tecnico.add(eje);
  const limite=new THREE.Mesh(new THREE.BoxGeometry(eslora*.72,.035,est.desvio_max_m*2),new THREE.MeshBasicMaterial({color:0x55936e,transparent:true,opacity:.22,depthWrite:false}));limite.position.y=.28;tecnico.add(limite);
  const cg=new THREE.Mesh(new THREE.CylinderGeometry(.12,.12,alto,8),new THREE.MeshBasicMaterial({color:est.dentro_limite?0x386e4e:0xbb4d3c}));cg.position.set(0,alto/2,est.cg_transversal_m);tecnico.add(cg);
  const label=rotulo('CG',5,est.dentro_limite?'#245b3d':'#a34234','#f3f7e9');label.position.set(0,alto+1,est.cg_transversal_m);tecnico.add(label);
  tecnico.visible=false;
  const plano=ctx.control('Plano','Mostrar plano técnico',()=>{
    tecnico.visible=!tecnico.visible;plano.setAttribute('aria-pressed',String(tecnico.visible));
    plano.setAttribute('aria-label',tecnico.visible?'Ocultar plano técnico':'Mostrar plano técnico');
  });plano.setAttribute('aria-pressed','false');
  const direccion=ctx.camara.aspect<.85?new THREE.Vector3(1.6,1,.55):new THREE.Vector3(1,.62,1.35);
  const limites=new THREE.Box3().setFromObject(buque);limites.min.y=-5.5;limites.max.y=Math.max(limites.max.y,alto+3);limites.expandByScalar(1.5);
  ctx.encuadrar(limites,direccion);
  const dl=document.getElementById('buque-ficha');let previa=-1;
  alHacerClic(ctx,()=>[cajas],hit=>{
    if(previa>=0)cajas.setColorAt(previa,color.setHex(colorPeso(celdas[previa].peso_t)));
    if(!hit||hit.instanceId===undefined){previa=-1;ficha(dl,[['Estado','Seleccione una celda en el modelo.']]);}
    else {
      previa=hit.instanceId;const c=celdas[previa];cajas.setColorAt(previa,color.setHex(0xf5ce69));
      ficha(dl,[['Contenedor',c.numero],['Peso',c.peso_t+' t'],['Bahía · fila · nivel',c.bahia+' · '+c.fila+' · '+c.nivel],['Tipo',c.tipo],['Origen',c.origen==='carga'?'Carga de la secuencia':c.origen==='transito'?'Tránsito del manifiesto':'Fuera de la visita']]);
    }
    if(cajas.instanceColor)cajas.instanceColor.needsUpdate=true;
  });
}
iniciar();
