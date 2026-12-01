// Cubierta física de carga. Las tapas no superan y=.23: nivel 1 comienza en .265.
import * as THREE from '../three/three.module.min.js';
import { caja, cilindro, viga, compactar } from './modelos3d.js';
export function crearCubiertaCarga(eslora,filas,ancho,bahias) {
  const g=new THREE.Group(),paso=eslora*.69/bahias,semiancho=filas*ancho/2;
  const acero=0x5a6c76,borde=0x293d49,rail=0xc1c9cc;
  function tubo(desde,hasta,radio,color) {
    const a=new THREE.Vector3(...desde),b=new THREE.Vector3(...hasta);
    const m=cilindro(g,0,0,0,radio,a.distanceTo(b),color,8);
    m.position.copy(a).add(b).multiplyScalar(.5);m.quaternion.setFromUnitVectors(new THREE.Vector3(0,1,0),b.sub(a).normalize());
  }
  function baranda(x0,x1,y,z) {
    for(const dy of [.52,1])tubo([x0,y+dy,z],[x1,y+dy,z],.025,rail);
    const n=Math.max(1,Math.ceil((x1-x0)/2.2));
    for(let i=0;i<=n;i++){const x=x0+(x1-x0)*i/n;tubo([x,y,z],[x,y+1,z],.032,rail);}
  }
  for(let b=1;b<=bahias;b++) {
    const x=-eslora*.345+paso*(b-.5),largo=paso*.97;
    caja(g,x,.065,0,largo,.16,semiancho*2+.16,borde,{metalness:.5,roughness:.8});
    // Pontones de escotilla: tres piezas metálicas con juntas oscuras y cerrojos.
    const panel=semiancho*2/3;
    for(let p=0;p<3;p++) {
      const z=(p-1)*panel;
      caja(g,x,.18,z,largo-.12,.1,panel-.09,acero,{metalness:.5,roughness:.8});
      for(let dx=-largo/2+.8;dx<largo/2-.2;dx+=1.4)caja(g,x+dx,.228,z,.065,.004,panel-.22,0x637680,{metalness:.55});
    }
    for(const s of [-1,1])for(const dx of [-largo*.32,largo*.32]) {
      caja(g,x+dx,.19,s*(semiancho+.12),.35,.14,.22,0x76868a,{metalness:.65});
      caja(g,x+dx,.27,s*(semiancho+.12),.18,.04,.09,0xc5a44c,{metalness:.6});
    }
  }
  // Pasos laterales fuera de las celdas reales; tubería contra incendios y tomas.
  for(const s of [-1,1]) {
    const z=s*(semiancho+1.05),x0=-eslora*.344,x1=eslora*.344;
    caja(g,0,.135,z,eslora*.688,.09,.8,0x41555f,{roughness:.9,metalness:.4});
    baranda(x0,x1,.18,z+s*.42);
    tubo([x0,.42,z-s*.27],[x1,.42,z-s*.27],.055,0x964b3d);
    for(let b=1;b<bahias;b+=2) {
      const x=-eslora*.345+paso*b;
      tubo([x,.15,z-s*.27],[x,.8,z-s*.27],.06,0x964b3d);
      caja(g,x,.78,z-s*.27,.24,.14,.2,0xb36748);
    }
  }
  // Puentes de trincaje entre bahías: no atraviesan huellas de contenedores.
  if(paso>=4)for(let b=2;b<bahias;b+=2) {
    const x=-eslora*.345+paso*b,w=Math.min(.55,paso*.07),zmax=semiancho+.5;
    caja(g,x,1.25,0,w,.12,zmax*2,0x50636e,{roughness:.9,metalness:.55});
    for(const s of [-1,1])for(const dy of [.55,1])tubo([x+s*w/2,1.3+dy,-zmax],[x+s*w/2,1.3+dy,zmax],.022,rail);
    for(let z=-zmax;z<=zmax;z+=2.4) {
      viga(g,[x,.12,z],[x,1.2,z],.09,0x596e79);
      for(const s of [-1,1])tubo([x+s*w/2,1.3,z],[x+s*w/2,2.3,z],.026,rail);
    }
    for(const s of [-1,1]) {
      for(const dx of [-.22,.22])tubo([x+dx,.2,s*(zmax+.2)],[x+dx,1.25,s*zmax],.026,rail);
      for(let y=.35;y<1.25;y+=.23)tubo([x-.22,y,s*(zmax+.15)],[x+.22,y,s*(zmax+.15)],.023,0x939fa2);
    }
  }
  return compactar(g);
}
