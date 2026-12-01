'use strict';
const boton = document.getElementById('cfs-agregar');
const lista = document.getElementById('cfs-bultos');
if (boton && lista) {
  boton.addEventListener('click', () => {
    const n = lista.children.length;
    if (n >= 100) return;
    const fila = lista.firstElementChild.cloneNode(true);
    fila.querySelectorAll('input').forEach(input => {
      input.name = input.name.replace(/bultos\[\d+\]/, `bultos[${n}]`);
      input.value = '';
    });
    lista.appendChild(fila);
  });
}
