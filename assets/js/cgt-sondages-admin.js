/* ==========================================================================
   CGT Sondages & Inscriptions — Script Constructeur Admin & Partage Roundcube
   ========================================================================== */
(function () {
	'use strict';

	function escAttr(str) {
		return String(str || '')
			.replace(/&/g, '&amp;')
			.replace(/"/g, '&quot;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;');
	}

	function formatFrenchDate(dateStr, timeStr, endTimeStr) {
		if (!dateStr || !/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) return '';
		const parts = dateStr.split('-').map(Number);
		const dt = new Date(parts[0], parts[1] - 1, parts[2]);
		if (isNaN(dt.getTime())) return '';
		const days = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
		const months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
		let txt = days[dt.getDay()] + ' ' + dt.getDate() + ' ' + months[dt.getMonth()] + ' ' + dt.getFullYear();
		const t1 = (timeStr || '').trim();
		const t2 = (endTimeStr || '').trim();
		if (t1 && t2) {
			txt += ' de ' + t1.replace(':', 'h') + ' à ' + t2.replace(':', 'h');
		} else if (t1) {
			txt += ' à ' + t1.replace(':', 'h');
		}
		return txt;
	}

	function createFieldCard(item, kind) {
		const div = document.createElement('div');
		div.className = 'cgt-builder-item';

		if (kind === 'slot') {
			const normalizedTime = /^\d{2}:\d{2}$/.test(item.time || '') ? item.time : '';
			const normalizedEnd = /^\d{2}:\d{2}$/.test(item.end_time || '') ? item.end_time : '';
			const preview = formatFrenchDate(item.date || '', normalizedTime, normalizedEnd) || (item.label || '');
			div.innerHTML =
				'<div class="cgt-builder-item__bar">' +
					'<span class="cgt-drag-handle" title="Glisser pour réordonner">⠿ Créneau</span>' +
					'<div>' +
						'<button type="button" class="button button-small" data-move="up">↑</button> ' +
						'<button type="button" class="button button-small" data-move="down">↓</button> ' +
						'<button type="button" class="button button-small" data-dup-slot>Dupliquer jour</button> ' +
						'<button type="button" class="button button-small button-link-delete" data-remove>Supprimer</button>' +
					'</div>' +
				'</div>' +
				'<div class="cgt-builder-item__fields">' +
					'<input type="hidden" data-k="id" value="' + escAttr(item.id || '') + '" />' +
					'<label>Date (calendrier)<input type="date" data-k="date" value="' + escAttr(item.date || '') + '" /></label>' +
					'<label>Heure de début<input type="time" data-k="time" value="' + escAttr(normalizedTime) + '" /></label>' +
					'<label>Heure de fin (opt.)<input type="time" data-k="end_time" value="' + escAttr(normalizedEnd) + '" /></label>' +
					'<label class="is-full">Libellé généré<input type="text" data-k="label" value="' + escAttr(preview) + '" readonly style="background:#f1f5f9;" /></label>' +
				'</div>';

			const dInp = div.querySelector('[data-k="date"]');
			const tInp = div.querySelector('[data-k="time"]');
			const eInp = div.querySelector('[data-k="end_time"]');
			const lInp = div.querySelector('[data-k="label"]');
			function syncSlotLabel() {
				const formatted = formatFrenchDate(dInp.value, tInp.value, eInp.value);
				if (formatted) lInp.value = formatted;
			}
			[dInp, tInp, eInp].forEach((el) => {
				if (el) el.addEventListener('change', syncSlotLabel);
			});
			return div;
		}

		const typeOptions = kind === 'question'
			? [
				['radio', 'Choix unique (pilules)'],
				['checkbox', 'Choix multiple'],
				['scale_yesno', 'Échelle Oui / Non / Sans avis'],
				['scale_1_5', 'Échelle 1 à 5'],
				['text', 'Texte court'],
				['textarea', 'Paragraphe']
			]
			: kind === 'extra'
			? [
				['text', 'Texte court'],
				['textarea', 'Paragraphe'],
				['select', 'Liste déroulante']
			]
			: [
				['radio', 'Choix unique (pilules)'],
				['checkbox', 'Choix multiple (pilules)'],
				['select', 'Liste déroulante'],
				['text', 'Texte court']
			];

		let optsHtml = '';
		typeOptions.forEach(([val, lbl]) => {
			optsHtml += '<option value="' + val + '"' + (item.type === val ? ' selected' : '') + '>' + lbl + '</option>';
		});

		const optionsText = Array.isArray(item.options) ? item.options.join('\n') : '';

		div.innerHTML =
			'<div class="cgt-builder-item__bar">' +
				'<span class="cgt-drag-handle" title="Glisser pour réordonner">⠿ Élément</span>' +
				'<div>' +
					'<button type="button" class="button button-small" data-move="up">↑</button> ' +
					'<button type="button" class="button button-small" data-move="down">↓</button> ' +
					'<button type="button" class="button button-small" data-duplicate>Dupliquer</button> ' +
					'<button type="button" class="button button-small button-link-delete" data-remove>Supprimer</button>' +
				'</div>' +
			'</div>' +
			'<div class="cgt-builder-item__fields">' +
				'<input type="hidden" data-k="id" value="' + escAttr(item.id || '') + '" />' +
				'<label>Intitulé<input type="text" data-k="label" value="' + escAttr(item.label || '') + '" placeholder="Ex: Plat chaud" /></label>' +
				'<label>Type<select data-k="type">' + optsHtml + '</select></label>' +
				'<label>Obligatoire<select data-k="required"><option value="0">Facultatif</option><option value="1"' + (item.required ? ' selected' : '') + '>Obligatoire</option></select></label>' +
				'<label class="is-full" data-opts-wrap>Options (1 par ligne pour choix unique/multiple/liste)<textarea rows="3" data-k="options">' + escAttr(optionsText) + '</textarea></label>' +
			'</div>';

		const typeSel = div.querySelector('[data-k="type"]');
		const optsWrap = div.querySelector('[data-opts-wrap]');
		function toggleOpts() {
			if (!typeSel || !optsWrap) return;
			const hide = ['text', 'textarea', 'scale_yesno', 'scale_1_5'].includes(typeSel.value);
			optsWrap.style.display = hide ? 'none' : 'flex';
		}
		if (typeSel) {
			typeSel.addEventListener('change', toggleOpts);
			toggleOpts();
		}

		return div;
	}

	function readList(container, kind) {
		if (!container) return [];
		const out = [];
		container.querySelectorAll('.cgt-builder-item').forEach((card) => {
			if (kind === 'slot') {
				const date = (card.querySelector('[data-k="date"]') || {}).value || '';
				const time = (card.querySelector('[data-k="time"]') || {}).value || '';
				const endTime = (card.querySelector('[data-k="end_time"]') || {}).value || '';
				const label = (card.querySelector('[data-k="label"]') || {}).value || '';
				if (!date && !time && !label) return;
				const autoLbl = formatFrenchDate(date.trim(), time.trim(), endTime.trim());
				out.push({
					id: (card.querySelector('[data-k="id"]') || {}).value || '',
					date: date.trim(),
					time: time.trim(),
					end_time: endTime.trim(),
					label: autoLbl || label.trim()
				});
			} else {
				const label = ((card.querySelector('[data-k="label"]') || {}).value || '').trim();
				if (!label) return;
				const rawOpts = ((card.querySelector('[data-k="options"]') || {}).value || '').split(/\r?\n/).map((s) => s.trim()).filter(Boolean);
				out.push({
					id: (card.querySelector('[data-k="id"]') || {}).value || '',
					label: label,
					type: (card.querySelector('[data-k="type"]') || {}).value || 'radio',
					required: ((card.querySelector('[data-k="required"]') || {}).value || '0') === '1',
					options: rawOpts
				});
			}
		});
		return out;
	}

	function initBuilder() {
		const form = document.querySelector('[data-cgt-campaign-form]');
		if (!form) return;

		const lists = [
			{ id: 'cgt-list-extra', kind: 'extra', jsonAttr: 'data-init-extra' },
			{ id: 'cgt-list-participant', kind: 'participant', jsonAttr: 'data-init-participant' },
			{ id: 'cgt-list-questions', kind: 'question', jsonAttr: 'data-init-questions' },
			{ id: 'cgt-list-slots', kind: 'slot', jsonAttr: 'data-init-slots' }
		];

		const containers = {};

		lists.forEach((cfg) => {
			const el = document.getElementById(cfg.id);
			if (!el) return;
			containers[cfg.kind] = el;

			let initial = [];
			try {
				initial = JSON.parse(el.getAttribute(cfg.jsonAttr) || '[]');
			} catch (err) {
				initial = [];
			}
			if (Array.isArray(initial)) {
				initial.forEach((item) => el.appendChild(createFieldCard(item, cfg.kind)));
			}

			if (window.Sortable) {
				window.Sortable.create(el, {
					handle: '.cgt-drag-handle',
					animation: 150
				});
			}

			el.addEventListener('click', (e) => {
				const itemEl = e.target.closest('.cgt-builder-item');
				if (!itemEl) return;

				if (e.target.closest('[data-remove]')) {
					itemEl.remove();
					return;
				}
				const moveBtn = e.target.closest('[data-move]');
				if (moveBtn) {
					if (moveBtn.dataset.move === 'up' && itemEl.previousElementSibling) {
						el.insertBefore(itemEl, itemEl.previousElementSibling);
					} else if (moveBtn.dataset.move === 'down' && itemEl.nextElementSibling) {
						el.insertBefore(itemEl.nextElementSibling, itemEl);
					}
					return;
				}
				if (e.target.closest('[data-duplicate]') || e.target.closest('[data-dup-slot]')) {
					const cloneData = {
						id: '',
						label: (itemEl.querySelector('[data-k="label"]') || {}).value || '',
						type: (itemEl.querySelector('[data-k="type"]') || {}).value || 'radio',
						required: ((itemEl.querySelector('[data-k="required"]') || {}).value || '0') === '1',
						options: ((itemEl.querySelector('[data-k="options"]') || {}).value || '').split(/\r?\n/),
						date: (itemEl.querySelector('[data-k="date"]') || {}).value || '',
						time: (itemEl.querySelector('[data-k="time"]') || {}).value || '',
						end_time: (itemEl.querySelector('[data-k="end_time"]') || {}).value || ''
					};
					itemEl.after(createFieldCard(cloneData, cfg.kind));
				}
			});
		});

		document.querySelectorAll('[data-cgt-add-builder]').forEach((btn) => {
			btn.addEventListener('click', () => {
				const kind = btn.dataset.cgtAddBuilder;
				const target = containers[kind];
				if (!target) return;
				target.appendChild(createFieldCard({ id: '', label: '', type: kind === 'extra' ? 'text' : 'radio', required: false, options: [] }, kind));
			});
		});

		const modeSel = form.querySelector('[name="mode"]');
		function syncModeVisibility() {
			if (!modeSel) return;
			const mode = modeSel.value;
			form.querySelectorAll('[data-mode-only]').forEach((sec) => {
				const allowed = (sec.dataset.modeOnly || '').split(',');
				sec.style.display = allowed.includes(mode) ? '' : 'none';
			});
		}
		if (modeSel) {
			modeSel.addEventListener('change', syncModeVisibility);
			syncModeVisibility();
		}

		form.addEventListener('submit', () => {
			const hidden = document.getElementById('cgt_sondages_builder_json');
			if (!hidden) return;
			hidden.value = JSON.stringify({
				referent_extra_fields: readList(containers.extra, 'extra'),
				participant_fields: readList(containers.participant, 'participant'),
				questions: readList(containers.question, 'question'),
				date_slots: readList(containers.slot, 'slot')
			});
		});
	}

	function initCopyButtons() {
		document.querySelectorAll('[data-cgt-copy-target]').forEach((btn) => {
			btn.addEventListener('click', () => {
				const target = document.getElementById(btn.dataset.cgtCopyTarget || '');
				if (!target) return;
				const text = target.value !== undefined ? target.value : target.textContent;
				if (navigator.clipboard && text) {
					navigator.clipboard.writeText(text).then(() => {
						const fb = btn.nextElementSibling;
						if (fb && fb.classList.contains('cgt-copy-feedback')) {
							fb.textContent = '✓ Copié dans le presse-papiers !';
							setTimeout(() => { fb.textContent = ''; }, 2200);
						}
					});
				}
			});
		});
	}

	function initEventDatePicker() {
		const dateInp = document.getElementById('cgt_event_date');
		const timeInp = document.getElementById('cgt_event_time');
		const preview = document.querySelector('[data-cgt-event-date-preview]');
		const clearBtn = document.querySelector('[data-cgt-clear-event-date]');
		const calSel = document.getElementById('cgt_cal_id');
		const locInp = document.getElementById('cgt_loc');

		function updatePreview() {
			if (!preview || !dateInp) return;
			const formatted = formatFrenchDate(dateInp.value, timeInp ? timeInp.value : '', '');
			preview.textContent = formatted || 'Aucune date définie';
		}

		if (dateInp) dateInp.addEventListener('change', updatePreview);
		if (timeInp) timeInp.addEventListener('change', updatePreview);

		if (clearBtn) {
			clearBtn.addEventListener('click', () => {
				if (dateInp) dateInp.value = '';
				if (timeInp) timeInp.value = '';
				updatePreview();
			});
		}

		if (calSel) {
			calSel.addEventListener('change', () => {
				const opt = calSel.options[calSel.selectedIndex];
				if (!opt || !opt.value) return;
				const calDate = opt.dataset.calDate || '';
				const calTime = opt.dataset.calTime || '';
				const calLoc = opt.dataset.calLocation || '';
				if (dateInp && calDate && !dateInp.value) dateInp.value = calDate;
				if (timeInp && calTime && !timeInp.value) timeInp.value = calTime;
				if (locInp && calLoc && !locInp.value.trim()) locInp.value = calLoc;
				updatePreview();
			});
		}
	}

	document.addEventListener('DOMContentLoaded', () => {
		initBuilder();
		initEventDatePicker();
		initCopyButtons();
	});
})();
