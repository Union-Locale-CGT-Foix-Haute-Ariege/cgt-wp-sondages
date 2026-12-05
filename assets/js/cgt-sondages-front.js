/* ==========================================================================
   CGT Sondages & Inscriptions — Script Front-Office (ES6 natif)
   ========================================================================== */
(function () {
	'use strict';

	const cfg = window.cgtSondagesFront || {};
	const i18n = cfg.i18n || {};

	function escHtml(str) {
		return String(str || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function initInscriptionApp(app) {
		const list = app.querySelector('[data-cgt-participants-list]');
		const tpl = app.querySelector('[data-cgt-person-template]');
		const addBtn = app.querySelector('[data-cgt-add-person]');
		const stepDisplay = app.querySelector('[data-cgt-step-display]');
		const stepBtns = app.querySelectorAll('[data-cgt-step]');
		const submitBtn = app.querySelector('[data-cgt-submit-btn]');
		const firstInput = app.querySelector('[data-cgt-ref-first]');
		const lastInput = app.querySelector('[data-cgt-ref-last]');
		const maxGuests = parseInt(app.dataset.maxGuests || '1', 10);
		const isEdit = app.dataset.editMode === '1';

		function syncPerson1Name() {
			const nameNode = app.querySelector('[data-cgt-person1-name]');
			if (!nameNode) return;
			const full = [
				firstInput ? firstInput.value.trim() : '',
				lastInput ? lastInput.value.trim() : '',
			].filter(Boolean).join(' ');
			nameNode.textContent = full ? full + ' — Vous' : 'Vous (Référent·e)';
		}

		if (firstInput) firstInput.addEventListener('input', syncPerson1Name);
		if (lastInput) lastInput.addEventListener('input', syncPerson1Name);
		syncPerson1Name();

		function reindexCards() {
			if (!list) return;
			const cards = Array.from(list.querySelectorAll('[data-cgt-person-card]'));
			cards.forEach((card, idx) => {
				const num = idx + 1;
				card.dataset.personIndex = String(num);
				const badge = card.querySelector('.cgt-sondages-person__badge');
				if (badge) badge.textContent = '#' + num;
				if (num > 1) {
					const title = card.querySelector('.cgt-sondages-person__title strong');
					if (title) title.textContent = (i18n.personLabel || 'Proche') + ' #' + num;
				}
				card.querySelectorAll('[name]').forEach((input) => {
					const name = input.getAttribute('name') || '';
					input.setAttribute('name', name.replace(/^p\[[^\]]+\]/, 'p[' + num + ']'));
				});
			});

			const count = cards.length;
			if (stepDisplay) {
				if (count === 1) {
					stepDisplay.textContent = i18n.peopleCountOne || '1 personne (vous)';
				} else {
					const tplTxt = i18n.peopleCountMany || '%d personnes (vous + %d)';
					stepDisplay.textContent = tplTxt.replace('%d', count).replace('%d', count - 1);
				}
			}

			stepBtns.forEach((btn) => {
				const delta = parseInt(btn.dataset.cgtStep || '0', 10);
				if (delta < 0) btn.disabled = count <= 1;
				if (delta > 0) btn.disabled = count >= maxGuests;
			});

			if (addBtn) {
				addBtn.disabled = count >= maxGuests;
			}

			if (submitBtn) {
				if (isEdit) {
					submitBtn.textContent = count === 1
						? (i18n.updateSingular || 'Enregistrer les modifications (1 personne)')
						: (i18n.updatePlural || 'Enregistrer les modifications (%d personnes)').replace('%d', count);
				} else {
					submitBtn.textContent = count === 1
						? (i18n.submitSingular || 'Valider l\'inscription (1 personne)')
						: (i18n.submitPlural || 'Valider l\'inscription (%d personnes)').replace('%d', count);
				}
			}
		}

		function addGuest() {
			if (!list || !tpl) return;
			const current = list.querySelectorAll('[data-cgt-person-card]').length;
			if (current >= maxGuests) return;
			const nextIdx = current + 1;
			const html = tpl.innerHTML.replace(/__INDEX__/g, String(nextIdx));
			const wrap = document.createElement('div');
			wrap.innerHTML = html.trim();
			const card = wrap.firstElementChild;
			if (card) {
				list.appendChild(card);
				reindexCards();
			}
		}

		function removeLastGuest() {
			if (!list) return;
			const cards = list.querySelectorAll('[data-cgt-person-card]');
			if (cards.length <= 1) return;
			cards[cards.length - 1].remove();
			reindexCards();
		}

		function copyChoicesFromPerson1(targetCard, triggerBtn) {
			if (!list) return;
			const card1 = list.querySelector('[data-cgt-person-card][data-person-index="1"]');
			if (!card1) return;

			card1.querySelectorAll('[data-field-id]').forEach((srcField) => {
				const fid = srcField.dataset.fieldId;
				const ftype = srcField.dataset.fieldType;
				const destField = targetCard.querySelector('[data-field-id="' + fid + '"]');
				if (!destField) return;

				if (ftype === 'radio') {
					const checked = srcField.querySelector('input[type="radio"]:checked');
					destField.querySelectorAll('input[type="radio"]').forEach((r) => {
						r.checked = checked ? r.value === checked.value : false;
					});
				} else if (ftype === 'checkbox') {
					const vals = Array.from(srcField.querySelectorAll('input[type="checkbox"]:checked')).map((c) => c.value);
					destField.querySelectorAll('input[type="checkbox"]').forEach((c) => {
						c.checked = vals.includes(c.value);
					});
				} else if (ftype === 'select') {
					const srcSel = srcField.querySelector('select');
					const destSel = destField.querySelector('select');
					if (srcSel && destSel) destSel.value = srcSel.value;
				} else {
					const srcInp = srcField.querySelector('input');
					const destInp = destField.querySelector('input');
					if (srcInp && destInp) destInp.value = srcInp.value;
				}
			});

			if (triggerBtn) {
				const orig = triggerBtn.textContent;
				triggerBtn.classList.add('is-flash');
				triggerBtn.textContent = i18n.copiedToast || 'Choix copiés ✓';
				setTimeout(() => {
					triggerBtn.classList.remove('is-flash');
					triggerBtn.textContent = orig;
				}, 1500);
			}
		}

		stepBtns.forEach((btn) => {
			btn.addEventListener('click', () => {
				const delta = parseInt(btn.dataset.cgtStep || '0', 10);
				if (delta > 0) addGuest();
				if (delta < 0) removeLastGuest();
			});
		});

		if (addBtn) {
			addBtn.addEventListener('click', addGuest);
		}

		if (list) {
			list.addEventListener('click', (e) => {
				const removeBtn = e.target.closest('[data-cgt-remove-person]');
				if (removeBtn) {
					const card = removeBtn.closest('[data-cgt-person-card]');
					if (card && card.dataset.personIndex !== '1') {
						card.remove();
						reindexCards();
					}
					return;
				}

				const copyBtn = e.target.closest('[data-cgt-copy-choices]');
				if (copyBtn) {
					const card = copyBtn.closest('[data-cgt-person-card]');
					if (card) copyChoicesFromPerson1(card, copyBtn);
				}
			});
		}

		reindexCards();
	}

	function initDatesApp(app) {
		app.querySelectorAll('[data-cgt-slots-all]').forEach((btn) => {
			btn.addEventListener('click', () => {
				const val = btn.dataset.cgtSlotsAll;
				app.querySelectorAll('.cgt-sondages-slot-row__choices').forEach((group) => {
					const target = group.querySelector('input[type="radio"][value="' + val + '"]');
					if (target) target.checked = true;
				});
			});
		});
	}

	function buildPayload(app, form) {
		const mode = app.dataset.mode;
		const payload = {
			source: 'web',
			cgt_hp_website: (form.querySelector('[name="cgt_hp_website"]') || {}).value || '',
			form_ts: parseInt((form.querySelector('[name="form_ts"]') || {}).value || '0', 10),
			form_sig: (form.querySelector('[name="form_sig"]') || {}).value || '',
			referent: {
				first_name: (form.querySelector('[name="referent[first_name]"]') || {}).value || '',
				last_name: (form.querySelector('[name="referent[last_name]"]') || {}).value || '',
				email: (form.querySelector('[name="referent[email]"]') || {}).value || '',
				phone: (form.querySelector('[name="referent[phone]"]') || {}).value || '',
				syndicat: (form.querySelector('[name="referent[syndicat]"]') || {}).value || '',
				extra: {}
			},
			notes: (form.querySelector('[name="notes"]') || {}).value || ''
		};

		form.querySelectorAll('[name^="referent[extra]["]').forEach((el) => {
			const m = el.name.match(/^referent\[extra\]\[([^\]]+)\]$/);
			if (m) payload.referent.extra[m[1]] = el.value;
		});

		if (mode === 'inscription') {
			payload.participants = [];
			app.querySelectorAll('[data-cgt-person-card]').forEach((card) => {
				const labelInput = card.querySelector('input[name$="[_label]"]');
				const answers = {};
				card.querySelectorAll('[data-field-id]').forEach((f) => {
					const fid = f.dataset.fieldId;
					const ftype = f.dataset.fieldType;
					if (ftype === 'radio') {
						const c = f.querySelector('input[type="radio"]:checked');
						answers[fid] = c ? c.value : '';
					} else if (ftype === 'checkbox') {
						answers[fid] = Array.from(f.querySelectorAll('input[type="checkbox"]:checked')).map((c) => c.value);
					} else {
						const inp = f.querySelector('input, select');
						answers[fid] = inp ? inp.value : '';
					}
				});
				payload.participants.push({
					label: labelInput ? labelInput.value : '',
					answers: answers
				});
			});
		} else if (mode === 'sondage') {
			payload.answers = {};
			form.querySelectorAll('.cgt-sondages-question').forEach((qEl) => {
				const radios = qEl.querySelectorAll('input[type="radio"]');
				const checks = qEl.querySelectorAll('input[type="checkbox"]');
				if (radios.length > 0) {
					const m = radios[0].name.match(/^answers\[([^\]]+)\]$/);
					if (m) {
						const checked = qEl.querySelector('input[type="radio"]:checked');
						payload.answers[m[1]] = checked ? checked.value : '';
					}
				} else if (checks.length > 0) {
					const m = checks[0].name.match(/^answers\[([^\]]+)\]\[\]$/);
					if (m) {
						payload.answers[m[1]] = Array.from(qEl.querySelectorAll('input[type="checkbox"]:checked')).map((c) => c.value);
					}
				} else {
					const inp = qEl.querySelector('input, textarea');
					if (inp) {
						const m = inp.name.match(/^answers\[([^\]]+)\]$/);
						if (m) payload.answers[m[1]] = inp.value;
					}
				}
			});
		} else if (mode === 'dates') {
			payload.slots = {};
			form.querySelectorAll('.cgt-sondages-slot-row__choices').forEach((group) => {
				const checked = group.querySelector('input[type="radio"]:checked');
				const anyRadio = group.querySelector('input[type="radio"]');
				if (anyRadio) {
					const m = anyRadio.name.match(/^slots\[([^\]]+)\]$/);
					if (m) payload.slots[m[1]] = checked ? checked.value : 'no';
				}
			});
		}

		return payload;
	}

	function renderSuccess(app, data) {
		const form = app.querySelector('[data-cgt-form]');
		const box = app.querySelector('[data-cgt-success]');
		if (!box) return;
		if (form) form.hidden = true;

		let html = '<h3 class="cgt-sondages-success__title">✓ ' + escHtml(data.message || 'Enregistré') + '</h3>';

		if (data.summary && data.summary.participants && app.dataset.mode === 'inscription') {
			html += '<p><strong>Participants enregistrés (' + escHtml(data.summary.participant_count) + ') :</strong></p><ul>';
			data.summary.participants.forEach((p) => {
				const vals = Object.values(p.answers || {}).map((v) => Array.isArray(v) ? v.join(', ') : v).filter(Boolean).join(' · ');
				html += '<li><strong>' + escHtml(p.label) + '</strong>' + (vals ? ' — ' + escHtml(vals) : '') + '</li>';
			});
			html += '</ul>';
		}

		if (data.edit_url) {
			html += '<div class="cgt-sondages-edit-box">';
			html += '<strong>Lien personnel pour modifier ou annuler ultérieurement :</strong>';
			html += '<div class="cgt-sondages-edit-box__row">';
			html += '<input type="text" readonly value="' + escHtml(data.edit_url) + '" />';
			html += '<button type="button" class="cgt-btn cgt-btn--subtle" data-cgt-copy-edit-url="' + escHtml(data.edit_url) + '">Copier le lien</button>';
			html += '</div></div>';
		}

		if (data.public_results && data.public_results.questions) {
			html += '<div class="cgt-sondages-results-box"><h4>Résultats en direct (' + escHtml(data.public_results.total_responses) + ' réponse(s))</h4>';
			data.public_results.questions.forEach((q) => {
				if (!q.options || q.options.length === 0) return;
				html += '<p><strong>' + escHtml(q.label) + '</strong></p>';
				q.options.forEach((opt) => {
					html += '<div class="cgt-sondages-res-bar"><div class="cgt-sondages-res-bar__head"><span>' + escHtml(opt.label) + '</span><span>' + escHtml(opt.count) + ' (' + escHtml(opt.percent) + ' %)</span></div>';
					html += '<div class="cgt-sondages-res-bar__track"><div class="cgt-sondages-res-bar__fill" style="width:' + Number(opt.percent) + '%;"></div></div></div>';
				});
			});
			html += '</div>';
		}

		box.innerHTML = html;
		box.hidden = false;
		box.scrollIntoView({ behavior: 'smooth', block: 'start' });

		const copyBtn = box.querySelector('[data-cgt-copy-edit-url]');
		if (copyBtn && navigator.clipboard) {
			copyBtn.addEventListener('click', () => {
				navigator.clipboard.writeText(copyBtn.dataset.cgtCopyEditUrl || '').then(() => {
					copyBtn.textContent = i18n.copiedLink || 'Lien copié !';
				});
			});
		}

		if (data.counts && typeof data.counts.remaining_seats === 'number') {
			const gauge = app.querySelector('[data-cgt-gauge]');
			if (gauge && data.counts.remaining_seats >= 0) {
				gauge.textContent = data.counts.remaining_seats + ' place(s) restante(s)';
			}
		}

		if (app.dataset.mode === 'dates' && data.public_results) {
			setTimeout(() => window.location.reload(), 1400);
		}
	}

	function bindApp(app) {
		const mode = app.dataset.mode;
		if (mode === 'inscription') initInscriptionApp(app);
		if (mode === 'dates') initDatesApp(app);

		const form = app.querySelector('[data-cgt-form]');
		const feedback = app.querySelector('[data-cgt-feedback]');
		const submitBtn = app.querySelector('[data-cgt-submit-btn]');
		const cancelBtn = app.querySelector('[data-cgt-cancel-btn]');
		const slug = app.dataset.slug;
		const isEdit = app.dataset.editMode === '1';
		const editToken = app.dataset.editToken || '';

		if (!form) return;

		function showError(msg) {
			if (!feedback) return;
			feedback.textContent = msg;
			feedback.hidden = false;
			feedback.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
		}

		form.addEventListener('submit', (e) => {
			e.preventDefault();
			if (feedback) feedback.hidden = true;

			if (!form.checkValidity()) {
				form.reportValidity();
				return;
			}

			const payload = buildPayload(app, form);
			if (isEdit) payload.token = editToken;

			const endpoint = (cfg.restBase || '/wp-json/ul-cgt/v1/sondages/') + encodeURIComponent(slug) + '/' + (isEdit ? 'update' : 'submit');
			const origLabel = submitBtn ? submitBtn.textContent : '';
			if (submitBtn) {
				submitBtn.disabled = true;
				submitBtn.textContent = i18n.sending || 'Envoi en cours…';
			}

			fetch(endpoint, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cfg.nonce || ''
				},
				body: JSON.stringify(payload)
			})
				.then((res) => res.json().then((json) => ({ ok: res.ok, json })))
				.then(({ ok, json }) => {
					if (!ok || !json.success) {
						showError(json.message || 'Une erreur est survenue.');
						if (submitBtn) {
							submitBtn.disabled = false;
							submitBtn.textContent = origLabel;
						}
						return;
					}
					renderSuccess(app, json);
				})
				.catch(() => {
					showError(i18n.networkError || 'Erreur réseau.');
					if (submitBtn) {
						submitBtn.disabled = false;
						submitBtn.textContent = origLabel;
					}
				});
		});

		if (cancelBtn && isEdit) {
			cancelBtn.addEventListener('click', () => {
				if (!window.confirm(i18n.confirmCancel || 'Confirmer l\'annulation ?')) {
					return;
				}
				const endpoint = (cfg.restBase || '/wp-json/ul-cgt/v1/sondages/') + encodeURIComponent(slug) + '/cancel';
				cancelBtn.disabled = true;
				fetch(endpoint, {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': cfg.nonce || ''
					},
					body: JSON.stringify({ token: editToken })
				})
					.then((res) => res.json().then((json) => ({ ok: res.ok, json })))
					.then(({ ok, json }) => {
						if (!ok || !json.success) {
							showError(json.message || 'Impossible d\'annuler.');
							cancelBtn.disabled = false;
							return;
						}
						renderSuccess(app, json);
					})
					.catch(() => {
						showError(i18n.networkError || 'Erreur réseau.');
						cancelBtn.disabled = false;
					});
			});
		}
	}

	document.addEventListener('DOMContentLoaded', () => {
		document.querySelectorAll('[data-cgt-sondages-form]').forEach(bindApp);
	});
})();
