// SPDX-License-Identifier: AGPL-3.0-only
import { BarController, BarElement, CategoryScale, Chart, LinearScale, Tooltip } from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip);
Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;

document.querySelectorAll('[data-bar-chart]').forEach((canvas) => {
  const { labels, values } = JSON.parse(canvas.dataset.barChart);
  new Chart(canvas, {
    type: 'bar',
    data: { labels, datasets: [{ label: 'Citas', data: values, backgroundColor: '#11675a', borderRadius: 4, maxBarThickness: 26 }] },
    options: {
      maintainAspectRatio: false,
      plugins: { tooltip: { displayColors: false } },
      scales: { x: { grid: { display: false } }, y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#e8edeb' }, border: { display: false } } },
    },
  });
});
