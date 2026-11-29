/*! E-Signature Form Builder – builder */
(function ($) {
	'use strict';
	var B = window.ESFBuilder || {};
	var TYPES = B.types || {}, OPS = B.operators || {};
	var $json = $('#esf-fields-json'), $njson = $('#esf-notifications-json');
	var fields = [], notes = [];
	try { fields = JSON.parse($json.val()) || []; } catch (e) { fields = []; }
	try { notes = JSON.parse($njson.val()) || []; } catch (e) { notes = []; }
	var openId = null, dirty = false;

	var DISPLAY = ['section', 'html', 'page_break'];
	var NO_DATA = ['section', 'html', 'page_break'];
	var PLACEHOLDER_TYPES = ['text', 'textarea', 'email', 'phone', 'number', 'url', 'select', 'name', 'address'];
	var DEFAULT_TYPES = ['text', 'textarea', 'email', 'phone', 'number', 'url', 'select', 'radio', 'checkbox', 'date', 'time', 'name', 'hidden'];

	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function uid(type) { return type + '_' + Math.random().toString(36).slice(2, 7); }
	function clone(o) { return JSON.parse(JSON.stringify(o)); }
	function markDirty() { dirty = true; $('.esf-dirty').prop('hidden', false); }
	function dataFields(exceptId) { return fields.filter(function (f) { return NO_DATA.indexOf(f.type) < 0 && f.id !== exceptId; }); }
	function fieldLabel(f) { return (f.label || f.id) + (f.type === 'hidden' ? ' (hidden)' : ''); }
	function opts(list) { return String(list || '').split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean); }

	function defaults(type) {
		var f = { id: uid(type), type: type, label: (TYPES[type] && TYPES[type].label) || type, width: 'full' };
		if (type === 'select' || type === 'radio' || type === 'checkbox') f.options = 'Option 1\nOption 2\nOption 3';
		if (type === 'consent') { f.label = 'Consent'; f.consent_text = 'I agree to the terms and conditions.'; f.required = '1'; }
		if (type === 'signature') { f.label = 'Signature'; f.required = '1'; f.height = '200'; f.pen_color = '#111111'; f.sig_draw = '1'; f.sig_type = '1'; f.sig_upload = '1'; f.description = 'Draw, type or upload your signature.'; }
		if (type === 'html') { f.label = 'Text block'; f.content = '<p>Your text here.</p>'; }
		if (type === 'section') { f.label = 'Section title'; f.subtitle = ''; }
		if (type === 'page_break') { f.label = 'Step 2'; }
		if (type === 'date') { f.date_format = 'd-m-Y'; }
		if (type === 'upload') { f.label = 'Upload document'; f.file_types = 'pdf,jpg,jpeg,png,doc,docx'; f.max_size = '5'; f.max_files = '3'; }
		if (type === 'hidden') { f.label = 'Hidden value'; f['default'] = '{query:utm_source}'; }
		if (type === 'address') { f.show_street = '1'; f.show_line2 = ''; f.show_city = ''; f.show_state = ''; f.show_postal = '1'; f.show_country = ''; }
		if (type === 'name') { f.show_prefix = ''; f.prefix_label = 'Salutation'; f.prefix_options = 'Mr.\nMrs.\nMs.\nMiss\nDr.'; }
		return f;
	}

	/* ---------- Generic controls ---------- */
	function ctlText(o, key, label, help, type, ph) {
		return '<div class="esf-fs"><label>' + esc(label) + '</label><input type="' + (type || 'text') + '" data-key="' + key + '" value="' + esc(o[key]) + '"' + (ph ? ' placeholder="' + esc(ph) + '"' : '') + '>' + (help ? '<p class="description">' + help + '</p>' : '') + '</div>';
	}
	function ctlArea(o, key, label, help, rows, cls) {
		return '<div class="esf-fs esf-fs--full"><label>' + esc(label) + '</label><textarea class="' + (cls || '') + '" rows="' + (rows || 4) + '" data-key="' + key + '">' + esc(o[key]) + '</textarea>' + (help ? '<p class="description">' + help + '</p>' : '') + '</div>';
	}
	function ctlCheck(o, key, label) {
		return '<label class="esf-fs-check"><input type="checkbox" data-key="' + key + '"' + (o[key] ? ' checked' : '') + '> ' + esc(label) + '</label>';
	}
	function ctlSelect(o, key, label, map, full) {
		var h = '<div class="esf-fs' + (full ? ' esf-fs--full' : '') + '">' + (label ? '<label>' + esc(label) + '</label>' : '') + '<select data-key="' + key + '">';
		Object.keys(map).forEach(function (k) { h += '<option value="' + esc(k) + '"' + (String(o[key] || '') === k ? ' selected' : '') + '>' + esc(map[k]) + '</option>'; });
		return h + '</select></div>';
	}
	function sectionHead(t) { return '<div class="esf-fs esf-fs--full esf-fs-head">' + esc(t) + '</div>'; }

	/* ---------- Rules editor (used by fields, routing, notification conditions) ---------- */
	function ruleRow(r, i, exceptId, withTo) {
		var df = dataFields(exceptId), target = null;
		var h = '<div class="esf-rule" data-i="' + i + '">';
		if (withTo) h += '<input type="text" class="esf-rule-to" placeholder="email@example.com, other@example.com" value="' + esc(r.to) + '"><span class="esf-rule-word">if</span>';
		h += '<select class="esf-rule-field"><option value="">— field —</option>';
		df.forEach(function (f) { if (f.id === r.field) target = f; h += '<option value="' + esc(f.id) + '"' + (f.id === r.field ? ' selected' : '') + '>' + esc(fieldLabel(f)) + '</option>'; });
		h += '</select><select class="esf-rule-op">';
		Object.keys(OPS).forEach(function (k) { h += '<option value="' + k + '"' + ((r.op || 'is') === k ? ' selected' : '') + '>' + esc(OPS[k]) + '</option>'; });
		h += '</select>';
		var hideVal = r.op === 'empty' || r.op === 'not_empty';
		var choices = target && (target.type === 'select' || target.type === 'radio' || target.type === 'checkbox') ? opts(target.options) : (target && target.type === 'consent' ? ['checked'] : null);
		if (choices && (r.op === 'is' || r.op === 'is_not' || !r.op)) {
			h += '<select class="esf-rule-value"' + (hideVal ? ' hidden' : '') + '><option value="">— value —</option>';
			choices.forEach(function (c) { h += '<option' + (c === r.value ? ' selected' : '') + '>' + esc(c) + '</option>'; });
			h += '</select>';
		} else {
			h += '<input type="text" class="esf-rule-value" placeholder="value" value="' + esc(r.value) + '"' + (hideVal ? ' hidden' : '') + '>';
		}
		return h + '<button type="button" class="esf-rule-rm" title="Remove">&times;</button></div>';
	}
	function rulesHtml(rules, exceptId, withTo, addLabel) {
		var h = '<div class="esf-rules">';
		(rules || []).forEach(function (r, i) { h += ruleRow(r, i, exceptId, withTo); });
		return h + '<button type="button" class="button esf-rule-add">+ ' + esc(addLabel || 'Add rule') + '</button></div>';
	}
	function readRules($box, withTo) {
		return $box.find('> .esf-rule').map(function () {
			var $r = $(this), o = { field: $r.find('.esf-rule-field').val(), op: $r.find('.esf-rule-op').val(), value: $r.find('.esf-rule-value').val() || '' };
			if (withTo) o.to = $r.find('.esf-rule-to').val();
			return o;
		}).get();
	}

	/* ---------- Field settings ---------- */
	function settingsHtml(f) {
		var t = f.type, h = '<div class="esf-fs-grid">';
		if (t === 'page_break') return h + ctlText(f, 'label', 'Next step name', 'Fields below this break appear on a new step with this name.') + '</div>';
		if (t === 'html') {
			h += ctlArea(f, 'content', 'Content (HTML allowed)', '', 8);
		} else {
			h += ctlText(f, 'label', t === 'section' ? 'Heading' : 'Label');
			if (t === 'section') h += ctlText(f, 'subtitle', 'Subheading');
		}
		if (DISPLAY.indexOf(t) < 0) {
			h += ctlText(f, 'id', 'Field key', 'Merge tag: <code>{' + esc(f.id) + '}</code>');
			if (PLACEHOLDER_TYPES.indexOf(t) > -1) h += ctlText(f, 'placeholder', t === 'select' ? 'Empty option text' : 'Placeholder');
			if (t !== 'hidden') h += ctlSelect(f, 'width', 'Width', { full: 'Full width', half: 'Half (1/2)', third: 'Third (1/3)' });
			if (DEFAULT_TYPES.indexOf(t) > -1) h += ctlText(f, 'default', t === 'hidden' ? 'Value' : 'Default value', 'Tags: <code>{query:param}</code> <code>{user_email}</code> <code>{user_name}</code> <code>{date}</code> <code>{page_title}</code>');
		}
		if (t === 'select' || t === 'radio' || t === 'checkbox') h += ctlArea(f, 'options', 'Options (one per line)', '', 5);
		if (t === 'select') h += '<div class="esf-fs esf-fs--full">' + ctlCheck(f, 'multiple', 'Allow selecting multiple options') + '</div>';
		if (t === 'radio' || t === 'checkbox') h += ctlSelect(f, 'layout', 'Layout', { '': 'Stacked', inline: 'Inline' });
		if (t === 'consent') h += ctlArea(f, 'consent_text', 'Agreement text (HTML links allowed)', '', 5);
		if (t === 'name') {
			h += '<div class="esf-fs esf-fs--full">' + ctlCheck(f, 'show_prefix', 'Show salutation dropdown (Mr., Mrs., …)') + '</div>';
			if (f.show_prefix) { h += ctlText(f, 'prefix_label', 'Salutation label'); h += ctlArea(f, 'prefix_options', 'Salutation options (one per line)', '', 4); }
		}
		if (t === 'address') {
			h += '<div class="esf-fs esf-fs--full"><label>Address parts</label><div class="esf-fs-checks">' +
				ctlCheck(f, 'show_street', 'Street') + ctlCheck(f, 'show_line2', 'Address line 2') + ctlCheck(f, 'show_city', 'City') +
				ctlCheck(f, 'show_state', 'State') + ctlCheck(f, 'show_postal', 'Postal code') + ctlCheck(f, 'show_country', 'Country') + '</div></div>';
		}
		if (t === 'date') {
			h += ctlSelect(f, 'date_format', 'Format in emails, entries & PDF', { 'd-m-Y': 'dd-mm-yyyy (31-12-2026)', 'd/m/Y': 'dd/mm/yyyy', 'm/d/Y': 'mm/dd/yyyy', 'Y-m-d': 'yyyy-mm-dd', 'j F Y': '31 December 2026' });
			h += '<div class="esf-fs esf-fs--full"><div class="esf-fs-checks">' + ctlCheck(f, 'no_future', 'Disallow future dates') + ctlCheck(f, 'no_past', 'Disallow past dates') + '</div></div>';
		}
		if (t === 'number') { h += ctlText(f, 'min', 'Minimum', '', 'number'); h += ctlText(f, 'max', 'Maximum', '', 'number'); }
		if (t === 'text' || t === 'number') { h += ctlText(f, 'prefix', 'Prefix', 'e.g. $ or +65'); h += ctlText(f, 'suffix', 'Suffix', 'e.g. kg or SGD'); }
		if (t === 'text' || t === 'textarea' || t === 'name') { h += ctlText(f, 'minlength', 'Min characters', '', 'number'); h += ctlText(f, 'maxlength', 'Max characters', 'Shows a live counter.', 'number'); }
		if (t === 'textarea') h += ctlText(f, 'rows', 'Rows', '', 'number');
		if (t === 'upload') {
			h += ctlText(f, 'file_types', 'Allowed file types', 'Comma-separated extensions, e.g. pdf,jpg,png,docx');
			h += ctlText(f, 'max_size', 'Max size per file (MB)', '', 'number');
			h += '<div class="esf-fs esf-fs--full">' + ctlCheck(f, 'multiple', 'Allow multiple files') + '</div>';
			if (f.multiple) h += ctlText(f, 'max_files', 'Max number of files', '', 'number');
		}
		if (t === 'signature') {
			h += '<div class="esf-fs esf-fs--full"><label>Signing methods</label><div class="esf-fs-checks">' + ctlCheck(f, 'sig_draw', 'Draw (finger / mouse / stylus)') + ctlCheck(f, 'sig_type', 'Type name') + ctlCheck(f, 'sig_upload', 'Upload image') + '</div></div>';
			h += ctlText(f, 'height', 'Pad height (px)', '', 'number'); h += ctlText(f, 'pen_color', 'Ink colour', '', 'color');
		}
		if (DISPLAY.indexOf(t) < 0 && t !== 'hidden') {
			h += ctlArea(f, 'description', 'Help text (shown under the field)', '', 2);
			h += '<div class="esf-fs esf-fs--full"><div class="esf-fs-checks">' + ctlCheck(f, 'required', 'Required') + (['text', 'email', 'phone', 'number', 'url'].indexOf(t) > -1 ? ctlCheck(f, 'readonly', 'Read-only') : '') + ctlCheck(f, 'hide_label', 'Hide label') + '</div></div>';
		}
		if (t !== 'hidden') h += ctlText(f, 'css_class', 'CSS class', 'Optional, for custom styling.');
		// Conditional logic.
		if (t !== 'hidden') {
			h += sectionHead('Conditional logic');
			h += '<div class="esf-fs esf-fs--full">' + ctlCheck(f, 'cond_enabled', 'Show or hide this field based on other answers') + '</div>';
			if (f.cond_enabled) {
				h += '<div class="esf-fs esf-fs--full esf-cond-line">' +
					'<select data-key="cond_action"><option value="show"' + (f.cond_action !== 'hide' ? ' selected' : '') + '>Show</option><option value="hide"' + (f.cond_action === 'hide' ? ' selected' : '') + '>Hide</option></select>' +
					'<span>this field if</span><select data-key="cond_logic"><option value="all"' + (f.cond_logic !== 'any' ? ' selected' : '') + '>all</option><option value="any"' + (f.cond_logic === 'any' ? ' selected' : '') + '>any</option></select><span>of these rules match:</span></div>';
				h += '<div class="esf-fs esf-fs--full" data-rules="cond_rules">' + rulesHtml(f.cond_rules, f.id, false, 'Add rule') + '</div>';
			}
		}
		return h + '</div>';
	}

	function itemHtml(f) {
		var type = TYPES[f.type] || { label: f.type, icon: 'admin-generic' };
		var title = f.type === 'html' ? (String(f.content || '').replace(/<[^>]+>/g, ' ').trim().slice(0, 70) || 'Text block') : (f.label || '(no label)');
		var badges = '';
		if (f.required && DISPLAY.indexOf(f.type) < 0) badges += '<span class="esf-badge esf-badge--req">Required</span>';
		if (f.cond_enabled && (f.cond_rules || []).length) badges += '<span class="esf-badge esf-badge--logic" title="Conditional logic">Logic</span>';
		if (f.width === 'half' || f.width === 'third') badges += '<span class="esf-badge">' + (f.width === 'half' ? '½' : '⅓') + '</span>';
		return '<li class="esf-item esf-item--' + f.type + (openId === f.id ? ' is-open' : '') + '" data-id="' + esc(f.id) + '">' +
			'<div class="esf-item-head"><span class="esf-handle dashicons dashicons-menu" title="Drag to reorder"></span>' +
			'<span class="esf-item-icon dashicons dashicons-' + esc(type.icon) + '"></span><span class="esf-item-title">' + esc(title) + '</span>' +
			'<span class="esf-item-type">' + esc(type.label) + '</span>' + badges +
			'<span class="esf-item-tools"><button type="button" class="esf-dup" title="Duplicate"><span class="dashicons dashicons-admin-page"></span></button><button type="button" class="esf-del" title="Delete"><span class="dashicons dashicons-trash"></span></button></span></div>' +
			(openId === f.id ? '<div class="esf-item-body">' + settingsHtml(f) + '</div>' : '') + '</li>';
	}

	function render() {
		var html = fields.length ? '<li class="esf-step-sep" aria-hidden="true">Step 1</li>' : '';
		fields.forEach(function (f) { html += itemHtml(f); });
		$('#esf-field-list').html(html);
		$('.esf-canvas-empty').prop('hidden', fields.length > 0);
		sync();
	}
	function sync() { $json.val(JSON.stringify(fields)); $njson.val(JSON.stringify(notes)); $('#esf-note-count').text(notes.length); }
	function find(id) { for (var i = 0; i < fields.length; i++) if (fields[i].id === id) return i; return -1; }

	/* ---------- Notifications ---------- */
	function noteSummary(n) {
		if (n.routing === '1' && (n.routes || []).length) return 'Routing: ' + n.routes.length + ' rule' + (n.routes.length > 1 ? 's' : '') + (n.recipients ? ' · default ' + n.recipients : '');
		var list = String(n.recipients || '').split(/[,;\s]+/).filter(Boolean);
		if (!list.length) return '⚠ No recipients';
		return list.slice(0, 2).join(', ') + (list.length > 2 ? ' + ' + (list.length - 2) + ' more recipient(s)' : '');
	}
	function renderNotes() {
		var h = '';
		notes.forEach(function (n, i) {
			h += '<li class="esf-note' + (n.enabled ? '' : ' is-off') + '" data-i="' + i + '">' +
				'<span class="dashicons dashicons-email-alt"></span><strong class="esf-note-name">' + esc(n.name || 'Notification') + '</strong>' +
				'<span class="esf-note-to">' + esc(noteSummary(n)) + '</span>' +
				(n.cond_enabled === '1' && (n.cond_rules || []).length ? '<span class="esf-badge esf-badge--logic">Conditional</span>' : '') +
				(n.attach_pdf === '1' ? '<span class="esf-badge">PDF</span>' : '') +
				'<label class="esf-toggle esf-note-toggle" title="Enable / disable"><input type="checkbox" class="esf-note-on"' + (n.enabled ? ' checked' : '') + '><span class="esf-toggle-ui"></span></label>' +
				'<span class="esf-note-tools"><button type="button" class="esf-note-edit" title="Edit"><span class="dashicons dashicons-admin-generic"></span></button><button type="button" class="esf-note-dup" title="Duplicate"><span class="dashicons dashicons-admin-page"></span></button><button type="button" class="esf-note-del" title="Delete"><span class="dashicons dashicons-trash"></span></button></span></li>';
		});
		$('#esf-notes').html(h || '<li class="esf-note-empty">No notifications yet. Nobody will be emailed.</li>');
		sync();
	}

	var editing = null, editIndex = -1;
	function emailTags() {
		return dataFields().filter(function (f) { return f.type === 'email' || f.type === 'hidden'; }).map(function (f) { return '{' + f.id + '}'; });
	}
	function tagsBar(target) {
		var tags = ['{all_fields}', '{all_non_empty_fields}', '{form_name}', '{entry_id}', '{name}', '{signature}', '{site_name}', '{date}'];
		dataFields().forEach(function (f) { tags.push('{' + f.id + '}'); });
		return '<div class="esf-tags" data-target="' + target + '"><span>Insert:</span>' + tags.map(function (t) { return '<button type="button" class="esf-tag">' + esc(t) + '</button>'; }).join('') + '</div>';
	}
	function insertMenu(target) {
		var list = emailTags().concat(['{admin_email}']);
		return '<div class="esf-insert"><button type="button" class="esf-insert-btn">+ Insert form fields</button><div class="esf-insert-menu" hidden data-target="' + target + '">' +
			list.map(function (t) { return '<button type="button" class="esf-insert-item">' + esc(t) + '</button>'; }).join('') + '</div></div>';
	}
	function modalBody(n) {
		var h = '';
		h += '<div class="esf-mpanel" data-mpanel="email">' +
			'<div class="esf-mf"><label>Notification name <small>(for your reference)</small></label><input type="text" data-nkey="name" value="' + esc(n.name) + '"></div>' +
			'<div class="esf-mf"><label>Subject</label><input type="text" data-nkey="subject" class="esf-mergeable" value="' + esc(n.subject) + '"></div>' +
			'<div class="esf-mf"><label>Email body (HTML)</label><textarea rows="9" data-nkey="body" class="esf-mergeable code">' + esc(n.body) + '</textarea>' + tagsBar('body') + '</div></div>';
		h += '<div class="esf-mpanel" data-mpanel="recipients" hidden>' +
			'<p class="esf-mhelp">By default the email goes to the recipients below. Turn on email routing to send to different people depending on the answers.</p>' +
			'<div class="esf-seg"><button type="button" data-routing=""' + (n.routing !== '1' ? ' class="is-active"' : '') + '>Default</button><button type="button" data-routing="1"' + (n.routing === '1' ? ' class="is-active"' : '') + '>Email Routing</button></div>' +
			'<div class="esf-mbox"><div class="esf-mf"><div class="esf-mf-row"><label>Recipients <span class="esf-req">*</span> <small>(separate multiple emails with a comma)</small></label>' + insertMenu('recipients') + '</div>' +
			'<textarea rows="3" data-nkey="recipients" placeholder="admin@example.com, manager@example.com, {email}">' + esc(n.recipients) + '</textarea><div class="esf-chips"></div></div>' +
			'<div class="esf-routing"' + (n.routing === '1' ? '' : ' hidden') + '><label class="esf-mlabel">Routing rules</label><p class="esf-mhelp">Each matching rule adds its recipients. If no rule matches, the default recipients above are used.</p><div data-rules="routes">' + rulesHtml(n.routes, null, true, 'Add routing rule') + '</div></div></div></div>';
		h += '<div class="esf-mpanel" data-mpanel="advanced" hidden><div class="esf-mgrid">' +
			'<div class="esf-mf"><label>From name</label><input type="text" data-nkey="from_name" value="' + esc(n.from_name) + '" placeholder="Default from Settings"></div>' +
			'<div class="esf-mf"><label>From email</label><input type="text" data-nkey="from_email" value="' + esc(n.from_email) + '" placeholder="Default from Settings"></div>' +
			'<div class="esf-mf"><div class="esf-mf-row"><label>Reply-To</label>' + insertMenu('reply_to') + '</div><input type="text" data-nkey="reply_to" value="' + esc(n.reply_to) + '" placeholder="{email}"></div>' +
			'<div class="esf-mf"></div>' +
			'<div class="esf-mf"><label>CC</label><input type="text" data-nkey="cc" value="' + esc(n.cc) + '" placeholder="Comma-separated"></div>' +
			'<div class="esf-mf"><label>BCC</label><input type="text" data-nkey="bcc" value="' + esc(n.bcc) + '" placeholder="Comma-separated"></div></div>' +
			'<label class="esf-mlabel">Attachments</label><div class="esf-fs-checks">' +
			'<label class="esf-fs-check"><input type="checkbox" data-nkey="attach_pdf"' + (n.attach_pdf === '1' ? ' checked' : '') + '> PDF of the submission</label>' +
			'<label class="esf-fs-check"><input type="checkbox" data-nkey="attach_sig"' + (n.attach_sig === '1' ? ' checked' : '') + '> Signature image (PNG)</label>' +
			'<label class="esf-fs-check"><input type="checkbox" data-nkey="attach_files"' + (n.attach_files === '1' ? ' checked' : '') + '> Uploaded files</label></div></div>';
		h += '<div class="esf-mpanel" data-mpanel="conditions" hidden>' +
			'<label class="esf-fs-check"><input type="checkbox" data-nkey="cond_enabled"' + (n.cond_enabled === '1' ? ' checked' : '') + '> Only send this email under certain conditions</label>' +
			'<div class="esf-ncond"' + (n.cond_enabled === '1' ? '' : ' hidden') + '><div class="esf-cond-line"><select data-nkey="cond_action"><option value="send"' + (n.cond_action !== 'skip' ? ' selected' : '') + '>Send</option><option value="skip"' + (n.cond_action === 'skip' ? ' selected' : '') + '>Don\'t send</option></select><span>this email if</span><select data-nkey="cond_logic"><option value="all"' + (n.cond_logic !== 'any' ? ' selected' : '') + '>all</option><option value="any"' + (n.cond_logic === 'any' ? ' selected' : '') + '>any</option></select><span>of these rules match:</span></div>' +
			'<div data-rules="cond_rules">' + rulesHtml(n.cond_rules, null, false, 'Add condition') + '</div></div></div>';
		return h;
	}
	function chips() {
		var $m = $('#esf-note-modal'), v = $m.find('[data-nkey=recipients]').val() || '';
		var list = v.split(/[,;\s]+/).filter(Boolean);
		$m.find('.esf-chips').html(list.map(function (e) {
			var ok = /^\{[a-z0-9_]+\}$/.test(e) || /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(e);
			return '<span class="esf-chip' + (ok ? '' : ' is-bad') + '">' + esc(e) + '</span>';
		}).join('') + (list.length ? '<span class="esf-chip-count">' + list.length + ' recipient' + (list.length > 1 ? 's' : '') + '</span>' : ''));
	}
	function openModal(i) {
		editIndex = i;
		editing = i < 0 ? $.extend(clone(B.noteDefaults), { id: 'n' + Math.random().toString(36).slice(2, 8), name: 'Email notification ' + (notes.length + 1), recipients: '' }) : clone(notes[i]);
		var $m = $('#esf-note-modal');
		$('#esf-note-modal-title').text(i < 0 ? 'Add Email Notification' : 'Edit Email Notification');
		$('#esf-note-body').html(modalBody(editing));
		$m.find('.esf-modal-tabs button').removeClass('is-active').first().addClass('is-active');
		$m.prop('hidden', false); $('body').addClass('esf-modal-open');
		chips();
		$m.find('[data-nkey=name]').trigger('focus');
	}
	function closeModal() { $('#esf-note-modal').prop('hidden', true); $('body').removeClass('esf-modal-open'); editing = null; }
	function collectModal() {
		var $m = $('#esf-note-modal');
		$m.find('[data-nkey]').each(function () {
			var k = $(this).data('nkey');
			editing[k] = this.type === 'checkbox' ? (this.checked ? '1' : '') : $(this).val();
		});
		editing.routing = $m.find('.esf-seg .is-active').data('routing') ? '1' : '';
		editing.routes = readRules($m.find('[data-rules=routes] .esf-rules'), true).filter(function (r) { return r.field && r.to; });
		editing.cond_rules = readRules($m.find('[data-rules=cond_rules] .esf-rules'), false).filter(function (r) { return r.field; });
	}

	$(function () {
		render(); renderNotes();

		$('#esf-field-list').sortable({
			handle: '.esf-handle', items: '> .esf-item', axis: 'y', placeholder: 'esf-sort-ph', tolerance: 'pointer',
			update: function () {
				var order = $(this).children('.esf-item').map(function () { return String($(this).data('id')); }).get();
				fields = order.map(function (id) { return fields[find(id)]; });
				markDirty(); render();
			}
		});

		$('.esf-add-field').on('click', function () {
			var f = defaults($(this).data('type'));
			var at = openId ? find(openId) + 1 : fields.length;
			fields.splice(at, 0, f);
			openId = f.id; markDirty(); render();
			var $el = $('.esf-item[data-id="' + f.id + '"]').addClass('is-new');
			$('html,body').animate({ scrollTop: $el.offset().top - 120 }, 250);
			$el.find('[data-key=label],[data-key=content]').first().trigger('focus').trigger('select');
		});

		var $list = $('#esf-field-list');
		$list.on('click', '.esf-item-head', function (e) {
			if ($(e.target).closest('.esf-item-tools,.esf-handle').length) return;
			var id = String($(this).closest('.esf-item').data('id'));
			openId = openId === id ? null : id; render();
		}).on('click', '.esf-del', function () {
			var id = String($(this).closest('.esf-item').data('id'));
			if (!window.confirm('Delete this field?')) return;
			fields.splice(find(id), 1); if (openId === id) openId = null; markDirty(); render();
		}).on('click', '.esf-dup', function () {
			var i = find(String($(this).closest('.esf-item').data('id')));
			var c = clone(fields[i]); c.id = uid(c.type);
			fields.splice(i + 1, 0, c); openId = c.id; markDirty(); render();
		}).on('input change', '[data-key]', function (e) {
			var $li = $(this).closest('.esf-item'), i = find(String($li.data('id'))), key = $(this).data('key');
			var val = this.type === 'checkbox' ? (this.checked ? '1' : '') : this.value;
			if (key === 'id') {
				val = val.toLowerCase().replace(/[^a-z0-9_]/g, '_');
				if (!val || fields.some(function (o, n) { return n !== i && o.id === val; })) { $(this).addClass('esf-invalid'); return; }
				$(this).removeClass('esf-invalid');
				if (this.value !== val) this.value = val;
				openId = val; $li.attr('data-id', val).data('id', val);
			}
			fields[i][key] = val; markDirty(); sync();
			if (key === 'label' || key === 'content') $li.find('.esf-item-title').text(fields[i].type === 'html' ? String(val).replace(/<[^>]+>/g, ' ').trim().slice(0, 70) : val);
			if (e.type === 'change' && ['required', 'width', 'cond_enabled', 'show_prefix', 'multiple'].indexOf(key) > -1) render();
		});

		// Rules editors (fields + notification modal).
		function rulesChanged($rules) {
			var $holder = $rules.closest('[data-rules]'), key = $holder.data('rules');
			if ($holder.closest('#esf-note-modal').length) return; // collected on Apply
			var i = find(String($holder.closest('.esf-item').data('id')));
			fields[i][key] = readRules($rules, false).filter(function (r) { return r.field; });
			markDirty(); sync();
		}
		$(document).on('click', '.esf-rule-add', function () {
			var $rules = $(this).closest('.esf-rules'), withTo = $rules.closest('[data-rules]').data('rules') === 'routes';
			var except = String($rules.closest('.esf-item').data('id') || '');
			$(this).before(ruleRow({ op: 'is' }, $rules.find('.esf-rule').length, except, withTo));
		}).on('click', '.esf-rule-rm', function () {
			var $rules = $(this).closest('.esf-rules'); $(this).closest('.esf-rule').remove(); rulesChanged($rules);
		}).on('change', '.esf-rule-field, .esf-rule-op', function () {
			var $r = $(this).closest('.esf-rule'), $rules = $r.closest('.esf-rules'), withTo = $rules.closest('[data-rules]').data('rules') === 'routes';
			var except = String($rules.closest('.esf-item').data('id') || '');
			var cur = { field: $r.find('.esf-rule-field').val(), op: $r.find('.esf-rule-op').val(), value: $r.find('.esf-rule-value').val(), to: $r.find('.esf-rule-to').val() };
			$r.replaceWith(ruleRow(cur, 0, except, withTo));
			rulesChanged($rules);
		}).on('input change', '.esf-rule-value, .esf-rule-to', function () { rulesChanged($(this).closest('.esf-rules')); });

		// Notifications list.
		$('#esf-add-note').on('click', function () { openModal(-1); });
		$('#esf-notes').on('click', '.esf-note-edit, .esf-note-name, .esf-note-to', function () { openModal($(this).closest('.esf-note').data('i')); })
			.on('click', '.esf-note-dup', function () { var i = $(this).closest('.esf-note').data('i'), c = clone(notes[i]); c.id = 'n' + Math.random().toString(36).slice(2, 8); c.name += ' (copy)'; notes.splice(i + 1, 0, c); markDirty(); renderNotes(); })
			.on('click', '.esf-note-del', function () { if (!window.confirm('Delete this notification?')) return; notes.splice($(this).closest('.esf-note').data('i'), 1); markDirty(); renderNotes(); })
			.on('change', '.esf-note-on', function () { notes[$(this).closest('.esf-note').data('i')].enabled = this.checked ? '1' : ''; markDirty(); renderNotes(); });

		var $m = $('#esf-note-modal');
		$m.on('click', '.esf-modal-tabs button', function () {
			var t = $(this).data('mtab');
			$m.find('.esf-modal-tabs button').removeClass('is-active'); $(this).addClass('is-active');
			$m.find('.esf-mpanel').prop('hidden', true).filter('[data-mpanel="' + t + '"]').prop('hidden', false);
		}).on('click', '.esf-seg button', function () {
			$m.find('.esf-seg button').removeClass('is-active'); $(this).addClass('is-active');
			$m.find('.esf-routing').prop('hidden', !$(this).data('routing'));
		}).on('change', '[data-nkey=cond_enabled]', function () { $m.find('.esf-ncond').prop('hidden', !this.checked); })
			.on('input', '[data-nkey=recipients]', chips)
			.on('click', '.esf-insert-btn', function (e) { e.stopPropagation(); $(this).next().prop('hidden', function (_, h) { return !h; }); })
			.on('click', '.esf-insert-item', function () {
				var target = $(this).parent().data('target'), $t = $m.find('[data-nkey="' + target + '"]'), v = $t.val().trim();
				$t.val(target === 'reply_to' ? $(this).text() : (v ? v.replace(/,\s*$/, '') + ', ' : '') + $(this).text()).trigger('input');
				$(this).parent().prop('hidden', true);
			})
			.on('click', '.esf-modal-x, .esf-modal-cancel', closeModal)
			.on('click', function (e) { if (e.target === this) closeModal(); $m.find('.esf-insert-menu').prop('hidden', true); })
			.on('click', '.esf-modal-save', function () {
				collectModal();
				var hasTo = String(editing.recipients || '').trim() || (editing.routing === '1' && editing.routes.length);
				if (!hasTo) {
					$m.find('.esf-modal-tabs [data-mtab=recipients]').trigger('click');
					$m.find('[data-nkey=recipients]').addClass('esf-invalid').trigger('focus');
					return;
				}
				if (editIndex < 0) notes.push(editing); else notes[editIndex] = editing;
				markDirty(); renderNotes(); closeModal();
			});
		$(document).on('keydown', function (e) { if (e.key === 'Escape' && !$m.prop('hidden')) closeModal(); });

		// Side tabs.
		$('.esf-tab').on('click', function () {
			var t = $(this).data('tab');
			$('.esf-tab').removeClass('is-active'); $(this).addClass('is-active');
			$('.esf-panel').prop('hidden', true).filter('[data-panel="' + t + '"]').prop('hidden', false);
			$('#esf-tab-input').val(t);
			if (window.history.replaceState) { var u = new URL(window.location.href); u.searchParams.set('tab', t); u.searchParams.delete('esf_msg'); window.history.replaceState(null, '', u); }
		});

		// Conditional settings blocks (data-when="name=value").
		function whenUpdate() {
			$('.esf-when').each(function () {
				var p = $(this).data('when').split('='), v = $('[name="esf_settings[' + p[0] + ']"]:checked').val();
				$(this).prop('hidden', v !== p[1]);
			});
		}
		$(document).on('change', '[name="esf_settings[after_submit]"]', whenUpdate); whenUpdate();

		// Merge tags.
		var lastTarget = null;
		$(document).on('focus', '.esf-mergeable', function () { lastTarget = this; });
		$(document).on('click', '.esf-tag', function () {
			var ta = lastTarget && $(lastTarget).is(':visible') ? lastTarget : $(this).closest('.esf-mf, .esf-set-control').find('textarea')[0];
			if (!ta) return;
			var s = ta.selectionStart != null ? ta.selectionStart : ta.value.length, tag = $(this).text();
			ta.value = ta.value.slice(0, s) + tag + ta.value.slice(ta.selectionEnd != null ? ta.selectionEnd : s);
			ta.focus(); ta.selectionStart = ta.selectionEnd = s + tag.length; markDirty();
		});

		$('.esf-color').wpColorPicker({ change: markDirty });
		$('#esf-builder-form').on('change input', '.esf-panel:not([data-panel=fields]) input, .esf-panel select, .esf-panel textarea, .esf-builder-top input, .esf-builder-top select', markDirty);
		$('#esf-builder-form').on('submit', function () { sync(); dirty = false; });
		$(window).on('beforeunload', function () { if (dirty) return 'You have unsaved changes.'; });
		$(document).on('keydown', function (e) { if ((e.metaKey || e.ctrlKey) && e.key === 's') { e.preventDefault(); sync(); dirty = false; $('#esf-builder-form')[0].submit(); } });
		document.querySelectorAll('.esf-copy').forEach(function (c) { c.addEventListener('click', function () { navigator.clipboard && navigator.clipboard.writeText(c.textContent); c.classList.add('is-copied'); setTimeout(function () { c.classList.remove('is-copied'); }, 1200); }); });
	});
})(jQuery);
