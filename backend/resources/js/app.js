// SPDX-License-Identifier: AGPL-3.0-only
import 'bootstrap/js/dist/offcanvas';
import 'bootstrap/js/dist/modal';
import 'bootstrap/js/dist/alert';

// Forms and buttons that need an explicit confirmation.
document.addEventListener('submit', (event) => {
  const message = event.target.dataset.confirm;
  if (message && !window.confirm(message)) event.preventDefault();
});
document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-confirm-click]');
  if (button && !window.confirm(button.dataset.confirmClick)) event.preventDefault();
});

// Repeatable form rows: a <template> whose "__i__" is replaced by an index.
document.querySelectorAll('[data-rows]').forEach((container) => {
  const list = container.querySelector('[data-rows-list]');
  const template = container.querySelector('template');
  let next = list.children.length;
  container.querySelector('[data-rows-add]').addEventListener('click', () => {
    list.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__i__', String(next)));
    next += 1;
    list.lastElementChild.querySelector('input, select')?.focus();
  });
  container.addEventListener('click', (event) => event.target.closest('[data-row-remove]')?.closest('[data-row]').remove());
});

// Heavy widgets are loaded only on the pages that use them.
if (document.querySelector('[data-bar-chart]')) import('./charts.js');
if (document.getElementById('calendar')) import('./calendar.js');
