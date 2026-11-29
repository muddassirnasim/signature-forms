/*! Signature Forms – front end */
(function () {
	'use strict';
	var T = (window.ESF && ESF.i18n) || {};
	var SIG_FONT = '"Segoe Script","Snell Roundhand","Brush Script MT","Lucida Handwriting","Apple Chancery",cursive';

	function $$(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
	function fmt(s, v) { return String(s || '').replace(/%(\d\$)?[sd]/, v); }

	/** Shows or clears a field's error and links it to the inputs for screen readers. */
	function setError(field, msg) {
		var el = field.querySelector('.esf-error');
		field.classList.toggle('has-error', !!msg);
		if (el) {
			el.id = el.id || (field.closest('.esf-wrap').id + '-err-' + field.getAttribute('data-field'));
			el.textContent = msg || '';
			el.hidden = !msg;
		}
		$$('input,select,textarea', field).forEach(function (i) {
			if (i.type === 'hidden') return;
			i.setAttribute('aria-invalid', msg ? 'true' : 'false');
			if (el && msg) i.setAttribute('aria-describedby', el.id); else i.removeAttribute('aria-describedby');
		});
	}

	/** Plain-text label of a field, without the required asterisk. */
	function labelOf(field) {
		var all = field.querySelectorAll('.esf-label, .esf-consent-title');
		var l = null;
		for (var i = 0; i < all.length; i++) {
			if (!all[i].closest('.esf-name-prefix')) { l = all[i]; break; }
		}
		return l ? l.textContent.replace(/\*/g, '').replace(/\s+/g, ' ').trim() : '';
	}

	/** Moves the visitor to a field and focuses its first input. */
	function focusField(f) {
		f.scrollIntoView({ behavior: 'smooth', block: 'center' });
		var inp = f.querySelector('input:not([type=hidden]):not([type=file]),select,textarea,button');
		if (inp) setTimeout(function () { inp.focus({ preventScroll: true }); }, 300);
	}

	/* ---------- Values & conditional logic ---------- */
	function fieldValue(form, fid) {
		var els = $$('[name^="esf[' + fid + ']"]', form).filter(function (e) { return !e.disabled; });
		var vals = [];
		els.forEach(function (e) {
			if (e.type === 'checkbox' || e.type === 'radio') { if (e.checked) vals.push(e.value === '1' && e.closest('.esf-field--consent') ? 'checked' : e.value); }
			else if (e.tagName === 'SELECT' && e.multiple) { $$('option', e).forEach(function (o) { if (o.selected) vals.push(o.value); }); }
			else if (/\[prefix\]$/.test(e.name)) { /* skip salutation */ }
			else if (e.value) vals.push(e.value);
		});
		return vals.join(', ');
	}

	function matchRule(actual, op, expected) {
		var a = String(actual || '').trim().toLowerCase(), e = String(expected || '').trim().toLowerCase();
		var list = a.split(',').map(function (x) { return x.trim(); });
		switch (op) {
			case 'is': return a === e || list.indexOf(e) > -1;
			case 'is_not': return !(a === e || list.indexOf(e) > -1);
			case 'contains': return e !== '' && a.indexOf(e) > -1;
			case 'not_contains': return e === '' || a.indexOf(e) === -1;
			case 'starts': return e !== '' && a.indexOf(e) === 0;
			case 'ends': return e !== '' && a.slice(-e.length) === e;
			case 'gt': return a !== '' && !isNaN(a) && !isNaN(e) && parseFloat(a) > parseFloat(e);
			case 'lt': return a !== '' && !isNaN(a) && !isNaN(e) && parseFloat(a) < parseFloat(e);
			case 'empty': return a === '';
			case 'not_empty': return a !== '';
		}
		return false;
	}

	function applyConditions(form) {
		// Loop twice so chained conditions settle.
		for (var pass = 0; pass < 2; pass++) {
			$$('[data-cond]', form).forEach(function (f) {
				var c; try { c = JSON.parse(f.getAttribute('data-cond')); } catch (e) { return; }
				var res = (c.rules || []).map(function (r) { return matchRule(fieldValue(form, r.field), r.op, r.value); });
				var ok = c.logic === 'any' ? res.indexOf(true) > -1 : res.indexOf(false) === -1;
				var show = c.action === 'hide' ? !ok : ok;
				var was = !f.classList.contains('is-cond-hidden');
				f.classList.toggle('is-cond-hidden', !show);
				f.hidden = !show;
				$$('input,select,textarea', f).forEach(function (i) { i.disabled = !show; });
				if (!show && was) setError(f, '');
				if (show && !was) $$('.esf-sig', f).forEach(function (b) { b._pad && b._pad.resize(); });
			});
		}
	}

	/* ---------- Validation ---------- */
	function validateField(field) {
		if (field.classList.contains('is-cond-hidden')) { setError(field, ''); return true; }
		var type = field.getAttribute('data-type');
		var required = field.classList.contains('is-required');
		var msg = '';
		if (type === 'signature') {
			if (required && !field.querySelector('.esf-sig-data').value) msg = T.signature;
		} else if (type === 'consent') {
			if (required && !field.querySelector('input[type=checkbox]').checked) msg = T.consent;
		} else if (type === 'radio' || type === 'checkbox') {
			if (required && !field.querySelector('input:checked')) msg = T.required;
		} else if (type === 'upload') {
			var up = field.querySelector('.esf-upload');
			if (up._err) msg = up._err;
			else if (required && !(up._files && up._files.length)) msg = T.required;
		} else if (type === 'captcha') {
			var tok = field.querySelector('[name="g-recaptcha-response"],[name="h-captcha-response"],[name="cf-turnstile-response"]');
			if (!tok || !tok.value) msg = T.captcha;
		} else {
			$$('input.esf-input,select.esf-input,textarea.esf-input', field).forEach(function (i) {
				if (msg || i.disabled) return;
				var v = (i.value || '').trim();
				if (i.required && !v && !(i.multiple && i.selectedOptions.length)) msg = T.required;
				else if (v && i.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) msg = T.email;
				else if (v && i.type === 'tel' && !/^\+?[0-9\s\-().]{6,20}$/.test(v)) msg = T.phone;
				else if (v && i.type === 'url' && !/^https?:\/\/[^\s.]+\.[^\s]{2,}/i.test(v)) msg = T.url;
				else if (v && i.type === 'number' && isNaN(Number(v))) msg = T.number;
				else if (v && i.minLength > 0 && v.length < i.minLength) msg = fmt(T.minlength, i.minLength);
				else if (v && i.validity && !i.validity.valid) msg = i.validationMessage || T.required;
			});
		}
		setError(field, msg);
		return !msg;
	}

	/** Checks every field on a step. Returns the list of fields that need attention. */
	function validateStep(step) {
		var bad = [];
		$$('.esf-field[data-field], .esf-field--captcha', step).forEach(function (f) {
			if (!validateField(f)) bad.push(f);
		});
		if (bad.length) focusField(bad[0]);
		return bad;
	}

	/* ---------- Signature: draw / type / upload ---------- */
	function initSignature(box, form) {
		var data = box.querySelector('.esf-sig-data'), method = box.querySelector('.esf-sig-method');
		var field = box.closest('.esf-field');
		var values = { draw: '', type: '', upload: '' };
		function commit() {
			var mode = box.getAttribute('data-mode');
			data.value = values[mode] || '';
			method.value = mode;
			if (data.value && field.classList.contains('has-error')) setError(field, '');
			if (!form.querySelector('.esf-field.has-error')) hideMsg(form);
		}

		// Tabs.
		$$('.esf-sig-tab', box).forEach(function (tab) {
			tab.addEventListener('click', function () {
				var mode = tab.getAttribute('data-mode');
				box.setAttribute('data-mode', mode);
				$$('.esf-sig-tab', box).forEach(function (t) { var on = t === tab; t.classList.toggle('is-active', on); t.setAttribute('aria-selected', on); });
				$$('.esf-sig-panel', box).forEach(function (p) { p.hidden = p.getAttribute('data-panel') !== mode; });
				if (mode === 'draw') { var s = box.querySelector('.esf-sig'); s && s._pad && s._pad.resize(); }
				if (mode === 'type') { var ti = box.querySelector('.esf-sig-type-input'); ti && ti.focus(); }
				commit();
			});
		});

		// Draw.
		var sig = box.querySelector('.esf-sig');
		if (sig) {
			var canvas = sig.querySelector('canvas'), undo = sig.querySelector('.esf-sig-undo'), clear = sig.querySelector('.esf-sig-clear');
			var pad = new window.ESFSignaturePad(canvas, {
				color: sig.getAttribute('data-pen') || '#111',
				onChange: function (p) {
					var empty = p.isEmpty();
					values.draw = empty ? '' : p.toDataURL();
					sig.classList.toggle('is-signed', !empty);
					undo.disabled = clear.disabled = !p.strokes.length;
					commit();
				}
			});
			canvas.addEventListener('pointerdown', function () { sig.classList.add('is-drawing'); });
			undo.addEventListener('click', function () { pad.undo(); });
			clear.addEventListener('click', function () { pad.clear(); sig.classList.remove('is-drawing'); });
			sig._pad = pad;
		}

		// Type.
		var ti = box.querySelector('.esf-sig-type-input');
		if (ti) {
			var prev = box.querySelector('.esf-sig-type-preview'), span = prev.querySelector('span');
			span.style.fontFamily = SIG_FONT;
			ti.addEventListener('input', function () {
				var txt = ti.value.trim();
				span.textContent = txt;
				prev.classList.toggle('has-text', !!txt);
				if (!txt) { values.type = ''; commit(); return; }
				var c = document.createElement('canvas'), ctx = c.getContext('2d'), size = 96;
				ctx.font = size + 'px ' + SIG_FONT;
				var w = Math.ceil(ctx.measureText(txt).width) + 60;
				c.width = Math.max(200, w); c.height = Math.round(size * 1.7);
				ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
				ctx.font = size + 'px ' + SIG_FONT;
				ctx.fillStyle = getComputedStyle(prev).color || '#111';
				ctx.textBaseline = 'middle';
				ctx.fillText(txt, 30, c.height / 2);
				values.type = c.toDataURL('image/png');
				commit();
			});
		}

		// Upload.
		var fi = box.querySelector('.esf-sig-file');
		if (fi) {
			var drop = box.querySelector('.esf-sig-drop'), pv = box.querySelector('.esf-sig-upload-preview'), img = pv.querySelector('img');
			function load(file) {
				if (!file || !/^image\/(png|jpe?g)$/.test(file.type)) { setError(field, T.imageOnly); return; }
				if (file.size > 5 * 1024 * 1024) { setError(field, fmt(T.fileSize, 5)); return; }
				var reader = new FileReader();
				reader.onload = function () {
					var im = new Image();
					im.onload = function () {
						var scale = Math.min(1, 1200 / im.width), c = document.createElement('canvas');
						c.width = Math.round(im.width * scale); c.height = Math.round(im.height * scale);
						var ctx = c.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
						ctx.drawImage(im, 0, 0, c.width, c.height);
						values.upload = c.toDataURL('image/png');
						img.src = values.upload; pv.hidden = false; drop.hidden = true;
						commit();
					};
					im.src = reader.result;
				};
				reader.readAsDataURL(file);
			}
			fi.addEventListener('change', function () { load(fi.files[0]); fi.value = ''; });
			['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
			['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-over'); }); });
			drop.addEventListener('drop', function (e) { load(e.dataTransfer.files[0]); });
			pv.querySelector('.esf-sig-remove').addEventListener('click', function () { values.upload = ''; img.removeAttribute('src'); pv.hidden = true; drop.hidden = false; commit(); });
		}

		box._reset = function () {
			values = { draw: '', type: '', upload: '' };
			if (sig) { sig._pad.clear(); sig.classList.remove('is-drawing'); }
			if (ti) { ti.value = ''; ti.dispatchEvent(new Event('input')); }
			var rm = box.querySelector('.esf-sig-remove'); if (rm && !box.querySelector('.esf-sig-upload-preview').hidden) rm.click();
			commit();
		};
	}

	/* ---------- File upload ---------- */
	function initUpload(up) {
		var input = up.querySelector('.esf-upload-input'), list = up.querySelector('.esf-upload-list'), zone = up.querySelector('.esf-upload-zone');
		var exts = (up.getAttribute('data-exts') || '').split(','), maxMb = parseFloat(up.getAttribute('data-max')) || 5, maxN = parseInt(up.getAttribute('data-max-files'), 10) || 1;
		var field = up.closest('.esf-field');
		up._files = [];
		function sync() {
			try { var dt = new DataTransfer(); up._files.forEach(function (f) { dt.items.add(f); }); input.files = dt.files; } catch (e) {}
			list.innerHTML = '';
			up._files.forEach(function (f, i) {
				var li = document.createElement('li');
				li.innerHTML = '<span class="esf-file-ico"></span><span class="esf-file-name"></span><span class="esf-file-size"></span><button type="button" class="esf-file-rm" aria-label="' + (T.remove || 'Remove') + '">×</button>';
				li.querySelector('.esf-file-ico').textContent = (f.name.split('.').pop() || '').toUpperCase().slice(0, 4);
				li.querySelector('.esf-file-name').textContent = f.name;
				li.querySelector('.esf-file-size').textContent = (f.size / 1048576 < 0.1 ? Math.ceil(f.size / 1024) + ' KB' : (f.size / 1048576).toFixed(1) + ' MB');
				li.querySelector('.esf-file-rm').addEventListener('click', function () { up._files.splice(i, 1); up._err = ''; setError(field, ''); sync(); });
				list.appendChild(li);
			});
			zone.hidden = up._files.length >= maxN;
			if (up._files.length && field.classList.contains('has-error')) setError(field, '');
		}
		function add(files) {
			var err = '';
			up._err = '';
			Array.prototype.forEach.call(files, function (f) {
				var ext = (f.name.split('.').pop() || '').toLowerCase();
				if (exts.indexOf(ext) === -1) { err = T.fileType; return; }
				if (f.size > maxMb * 1048576) { err = fmt(T.fileSize, maxMb); return; }
				if (up._files.length >= maxN) { err = fmt(T.fileCount, maxN); return; }
				up._files.push(f);
			});
			sync();
			up._err = err;
			setError(field, err);
		}
		input.addEventListener('change', function () { var fs = Array.prototype.slice.call(input.files); add(fs); });
		['dragenter', 'dragover'].forEach(function (ev) { zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.add('is-over'); }); });
		['dragleave', 'drop'].forEach(function (ev) { zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.remove('is-over'); }); });
		zone.addEventListener('drop', function (e) { add(e.dataTransfer.files); });
		up._reset = function () { up._files = []; up._err = ''; sync(); };
	}

	function hideMsg(form) { var m = form.querySelector('.esf-message'); if (m) m.hidden = true; }

	/* ---------- Form ---------- */
	function initForm(form) {
		var wrap = form.closest('.esf-wrap');
		var steps = $$('.esf-step', form);
		var total = steps.length, cur = 0;
		var btnPrev = form.querySelector('.esf-prev'), btnNext = form.querySelector('.esf-next'), btnSubmit = form.querySelector('.esf-submit');
		var msgBox = form.querySelector('.esf-message');
		form.querySelector('[name=page_url]').value = window.location.href;

		$$('.esf-sigbox', form).forEach(function (b) { initSignature(b, form); });
		$$('.esf-upload', form).forEach(initUpload);

		// Character counters.
		$$('.esf-count', form).forEach(function (c) {
			var i = c.parentNode.querySelector('.esf-input');
			var upd = function () { c.firstChild.textContent = i.value.length; };
			i.addEventListener('input', upd); upd();
		});

		applyConditions(form);
		function onEdit(e) {
			applyConditions(form);
			var f = e.target.closest('.esf-field[data-field]');
			if (f && f.classList.contains('has-error')) validateField(f);
			if (!form.querySelector('.esf-field.has-error')) hideMsg(form);
		}
		form.addEventListener('input', onEdit);
		form.addEventListener('change', onEdit);
		form.addEventListener('focusout', function (e) {
			var f = e.target.closest('.esf-field[data-field]');
			if (f && e.target.value && ['signature', 'upload'].indexOf(f.getAttribute('data-type')) === -1) validateField(f);
		});

		function show(i) {
			steps[cur].hidden = true; steps[cur].classList.remove('is-active');
			cur = i;
			steps[cur].hidden = false; steps[cur].classList.add('is-active');
			btnPrev.hidden = cur === 0;
			btnNext.hidden = cur === total - 1;
			btnSubmit.hidden = cur !== total - 1;
			$$('.esf-steps-nav li', form).forEach(function (li, n) { li.classList.toggle('is-active', n === cur); li.classList.toggle('is-done', n < cur); });
			var fill = form.querySelector('.esf-progress-fill');
			if (fill) {
				fill.style.width = ((cur + 1) / total * 100) + '%';
				form.querySelector('.esf-progress-label').textContent = steps[cur].getAttribute('data-label') || '';
				form.querySelector('.esf-progress-count').textContent = (T.stepOf || 'Step %1$s of %2$s').replace('%1$s', cur + 1).replace('%2$s', total);
			}
			hideMsg(form);
			var top = wrap.getBoundingClientRect().top + window.pageYOffset - 90;
			if (window.pageYOffset > top) window.scrollTo({ top: top, behavior: 'smooth' });
			$$('.esf-sig', steps[cur]).forEach(function (b) { b._pad && b._pad.resize(); });
		}
		if (total > 1) show(0);
		btnNext.addEventListener('click', function () {
			var bad = validateStep(steps[cur]);
			if (!bad.length) { show(cur + 1); return; }
			showMsg(T.fixErrors, 'error', bad);
		});
		btnPrev.addEventListener('click', function () { show(cur - 1); });

		/** Shows a message; with fields, also lists them as links that jump to each one. */
		function showMsg(text, type, fields) {
			msgBox.textContent = '';
			var title = document.createElement('p');
			title.className = 'esf-message-title';
			title.textContent = text;
			msgBox.appendChild(title);
			if (fields && fields.length) {
				var list = document.createElement('ul');
				list.className = 'esf-message-list';
				fields.forEach(function (f) {
					var li = document.createElement('li');
					var a = document.createElement('a');
					a.href = '#' + f.id;
					a.textContent = labelOf(f) || (T.required || 'Required');
					a.addEventListener('click', function (e) { e.preventDefault(); focusField(f); });
					li.appendChild(a);
					list.appendChild(li);
				});
				msgBox.appendChild(list);
			}
			msgBox.className = 'esf-message esf-message--' + type;
			msgBox.hidden = false;
		}

		function v3token() {
			var key = form.getAttribute('data-recaptcha-v3');
			if (!key || !window.grecaptcha) return Promise.resolve();
			return new Promise(function (res) {
				grecaptcha.ready(function () {
					grecaptcha.execute(key, { action: 'submit' }).then(function (t) {
						var i = form.querySelector('[name="g-recaptcha-response"]');
						if (!i) { i = document.createElement('input'); i.type = 'hidden'; i.name = 'g-recaptcha-response'; form.appendChild(i); }
						i.value = t; res();
					}, function () { res(); });
				});
			});
		}

		function post(fd) {
			return fetch(ESF.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function (r) { return r.json().catch(function () { return { success: false, data: {} }; }); });
		}
		function send(retried) {
			return post(new FormData(form)).then(function (res) {
				if (!res.success && res.data && res.data.code === 'nonce' && !retried) {
					var nf = new FormData(); nf.append('action', 'esf_nonce'); nf.append('form_id', form.getAttribute('data-form-id'));
					return post(nf).then(function (n) {
						if (n.success) form.querySelector('[name=_esf_nonce]').value = n.data.nonce;
						return send(true);
					});
				}
				return res;
			});
		}

		function resetCaptcha() {
			try { if (window.grecaptcha && grecaptcha.reset) grecaptcha.reset(); } catch (e) {}
			try { if (window.hcaptcha) hcaptcha.reset(); } catch (e) {}
			try { if (window.turnstile) turnstile.reset(); } catch (e) {}
		}

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			if (form.classList.contains('is-sending')) return;
			applyConditions(form);
			var bad = validateStep(steps[cur]);
			if (bad.length) { showMsg(T.fixErrors, 'error', bad); return; }
			form.classList.add('is-sending');
			btnSubmit.disabled = btnPrev.disabled = true;
			var label = btnSubmit.querySelector('.esf-btn-text'), orig = label.textContent;
			label.textContent = T.sending;
			v3token().then(function () { return send(false); }).then(function (res) {
				if (res.success) {
					var d = res.data || {};
					var ok = wrap.querySelector('.esf-success');
					if (d.redirect && form.getAttribute('data-new-tab') !== '1') {
						ok.querySelector('.esf-success-text').textContent = T.redirecting;
						form.hidden = true; ok.hidden = false;
						window.location.href = d.redirect;
						return;
					}
					if (d.redirect) window.open(d.redirect, '_blank', 'noopener');
					ok.querySelector('.esf-success-text').innerHTML = d.message || '';
					if (form.getAttribute('data-hide-on-success') === '1') form.hidden = true;
					else {
						form.reset();
						$$('.esf-sigbox', form).forEach(function (b) { b._reset && b._reset(); });
						$$('.esf-upload', form).forEach(function (u) { u._reset && u._reset(); });
						applyConditions(form); resetCaptcha();
						if (total > 1) show(0);
					}
					ok.hidden = false; ok.classList.add('is-shown'); ok.focus();
					window.scrollTo({ top: wrap.getBoundingClientRect().top + window.pageYOffset - 90, behavior: 'smooth' });
					return;
				}
				var d2 = res.data || {};
				if (d2.errors) {
					var firstStep = null;
					Object.keys(d2.errors).forEach(function (fid) {
						var f = form.querySelector('.esf-field[data-field="' + fid + '"]') || (fid === '_captcha' ? form.querySelector('.esf-field--captcha') : null);
						if (!f) return;
						setError(f, d2.errors[fid]);
						var st = steps.indexOf(f.closest('.esf-step'));
						if (firstStep === null || st < firstStep) firstStep = st;
					});
					if (firstStep !== null && firstStep !== cur) show(firstStep);
				}
				resetCaptcha();
				var bad2 = Object.keys(d2.errors || {}).map(function (fid) {
					return form.querySelector('.esf-field[data-field="' + fid + '"]');
				}).filter(Boolean);
				showMsg(d2.message || T.error, 'error', bad2);
			}).catch(function () {
				showMsg(T.error, 'error');
			}).then(function () {
				form.classList.remove('is-sending');
				btnSubmit.disabled = btnPrev.disabled = false;
				label.textContent = orig;
			});
		});
	}

	function boot() { $$('form.esf-form').forEach(function (f) { if (!f._esf) { f._esf = 1; initForm(f); } }); }
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
	window.addEventListener('elementor/popup/show', boot);
})();
