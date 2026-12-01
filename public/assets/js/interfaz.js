// Interfaz local. Las operaciones y los permisos se validan en el servidor.
const menu = document.getElementById('app-navigation');
const toggle = document.getElementById('nav-toggle');
const backdrop = document.querySelector('.nav-backdrop');
const mobile = window.matchMedia('(max-width: 760px)');
if (menu && toggle && backdrop) {
  const abrir = (abierto, devolverFoco = false) => {
    document.body.classList.toggle('nav-open', abierto);
    toggle.setAttribute('aria-expanded', String(abierto));
    toggle.setAttribute('aria-label', abierto ? 'Cerrar menú' : 'Abrir menú');
    backdrop.hidden = !abierto;
    menu.inert = mobile.matches && !abierto;
    if (abierto) menu.querySelector('[aria-current="page"]')?.focus();
    else if (devolverFoco) toggle.focus();
  };
  toggle.addEventListener('click', () => abrir(toggle.getAttribute('aria-expanded') !== 'true'));
  backdrop.addEventListener('click', () => abrir(false, true));
  document.getElementById('nav-close').addEventListener('click', () => abrir(false, true));
  document.addEventListener('keydown', e => {
    if (!mobile.matches || !document.body.classList.contains('nav-open')) return;
    if (e.key === 'Escape') abrir(false, true);
    if (e.key === 'Tab') {
      const controles = [...menu.querySelectorAll('button, a, summary')];
      const primero = controles[0], ultimo = controles.at(-1);
      if (e.shiftKey && document.activeElement === primero) { e.preventDefault(); ultimo.focus(); }
      else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primero.focus(); }
    }
  });
  mobile.addEventListener('change', () => abrir(false));
  abrir(false);
  const actual = menu.querySelector('[aria-current="page"]');
  if (actual && !mobile.matches) {
    const rect = actual.getBoundingClientRect(), limite = menu.getBoundingClientRect();
    if (rect.bottom > limite.bottom - 80) menu.scrollTop = actual.offsetTop - menu.clientHeight / 2;
  }
}
document.getElementById('actualizar-panel')?.addEventListener('click',()=>window.location.reload());
// Las tablas anchas también pueden recorrerse con teclado.
for (const zona of document.querySelectorAll('.scroll')) {
  const ajustar = () => {
    if (zona.scrollWidth > zona.clientWidth + 1) {
      zona.tabIndex = 0;
      zona.setAttribute('role', 'region');
      zona.setAttribute('aria-label', 'Tabla, desplazamiento horizontal');
    } else {
      zona.removeAttribute('tabindex'); zona.removeAttribute('role'); zona.removeAttribute('aria-label');
    }
  };
  new ResizeObserver(ajustar).observe(zona); ajustar();
}
for (const mostrar of document.querySelectorAll('.password-toggle')) {
  const etiquetaMostrar = mostrar.getAttribute('aria-label');
  mostrar.addEventListener('click', () => {
    const input = document.getElementById(mostrar.getAttribute('aria-controls'));
    if (!input) return;
    const visible = input.type === 'password';
    input.type = visible ? 'text' : 'password';
    mostrar.setAttribute('aria-label', visible ? etiquetaMostrar.replace('Mostrar', 'Ocultar') : etiquetaMostrar);
    mostrar.setAttribute('aria-pressed', String(visible));
  });
}

// Navegación de consulta: utiliza únicamente los enlaces autorizados del marco.
const dialogoModulos=document.getElementById('module-search');
const abrirModulos=document.getElementById('module-search-open');
if(dialogoModulos&&abrirModulos){
 const campoModulos=document.getElementById('module-search-input');
 const enlacesModulos=[...dialogoModulos.querySelectorAll('.command-result')];
 const vacioModulos=document.getElementById('module-search-empty');
 const normalizarModulo=texto=>texto.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase('es');
 const filtrarModulos=()=>{
  const consulta=normalizarModulo(campoModulos.value.trim());let encontrados=0;
  for(const enlace of enlacesModulos){enlace.hidden=!normalizarModulo(enlace.textContent).includes(consulta);if(!enlace.hidden)encontrados++;}
  vacioModulos.hidden=encontrados>0;
 };
 const mostrarModulos=()=>{
  if(toggle?.getAttribute('aria-expanded')==='true')toggle.click();
  if(!dialogoModulos.open)dialogoModulos.showModal();
  campoModulos.focus();
 };
 abrirModulos.addEventListener('click',mostrarModulos);
 document.getElementById('module-search-close').addEventListener('click',()=>dialogoModulos.close());
 campoModulos.addEventListener('input',filtrarModulos);
 dialogoModulos.addEventListener('close',()=>{campoModulos.value='';filtrarModulos();abrirModulos.focus();});
 dialogoModulos.addEventListener('click',e=>{if(e.target===dialogoModulos)dialogoModulos.close();});
 document.addEventListener('keydown',e=>{if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'){e.preventDefault();mostrarModulos();}});
 dialogoModulos.addEventListener('keydown',e=>{
  const visibles=enlacesModulos.filter(a=>!a.hidden);if(!visibles.length)return;
  if(e.key==='ArrowDown'||e.key==='ArrowUp'){
   e.preventDefault();const actual=visibles.indexOf(document.activeElement),salto=e.key==='ArrowDown'?1:-1;
   const siguiente=actual<0?(salto>0?0:visibles.length-1):(actual+salto+visibles.length)%visibles.length;
   visibles[siguiente].focus();
  }else if(e.key==='Enter'&&document.activeElement===campoModulos){e.preventDefault();visibles[0].click();}
 });
}
