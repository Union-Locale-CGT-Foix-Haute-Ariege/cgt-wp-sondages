/* ==========================================================================
   CGT Sondages & Inscriptions — Graphiques Chart.js locaux & Résumé Express
   ========================================================================== */
(function () {
	'use strict';

	const palette = [
		'#d20012',
		'#1e293b',
		'#059669',
		'#d97706',
		'#2563eb',
		'#7c3aed',
		'#64748b'
	];

	function initCharts() {
		if (typeof window.Chart !== 'function') {
			return;
		}

		document.querySelectorAll('canvas[data-cgt-chart]').forEach((canvas) => {
			let payload;
			try {
				payload = JSON.parse(canvas.getAttribute('data-cgt-chart') || '{}');
			} catch (e) {
				return;
			}
			if (!payload || !Array.isArray(payload.labels) || payload.labels.length === 0) {
				return;
			}

			const type = payload.chartType || 'bar';
			let config;

			if (type === 'framadate') {
				config = {
					type: 'bar',
					data: {
						labels: payload.labels,
						datasets: [
							{ label: 'Oui', data: payload.yes || [], backgroundColor: '#059669' },
							{ label: 'Si besoin', data: payload.maybe || [], backgroundColor: '#d97706' },
							{ label: 'Non', data: payload.no || [], backgroundColor: '#cbd5e1' }
						]
					},
					options: {
						responsive: true,
						maintainAspectRatio: false,
						scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } } }
					}
				};
			} else if (type === 'line') {
				config = {
					type: 'line',
					data: {
						labels: payload.labels,
						datasets: [{
							label: payload.datasetLabel || 'Réponses',
							data: payload.values || [],
							borderColor: '#d20012',
							backgroundColor: 'rgba(210, 0, 18, 0.12)',
							fill: true,
							tension: 0.25
						}]
					},
					options: {
						responsive: true,
						maintainAspectRatio: false,
						scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
					}
				};
			} else {
				config = {
					type: 'bar',
					data: {
						labels: payload.labels,
						datasets: [{
							label: payload.datasetLabel || 'Effectif',
							data: payload.values || [],
							backgroundColor: payload.labels.map((_, idx) => palette[idx % palette.length]),
							borderRadius: 6
						}]
					},
					options: {
						indexAxis: 'y',
						responsive: true,
						maintainAspectRatio: false,
						plugins: { legend: { display: false } },
						scales: { x: { beginAtZero: true, ticks: { precision: 0 } } }
					}
				};
			}

			new window.Chart(canvas.getContext('2d'), config);

			const fallback = canvas.parentElement ? canvas.parentElement.querySelector('[data-cgt-chart-fallback]') : null;
			if (fallback) fallback.style.display = 'none';
		});
	}

	function initTextSearch() {
		const input = document.getElementById('cgt-report-text-search');
		if (!input) return;
		input.addEventListener('input', () => {
			const q = input.value.trim().toLowerCase();
			document.querySelectorAll('[data-cgt-text-answer]').forEach((item) => {
				const txt = (item.textContent || '').toLowerCase();
				item.style.display = (!q || txt.includes(q)) ? '' : 'none';
			});
		});
	}

	function initExpressSummaryCopy() {
		const btn = document.getElementById('cgt-copy-express-summary');
		const src = document.getElementById('cgt-express-summary-source');
		if (!btn || !src) return;

		btn.addEventListener('click', () => {
			if (!navigator.clipboard) return;
			navigator.clipboard.writeText(src.value || '').then(() => {
				const orig = btn.textContent;
				btn.textContent = '✓ Résumé Express copié !';
				setTimeout(() => { btn.textContent = orig; }, 2200);
			});
		});
	}

	document.addEventListener('DOMContentLoaded', () => {
		initCharts();
		initTextSearch();
		initExpressSummaryCopy();
	});
})();
