'use strict';
const lista = document.querySelector('#danos');
const plantilla = document.querySelector('#dano-template');
const agregar = document.querySelector('#agregar-dano');
if (lista && plantilla && agregar) {
  let indice = Math.max(-1, ...Array.from(lista.querySelectorAll('[name]')).map(el => Number(el.name.match(/\[(\d+)\]/)?.[1] ?? -1))) + 1;
  const actualizar = () => { agregar.disabled = lista.children.length >= 20; };
  agregar.addEventListener('click', () => {
    if (lista.children.length >= 20) return;
    const fragmento = plantilla.content.cloneNode(true);
    fragmento.querySelectorAll('[data-campo]').forEach(el => { el.name = `danos[${indice}][${el.dataset.campo}]`; });
    indice++;
    lista.append(fragmento);
    lista.lastElementChild.querySelector('select').focus();
    actualizar();
  });
  lista.addEventListener('click', evento => {
    if (evento.target.matches('[data-quitar]')) { evento.target.closest('fieldset').remove(); actualizar(); }
  });
  actualizar();
}
