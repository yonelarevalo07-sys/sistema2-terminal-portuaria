// M03: posición, estado y eventos reales. La animación es una representación de consulta.
import { THREE, crearEscena, alHacerClic, ficha, pedirJson, soportaWebGL, mensaje } from './visor3d.js?v=20261123-camara';
import { posicionPatio, decorado, MUELLE_Z } from './puerto3d.js';
import { crearMaquina } from './modelos3d.js';
import { crearCajasPatio } from './patio-cajas.js';
const COLOR={STS:0xe1ad28,RTG:0xd3dedf,AGV:0x477b80,mant:0xb95b45,fuera:0x7c8982};
const VELOCIDAD_AGV=5.5*4;
async function iniciar() {
  const cont=document.getElementById('maquinas-3d');if(!cont)return;
  const estado=document.getElementById('maq-estado');
  if(!soportaWebGL()){mensaje(cont,'Este navegador no admite WebGL. Use el inventario de máquinas.');estado.textContent='Sin WebGL';return;}
  const ctx=crearEscena(cont);decorado(THREE,ctx.escena);
  const encuadre=new THREE.Box3(new THREE.Vector3(-190,-2,-95),new THREE.Vector3(175,28,150));
  const vistaTerminal=new THREE.Vector3(1,1,-1.35);
  ctx.encuadrar(encuadre,vistaTerminal);
  const pausa=ctx.control(ctx.animando?'Ⅱ':'▶','Pausar animaciones',()=>{ctx.animando=!ctx.animando;actualizarPausa();});
  function actualizarPausa(){pausa.textContent=ctx.animando?'Ⅱ':'▶';pausa.setAttribute('aria-label',ctx.animando?'Pausar animaciones':'Reanudar animaciones');pausa.setAttribute('aria-pressed',String(!ctx.animando));}
  actualizarPausa();
  const dl=document.getElementById('maq-ficha'),lista=document.getElementById('maq-eventos'),enfoque=document.getElementById('maq-enfoque');
  let firmaEquipos='';
  const figuras=new Map();let maquinas=[],ultimoEvento=0,seleccion=null;const cola=[];
  const aro=new THREE.Mesh(new THREE.RingGeometry(1,1.06,48),new THREE.MeshBasicMaterial({color:0xeec769,side:THREE.DoubleSide,transparent:true,opacity:.9}));
  aro.rotation.x=-Math.PI/2;aro.visible=false;ctx.escena.add(aro);
  if(cont.dataset.patio) {
    const modelo=crearCajasPatio(ctx.escena);
    const patio=async()=>{try{modelo.pintar(await pedirJson(cont.dataset.patio));}catch{/* El patio es contexto, sujeto al permiso de consulta. */}};
    patio();setInterval(patio,5000);
  }
  function sincronizar(datos) {
    const ids=new Set(datos.map(m=>m.id));
    for(const [id,g]of figuras)if(!ids.has(id)){retirar(g);figuras.delete(id);}
    for(const m of datos) {
      const anterior=figuras.get(m.id),previa=anterior?.userData.maquina;
      const igual=previa&&previa.codigo===m.codigo&&previa.estado===m.estado&&previa.en_mantenimiento===m.en_mantenimiento&&previa.tipo===m.tipo&&previa.posicion.x===m.posicion.x&&previa.posicion.z===m.posicion.z;
      if(igual){anterior.traverse(p=>{p.userData.maquina=m;});continue;}
      if(anterior)retirar(anterior);
      const color=m.en_mantenimiento?COLOR.mant:m.estado==='Fuera de servicio'?COLOR.fuera:COLOR[m.tipo];
      const g=crearMaquina(m,color);figuras.set(m.id,g);ctx.escena.add(g);
    }
    maquinas=datos;if(seleccion&&!ids.has(seleccion)){seleccion=null;aro.visible=false;}
    const firma=datos.map(m=>m.id+':'+m.codigo).join('|');
    if(firma!==firmaEquipos) {
      const actual=enfoque.value; enfoque.replaceChildren();
      const todos=document.createElement('option');todos.value='';todos.textContent='Todos los equipos';enfoque.appendChild(todos);
      for(const m of datos){const op=document.createElement('option');op.value=String(m.id);op.textContent=m.codigo;enfoque.appendChild(op);}
      enfoque.value=actual;firmaEquipos=firma;
    }
  }
  function retirar(g) {
    ctx.escena.remove(g);
    g.traverse(p=>{
      if(p.userData.geometriaPropia)p.geometry.dispose();
      if(p.isSprite){p.material.map?.dispose();p.material.dispose();}
      if(p.name==='placa-maquina'){p.material.map?.dispose();p.material.dispose();}
      if(p.name==='carga'){p.geometry.dispose();for(const m of p.material)m.dispose();}
    });
  }
  function agvCercano(x,z) {
    let mejor=null;
    for(const m of maquinas) {
      if(m.tipo!=='AGV'||!m.movil)continue;
      const g=figuras.get(m.id);if(!g||g.userData.ocupado)continue;
      const d=Math.hypot(g.position.x-x,g.position.z-z);
      if(!mejor||d<mejor.d)mejor={g,d};
    }
    return mejor?.g||null;
  }
  function animar(ev) {
    const sts=figuras.get(ev.maquina_id);
    if(!sts||!sts.userData.maquina.movil||sts.userData.maquina.en_mantenimiento)return;
    const muelle={x:sts.position.x,z:MUELLE_Z+6};
    const p=ev.patio?posicionPatio(ev.patio.bloque,ev.patio.fila,ev.patio.columna,1):null;
    const patio=p?{x:p.x,z:p.z-4}:{x:sts.position.x,z:10};
    const agv=agvCercano(muelle.x,muelle.z),carro=sts.getObjectByName('carro');
    if(carro)carro.userData.bajar=2.5;if(!agv)return;
    const casa={x:agv.userData.maquina.posicion.x,z:agv.userData.maquina.posicion.z};
    const tramos=ev.tipo==='descarga'?[[muelle,false],[patio,true],[casa,false]]:[[patio,false],[muelle,true],[casa,false]];
    agv.userData.ocupado=true;agv.userData.ruta=tramos.map(([pto,cargado])=>({...pto,cargado}));
  }
  ctx.cadaCuadro(dt=>{
    if(seleccion&&figuras.has(seleccion)) {const g=figuras.get(seleccion);aro.position.set(g.position.x,.13,g.position.z);}
    if(!ctx.animando)return;
    for(const g of figuras.values()) {
      const carro=g.getObjectByName('carro');
      if(carro&&carro.userData.bajar>0) {
        carro.userData.bajar=Math.max(0,carro.userData.bajar-dt);
        const t=1-carro.userData.bajar/2.5,descenso=18*Math.sin(t*Math.PI);
        carro.getObjectByName('cables').scale.y=(11+descenso)/11;carro.getObjectByName('spreader').position.y=-11-descenso;
      }
      const ruta=g.userData.ruta;if(!ruta?.length)continue;
      const destino=ruta[0],carga=g.getObjectByName('carga');if(carga)carga.visible=destino.cargado;
      const dx=destino.x-g.position.x,dz=destino.z-g.position.z,dist=Math.hypot(dx,dz),paso=VELOCIDAD_AGV*dt;
      if(dist<=paso){g.position.x=destino.x;g.position.z=destino.z;ruta.shift();if(!ruta.length){g.userData.ocupado=false;if(carga)carga.visible=false;}}
      else {g.position.x+=dx/dist*paso;g.position.z+=dz/dist*paso;g.rotation.y=Math.atan2(-dz,dx);}
    }
    if(cola.length&&![...figuras.values()].some(g=>g.userData.ocupado))animar(cola.shift());
  });
  function seleccionar(m) {
    if(!m){seleccion=null;aro.visible=false;ficha(dl,[['Estado','Seleccione una máquina.']]);return;}
    seleccion=m.id;const radio=m.tipo==='STS'?9:m.tipo==='RTG'?13:5;aro.scale.set(radio,radio,1);aro.visible=true;
    ficha(dl,[['Código',m.codigo],['Tipo',m.tipo],['Estado',m.estado],['Posición registrada','x '+m.posicion.x+' · z '+m.posicion.z],['Animación',m.movil?'Disponible':'Equipo no operativo']]);
  }
  enfoque.addEventListener('change',()=>{
    const g=figuras.get(Number(enfoque.value));seleccionar(g?.userData.maquina);
    if(g)ctx.encuadrar(new THREE.Box3().setFromObject(g).expandByScalar(3),new THREE.Vector3(1,.48,-1.1));
    else ctx.encuadrar(encuadre,vistaTerminal);
  });
  alHacerClic(ctx,()=>[...figuras.values()],hit=>seleccionar(hit?.object.userData.maquina));
  async function actualizar(inicial) {
    try {
      const d=await pedirJson(cont.dataset.api);sincronizar(d.maquinas);
      const nuevos=d.eventos.filter(e=>e.id>ultimoEvento);
      for(const e of inicial?nuevos.slice(-3):nuevos) {
        cola.push(e);const li=document.createElement('li');li.textContent=e.fecha_utc+' UTC · '+e.tipo+' '+e.contenedor+(e.patio?' · patio '+e.patio.codigo:'');lista.prepend(li);
      }
      while(lista.children.length>30)lista.lastElementChild.remove();
      if(d.eventos.length)ultimoEvento=Math.max(ultimoEvento,...d.eventos.map(e=>e.id));
      const mant=d.maquinas.filter(m=>m.en_mantenimiento).length;
      estado.textContent=d.maquinas.length+' equipos · '+mant+' en mantenimiento · '+new Date().toLocaleTimeString('es-PE');
      if(!d.maquinas.length)estado.textContent+=' · Sin máquinas registradas';
    }catch{estado.textContent='No se pudo actualizar; se reintentará en 5 s.';}
  }
  await actualizar(true);setInterval(()=>actualizar(false),5000);
}
iniciar();
