// SPDX-License-Identifier: AGPL-3.0-only
const token = document.querySelector('meta[name="csrf-token"]').content;

/** JSON request. Throws an Error whose message can be shown to the user. */
export async function request(url, { method = 'GET', body } = {}) {
  const response = await fetch(url, {
    method,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
    body: body ? JSON.stringify(body) : undefined,
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(data.message || 'No se pudo completar la acción. Inténtalo de nuevo.');
  return data;
}

export function notify(message, tone = 'success') {
  const alert = document.createElement('div');
  alert.className = `alert alert-${tone} shadow`;
  alert.textContent = message;
  document.getElementById('toasts').append(alert);
  setTimeout(() => alert.remove(), 5000);
}
