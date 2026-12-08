/**
 * Global Upload Policy Controller - Admin Client Scripts
 *
 * Implements the redesigned UI interactions:
 * - Tab switching
 * - Reactive stats & summary strip
 * - Message placeholder chips & live preview
 * - Searchable extension dropdown (Add rule + inline edit)
 * - Extension rules live filter, inline accordion edit, toggle & delete dialog
 * - SVG toggle & size control synchronization
 */

(function() {
	'use strict';

	var app = document.getElementById('gupc-app');
	if (!app) {
		return;
	}

	var cfg = window.gupcConfig || {};
	var rules = Array.isArray(cfg.initialRules) ? cfg.initialRules.slice() : [];
	var openRuleId = null;
	var pendingDeleteId = null;

	var $ = function(s, c) { return (c || document).querySelector(s); };
	var $$ = function(s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };

	function esc(s) {
		return String(s || '').replace(/[&<>"']/g, function(c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function fmt(mb) {
		if (mb >= 1024) {
			return (Math.round((mb / 1024) * 100) / 100) + ' GB';
		}
		if (mb < 1 && mb > 0) {
			return Math.round(mb * 1024) + ' KB';
		}
		return (Math.round(mb * 100) / 100) + ' MB';
	}

	function toast(m) {
		var t = $('#toast');
		if (!t) return;
		t.textContent = m;
		t.classList.add('gupc-toast-show');
		clearTimeout(toast.timer);
		toast.timer = setTimeout(function() {
			t.classList.remove('gupc-toast-show');
		}, 2600);
	}

	/* ── Tab Switching ─────────────────────────────────────────────────── */
	var tabs = $$('.gupc-tab', app);
	function showTab(id) {
		tabs.forEach(function(t) {
			var on = t.id === 't-' + id;
			t.setAttribute('aria-selected', on ? 'true' : 'false');
			t.tabIndex = on ? 0 : -1;
		});
		$$('.gupc-panel', app).forEach(function(p) {
			if (p.id === 'p-' + id) {
				p.removeAttribute('hidden');
			} else {
				p.setAttribute('hidden', '');
			}
		});
		var saveBar = $('#gupcSavebar');
		if (saveBar) {
			if (id === 'plugins') {
				saveBar.setAttribute('hidden', '');
			} else {
				saveBar.removeAttribute('hidden');
			}
		}
		var tabField = $('#gupcTab');
		if (tabField && id !== 'plugins') tabField.value = id;
		if (history.replaceState) {
			var url = new URL(window.location.href);
			url.searchParams.set('tab', id);
			history.replaceState(null, '', url.toString());
		}
	}

	tabs.forEach(function(t, i) {
		t.onclick = function() {
			showTab(t.id.slice(2));
		};
		t.onkeydown = function(e) {
			var n = e.key === 'ArrowRight' ? 1 : (e.key === 'ArrowLeft' ? -1 : 0);
			if (n) {
				var nextTab = tabs[(i + n + tabs.length) % tabs.length];
				nextTab.focus();
				nextTab.click();
			}
		};
	});

	// Check if initial tab set from URL
	var initialTab = app.getAttribute('data-active-tab') || 'general';
	if (initialTab && $('#t-' + initialTab)) {
		showTab(initialTab);
	}

	/* ── Summary & Stats Strip ─────────────────────────────────────────── */
	function updateSummary() {
		var enfCb = $('#enf');
		if (enfCb) {
			var on = enfCb.checked;
			var pill = $('#statusPill');
			var txt  = $('#statusTxt');
			if (pill) {
				pill.className = 'gupc-pill' + (on ? '' : ' off');
			}
			if (txt) {
				txt.textContent = on ? 'Enforcement on' : 'Enforcement off';
			}
		}

		var gv = $('#gv');
		var gu = $('#gu');
		var stLimit = $('#stLimit');
		if (gv && gu && stLimit) {
			stLimit.textContent = gv.value + ' ' + gu.value;
		}

		var activeCount = rules.filter(function(r) { return r.on; }).length;
		var stRules = $('#stRules');
		var ruleCnt = $('#ruleCnt');
		if (stRules) stRules.textContent = activeCount;
		if (ruleCnt) ruleCnt.textContent = rules.length;

		var se = $('#se');
		var stSvg = $('#stSvg');
		if (se && stSvg) {
			stSvg.textContent = se.checked ? 'On' : 'Off';
		}
	}

	$$('#fGeneral input, #fGeneral select').forEach(function(el) {
		el.addEventListener('input', updateSummary);
		el.addEventListener('change', updateSummary);
	});

	/* ── AJAX helper ───────────────────────────────────────────────────── */
	// Sends a POST to admin-ajax.php. Resolves with response.data, rejects with Error(message).
	function ajaxRequest(action, fields) {
		var body = new URLSearchParams();
		body.append('action', action);
		body.append('nonce', cfg.ajaxNonce || '');
		Object.keys(fields || {}).forEach(function(k) {
			body.append(k, fields[k]);
		});
		var fail = function(msg) { return new Error(msg || cfg.errorGeneric || 'An error occurred while processing your request.'); };
		return fetch(cfg.ajaxUrl || window.ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		}).then(function(res) {
			return res.json().catch(function() { return null; });
		}).then(function(json) {
			if (!json || !json.success) {
				throw fail(json && json.data && json.data.message);
			}
			return json.data;
		}, function() {
			throw fail();
		});
	}

	// Replace the in-memory rules with the server's copy and redraw without a page reload.
	function applyRules(next) {
		rules = Array.isArray(next) ? next : rules;
		drawRules();
		syncAddSelect();
	}

	// Keep the "Add extension rule" dropdown in step with the current rules.
	function syncAddSelect() {
		var sel = $('#rx');
		if (!sel) return;
		var used = rules.map(function(r) { return r.ext; });
		Array.prototype.forEach.call(sel.options, function(o) {
			if (!o.value) return;
			var has = used.indexOf(o.value) > -1;
			o.disabled = has;
			o.textContent = '.' + o.value + (has ? ' (rule exists)' : '');
		});
		sel.dispatchEvent(new Event('change'));
	}

	/* ── Extension Rules List & Inline Edit ────────────────────────────── */
	function extSelect(current) {
		var used = rules.map(function(x) { return x.ext; });
		var groups = cfg.standardExts || {};
		var html = '<select name="rule[extension]" required>';
		var found = false;
		Object.keys(groups).forEach(function(g) {
			html += '<optgroup label="' + esc(g) + '">';
			groups[g].forEach(function(x) {
				var isCur = x === current;
				if (isCur) found = true;
				var dis = !isCur && used.indexOf(x) > -1;
				html += '<option value="' + esc(x) + '"' + (isCur ? ' selected' : '') + (dis ? ' disabled' : '') + '>.' + esc(x) + (dis ? ' (rule exists)' : '') + '</option>';
			});
			html += '</optgroup>';
		});
		if (!found && current) {
			html += '<option value="' + esc(current) + '" selected>.' + esc(current) + '</option>';
		}
		return html + '</select>';
	}


	/* ── Searchable extension dropdown ─────────────────────────────────── */
	var comboUid = 0;

	function enhanceSelect(sel) {
		if (!sel || sel.dataset.gupcCombo) return;
		sel.dataset.gupcCombo = '1';
		var uid = ++comboUid;

		var wrap = document.createElement('div');
		wrap.className = 'gupc-combo';
		sel.parentNode.insertBefore(wrap, sel);
		wrap.appendChild(sel);
		sel.classList.add('gupc-combo-native');
		sel.tabIndex = -1;
		sel.setAttribute('aria-hidden', 'true');

		var trigger = document.createElement('button');
		trigger.type = 'button';
		trigger.className = 'gupc-combo-btn';
		trigger.setAttribute('aria-haspopup', 'listbox');
		trigger.setAttribute('aria-expanded', 'false');
		var lblEl = sel.id ? document.querySelector('label[for="' + sel.id + '"]') : null;
		if (lblEl) {
			if (!lblEl.id) lblEl.id = 'gupc-combo-lbl-' + uid;
			trigger.setAttribute('aria-labelledby', lblEl.id);
		}
		wrap.appendChild(trigger);

		var panel = document.createElement('div');
		panel.className = 'gupc-combo-panel';
		panel.hidden = true;
		var search = document.createElement('input');
		search.type = 'text';
		search.className = 'gupc-combo-search';
		search.placeholder = 'Search extension…';
		search.setAttribute('aria-label', 'Search extension');
		search.setAttribute('role', 'combobox');
		search.setAttribute('aria-autocomplete', 'list');
		search.setAttribute('aria-expanded', 'true');
		search.autocomplete = 'off';
		var list = document.createElement('div');
		list.className = 'gupc-combo-list';
		list.id = 'gupc-combo-list-' + uid;
		list.setAttribute('role', 'listbox');
		search.setAttribute('aria-controls', list.id);
		panel.appendChild(search);
		panel.appendChild(list);
		wrap.appendChild(panel);

		var items = [];   // { opt, el }
		var active = -1;

		function buildList() {
			list.innerHTML = '';
			items = [];
			Array.prototype.forEach.call(sel.children, function(node) {
				if (node.tagName === 'OPTGROUP') {
					var h = document.createElement('div');
					h.className = 'gupc-combo-group';
					h.textContent = node.label;
					h.setAttribute('role', 'presentation');
					h.dataset.group = '1';
					list.appendChild(h);
					Array.prototype.forEach.call(node.children, function(o) { addItem(o); });
				} else if (node.tagName === 'OPTION' && node.value !== '') {
					addItem(node);
				}
			});
			var none = document.createElement('div');
			none.className = 'gupc-combo-empty';
			none.textContent = 'No extension found';
			none.hidden = true;
			list.appendChild(none);
		}

		function addItem(o) {
			var el = document.createElement('div');
			el.className = 'gupc-combo-opt' + (o.disabled ? ' is-disabled' : '');
			el.setAttribute('role', 'option');
			el.id = 'gupc-combo-' + uid + '-' + items.length;
			el.textContent = o.textContent;
			el.setAttribute('aria-disabled', o.disabled ? 'true' : 'false');
			el.setAttribute('aria-selected', o.selected && o.value !== '' ? 'true' : 'false');
			el.dataset.search = (o.value + ' ' + o.textContent).toLowerCase();
			el.addEventListener('mousedown', function(e) { e.preventDefault(); });
			el.addEventListener('click', function() { choose(o); });
			list.appendChild(el);
			items.push({ opt: o, el: el });
		}

		function placeholder() {
			var first = sel.querySelector('option[value=""]');
			return first ? first.textContent : 'Select an extension…';
		}

		function syncTrigger() {
			var o = sel.options[sel.selectedIndex];
			var has = o && o.value !== '';
			trigger.textContent = has ? o.textContent : placeholder();
			trigger.classList.toggle('is-placeholder', !has);
		}

		function visibleItems() {
			return items.filter(function(it) { return !it.el.hidden && !it.opt.disabled; });
		}

		function setActive(it) {
			items.forEach(function(x) { x.el.classList.remove('is-active'); });
			if (it) {
				it.el.classList.add('is-active');
				search.setAttribute('aria-activedescendant', it.el.id);
				if (it.el.scrollIntoView) it.el.scrollIntoView({ block: 'nearest' });
			} else {
				search.removeAttribute('aria-activedescendant');
			}
		}

		function filter() {
			var q = search.value.trim().toLowerCase().replace(/^\./, '');
			var any = false;
			items.forEach(function(it) {
				var hit = !q || it.el.dataset.search.indexOf(q) > -1;
				it.el.hidden = !hit;
				if (hit) any = true;
			});
			// Hide group headings that have no visible options.
			var heading = null, headingHas = false;
			Array.prototype.forEach.call(list.children, function(c) {
				if (c.dataset.group) {
					if (heading) heading.hidden = !headingHas;
					heading = c; headingHas = false;
				} else if (c.getAttribute('role') === 'option' && !c.hidden) {
					headingHas = true;
				}
			});
			if (heading) heading.hidden = !headingHas;
			var empty = list.querySelector('.gupc-combo-empty');
			if (empty) empty.hidden = any;
			var v = visibleItems();
			setActive(v.length ? v[0] : null);
		}

		function open() {
			if (sel.disabled) return;
			buildList();
			panel.hidden = false;
			trigger.setAttribute('aria-expanded', 'true');
			search.value = '';
			filter();
			var cur = items.filter(function(it) { return it.opt.selected && it.opt.value !== ''; })[0];
			if (cur) setActive(cur);
			search.focus();
		}

		function close(refocus) {
			if (panel.hidden) return;
			panel.hidden = true;
			trigger.setAttribute('aria-expanded', 'false');
			if (refocus) trigger.focus();
		}

		function choose(o) {
			if (o.disabled) return;
			sel.value = o.value;
			sel.dispatchEvent(new Event('change', { bubbles: true }));
			syncTrigger();
			close(true);
		}

		trigger.addEventListener('click', function() {
			if (panel.hidden) open(); else close(true);
		});
		trigger.addEventListener('keydown', function(e) {
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
				e.preventDefault();
				open();
			}
		});
		search.addEventListener('input', filter);
		search.addEventListener('keydown', function(e) {
			var v = visibleItems();
			var idx = -1;
			v.forEach(function(it, i) { if (it.el.classList.contains('is-active')) idx = i; });
			if (e.key === 'ArrowDown') {
				e.preventDefault();
				if (v.length) setActive(v[(idx + 1) % v.length]);
			} else if (e.key === 'ArrowUp') {
				e.preventDefault();
				if (v.length) setActive(v[(idx - 1 + v.length) % v.length]);
			} else if (e.key === 'Enter') {
				e.preventDefault();
				if (idx > -1) choose(v[idx].opt);
			} else if (e.key === 'Escape') {
				e.preventDefault();
				e.stopPropagation();
				close(true);
			} else if (e.key === 'Tab') {
				close(false);
			}
		});
		document.addEventListener('mousedown', function(e) {
			if (!wrap.contains(e.target)) close(false);
		});
		// Keep the label in sync if the select is changed programmatically or the form resets.
		sel.addEventListener('change', syncTrigger);
		if (sel.form) sel.form.addEventListener('reset', function() { setTimeout(syncTrigger, 0); });
		syncTrigger();
	}

	function enhanceExtensionSelects(root) {
		$$('select[name="rule[extension]"]', root || document).forEach(enhanceSelect);
	}

	function presetFor(r) {
		var presets = cfg.resolutionPresets || {};
		if (!(r.w > 0 || r.h > 0)) return '';
		var key = r.w + 'x' + r.h;
		return Object.prototype.hasOwnProperty.call(presets, key) ? key : 'custom';
	}

	function resolutionSelect(r) {
		var presets = cfg.resolutionPresets || {};
		var cur = presetFor(r);
		var dis = r.blocked ? ' disabled' : '';
		var html = '<select class=\"gupc-res-select err\" name=\"rule[resolution]\"' + dis + '>';
		html += '<option value=\"\"' + (cur === '' ? ' selected' : '') + '>No resolution limit</option>';
		Object.keys(presets).forEach(function(k) {
			html += '<option value=\"' + esc(k) + '\"' + (cur === k ? ' selected' : '') + '>' + esc(presets[k]) + '</option>';
		});
		html += '<option value=\"custom\"' + (cur === 'custom' ? ' selected' : '') + '>Custom\u2026</option></select>';
		html += '<div class=\"gupc-size-group gupc-res-custom\"' + (cur === 'custom' ? '' : ' hidden') + '>' +
			'<input type=\"number\" class=\"erw\" name=\"rule[max_width]\" value=\"' + (r.w > 0 ? r.w : '') + '\" step=\"1\" min=\"1\" max=\"100000\" placeholder=\"Width (px)\" aria-label=\"Maximum width in pixels\"' + (cur === 'custom' && !r.blocked ? '' : ' disabled') + '>' +
			'<input type=\"number\" class=\"erh\" name=\"rule[max_height]\" value=\"' + (r.h > 0 ? r.h : '') + '\" step=\"1\" min=\"1\" max=\"100000\" placeholder=\"Height (px)\" aria-label=\"Maximum height in pixels\"' + (cur === 'custom' && !r.blocked ? '' : ' disabled') + '>' +
			'</div>';
		return html;
	}

	// Show the width/height boxes only when "Custom" is chosen.
	function syncResolutionFields(select, blocked) {
		if (!select) return;
		var wrap = select.parentNode.querySelector('.gupc-res-custom');
		if (!wrap) return;
		var custom = select.value === 'custom' && !blocked;
		if (custom) { wrap.removeAttribute('hidden'); } else { wrap.setAttribute('hidden', ''); }
		$$('input', wrap).forEach(function(inp) { inp.disabled = !custom; });
	}

	function renderRuleRow(r) {
		var resTxt = '';
		if (!r.blocked && (r.w > 0 || r.h > 0)) {
			resTxt = '<br><small>' + (r.w > 0 && r.h > 0 ? 'max ' + r.w + ' \u00d7 ' + r.h + ' px' : (r.w > 0 ? 'max width ' + r.w + ' px' : 'max height ' + r.h + ' px')) + '</small>';
		}
		var sz = r.blocked ? '<span class="gupc-bd gupc-bd-bad">Blocked</span>' : '<b>' + fmt(r.mb) + '</b>' + resTxt;
		var st = r.on
			? '<span class="gupc-bd gupc-bd-ok">Active</span>'
			: '<span class="gupc-bd gupc-bd-n">Disabled</span>';

		var unit = r.mb >= 1024 ? 'GB' : (r.mb < 1 && r.mb > 0 ? 'KB' : 'MB');
		var val = unit === 'GB' ? (r.mb / 1024) : (unit === 'KB' ? Math.round(r.mb * 1024) : r.mb);
		val = Math.round(val * 100) / 100;
		if (!val) { val = 5; unit = 'MB'; }

		var adminPostUrl = cfg.adminPostUrl || 'admin-post.php';
		var saveRuleNonce = cfg.saveRuleNonce || '';

		return '<div class="gupc-rule' + (r.on ? '' : ' gupc-rule-off') + '" role="listitem" data-id="' + esc(r.id) + '">' +
			'<div class="gupc-rr">' +
				'<div class="gupc-c-ext" data-l="Extension"><strong><code>.' + esc(r.ext) + '</code></strong></div>' +
								'<div data-l="Limit">' + sz + '</div>' +
				'<div data-l="Status">' + st + '</div>' +
				'<div class="gupc-c-desc" data-l="Note">' + esc(r.note || '—') + '</div>' +
				'<div class="gupc-row-acts">' +
					'<button class="gupc-btn gupc-btn-sm" type="button" data-a="edit" aria-expanded="' + (openRuleId === r.id) + '">Edit</button>' +
					'<button class="gupc-btn gupc-btn-sm" type="button" data-a="toggle">' + (r.on ? 'Disable' : 'Enable') + '</button>' +
					'<button class="gupc-btn gupc-btn-sm gupc-btn-danger" type="button" data-a="del">Delete</button>' +
				'</div>' +
			'</div>' +
			'<form class="gupc-edit-panel" ' + (openRuleId === r.id ? '' : 'hidden') + ' action="' + esc(adminPostUrl) + '" method="post">' +
				'<input type="hidden" name="action" value="gupc_save_rule">' +
				'<input type="hidden" name="_wpnonce" value="' + esc(saveRuleNonce) + '">' +
				'<input type="hidden" name="rule[id]" value="' + esc(r.id) + '">' +
				'<input type="hidden" name="rule[enabled]" value="' + (r.on ? '1' : '0') + '">' +
				'<div class="gupc-grid2">' +
					'<div><label class="gupc-lbl">File extension *</label>' + extSelect(r.ext) + '</div>' +
					'<div class="gupc-row gupc-row-clean">' +
						'<div><b>Block this extension</b></div>' +
						'<label class="gupc-sw"><span class="gupc-sr">Block</span><input type="checkbox" class="eb" name="rule[blocked]" value="1"' + (r.blocked ? ' checked' : '') + '><i></i></label>' +
					'</div>' +
					'<div><label class="gupc-lbl">Maximum size</label>' +
						'<div class="gupc-size-group">' +
							'<input type="number" class="ev" name="rule[size_value]" value="' + val + '" step="0.01" min="0.01"' + (r.blocked ? ' disabled' : ' required') + '>' +
							'<select class="eu" name="rule[size_unit]"' + (r.blocked ? ' disabled' : '') + '>' +
								'<option value="KB"' + (unit === 'KB' ? ' selected' : '') + '>KB</option>' +
								'<option value="MB"' + (unit === 'MB' ? ' selected' : '') + '>MB</option>' +
								'<option value="GB"' + (unit === 'GB' ? ' selected' : '') + '>GB</option>' +
							'</select>' +
						'</div>' +
					'</div>' +
					'<div><label class="gupc-lbl">Maximum resolution (images only)</label>' + resolutionSelect(r) + '</div>' +
					'<div class="gupc-full"><label class="gupc-lbl">Note</label><input type="text" name="rule[description]" value="' + esc(r.note) + '"></div>' +
				'</div>' +
				'<div class="gupc-edit-actions">' +
					'<button class="gupc-btn gupc-btn-primary" type="submit">Save changes</button>' +
					'<button class="gupc-btn" type="button" data-a="cancel">Cancel</button>' +
				'</div>' +
			'</form>' +
		'</div>';
	}

	function drawRules() {
		var list = $('#list');
		if (!list) return;
		var card = $('#rulesCard');
		if (card) {
			if (rules.length) { card.removeAttribute('hidden'); } else { card.setAttribute('hidden', ''); }
		}

		var qInput = $('#q');
		var fltSelect = $('#flt');
		var q = qInput ? qInput.value.trim().toLowerCase() : '';
		var f = fltSelect ? fltSelect.value : 'all';

		var filtered = rules.filter(function(r) {
			var aliasText = '';
			var hit = !q || ((r.ext || '') + ' ' + aliasText + ' ' + (r.note || '')).toLowerCase().indexOf(q) > -1;
			var matchesFilter = f === 'all' ||
				(f === 'active' && r.on) ||
				(f === 'disabled' && !r.on) ||
				(f === 'blocked' && r.blocked);
			return hit && matchesFilter;
		});

		if (filtered.length) {
			list.innerHTML = '<div class="gupc-rh" aria-hidden="true">' +
				'<div>Extension</div><div>Limit</div><div>Status</div><div>Note</div><div>Actions</div>' +
			'</div>' + filtered.map(renderRuleRow).join('');
		} else {
			list.innerHTML = '<div class="gupc-empty">No rules match. The global default limit applies to every other file type.</div>';
		}

		enhanceExtensionSelects(list);
		updateSummary();
	}

	var qSearch = $('#q');
	var fltDrop = $('#flt');
	if (qSearch) qSearch.oninput = drawRules;
	if (fltDrop) fltDrop.onchange = drawRules;

	// List event delegation: Edit, Cancel, Toggle, Delete
	var listContainer = $('#list');
	if (listContainer) {
		listContainer.addEventListener('click', function(e) {
			var btn = e.target.closest('[data-a]');
			if (!btn) return;

			var ruleEl = btn.closest('.gupc-rule');
			if (!ruleEl) return;
			var id = ruleEl.dataset.id;
			var targetRule = rules.filter(function(x) { return x.id === id; })[0];
			var action = btn.dataset.a;

			if (action === 'edit') {
				openRuleId = openRuleId === id ? null : id;
				drawRules();
				if (openRuleId) {
					var editPanel = $('.gupc-edit-panel:not([hidden])', ruleEl);
					var firstInput = editPanel ? $('input[type=text]', editPanel) : null;
					if (firstInput) firstInput.focus();
				}
			}

			if (action === 'cancel') {
				openRuleId = null;
				drawRules();
			}

			if (action === 'toggle' && targetRule) {
				btn.disabled = true;
				ajaxRequest('gupc_ajax_toggle_rule', { rule_id: id, enabled: targetRule.on ? 0 : 1 })
					.then(function(data) {
						applyRules(data.rules);
						toast(data.message);
					})
					.catch(function(err) {
						btn.disabled = false;
						toast(err.message);
					});
			}

			if (action === 'del') {
				pendingDeleteId = id;
				var dlg = $('#gupc-dlg');
				var dlgTxt = $('#dlgTxt');
				if (dlgTxt && targetRule) {
					dlgTxt.textContent = 'The .' + targetRule.ext + ' rule will be removed and the global default will apply.';
				}
				if (dlg && typeof dlg.showModal === 'function') {
					dlg.showModal();
				} else if (window.confirm(cfg.confirmDeleteRule || 'Delete this rule?')) {
					executeDelete(id);
				}
			}
		});

		// Inline edit form: save over AJAX so the page does not reload.
		listContainer.addEventListener('submit', function(e) {
			var form = e.target.closest('.gupc-edit-panel');
			if (!form) return;
			e.preventDefault();
			if (!form.checkValidity()) {
				form.reportValidity();
				return;
			}
			var fd = new FormData(form);
			var payload = {};
			fd.forEach(function(v, k) {
				if (k !== 'action' && k !== '_wpnonce') payload[k] = v;
			});
			var saveBtn = $('button[type=submit]', form);
			var cancelBtn = $('[data-a=cancel]', form);
			if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Saving…'; }
			if (cancelBtn) cancelBtn.disabled = true;
			ajaxRequest('gupc_ajax_save_rule', payload)
				.then(function(data) {
					openRuleId = null;
					applyRules(data.rules);
					toast(data.message);
				})
				.catch(function(err) {
					if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save changes'; }
					if (cancelBtn) cancelBtn.disabled = false;
					toast(err.message);
				});
		});

		// Block checkbox within inline edit form disables size inputs
		listContainer.addEventListener('change', function(e) {
			if (e.target.classList.contains('err')) {
				syncResolutionFields(e.target, false);
			}
			if (e.target.classList.contains('eb')) {
				var form = e.target.closest('form');
				if (form) {
					var ev = $('.ev', form);
					var eu = $('.eu', form);
					if (ev) { ev.disabled = e.target.checked; ev.required = !e.target.checked; }
					if (eu) eu.disabled = e.target.checked;
					var err = $('.err', form);
					if (err) {
						err.disabled = e.target.checked;
						syncResolutionFields(err, e.target.checked);
					}
				}
			}
		});
	}

	function executeDelete(ruleId) {
		var dlg = $('#gupc-dlg');
		var yes = $('#dYes');
		if (yes) yes.disabled = true;
		ajaxRequest('gupc_ajax_delete_rule', { rule_id: ruleId })
			.then(function(data) {
				if (dlg && dlg.open) dlg.close();
				if (openRuleId === ruleId) openRuleId = null;
				applyRules(data.rules);
				toast(data.message);
			})
			.catch(function(err) {
				toast(err.message);
			})
			.then(function() {
				if (yes) yes.disabled = false;
			});
	}

	// Delete dialog controls: Cancel button, Escape key and a click on the backdrop all abort.
	var dNo = $('#dNo');
	var dYes = $('#dYes');
	var dlgModal = $('#gupc-dlg');
	if (dlgModal) {
		var cancelDelete = function() {
			pendingDeleteId = null;
			if (dlgModal.open) dlgModal.close();
		};
		if (dNo) dNo.onclick = cancelDelete;
		dlgModal.addEventListener('cancel', function() { pendingDeleteId = null; });
		dlgModal.addEventListener('click', function(e) {
			if (e.target !== dlgModal) return;
			var r = dlgModal.getBoundingClientRect();
			var outside = e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
			if (outside) cancelDelete();
		});
		if (dYes) {
			dYes.onclick = function() {
				if (pendingDeleteId) {
					executeDelete(pendingDeleteId);
				}
			};
		}
	}

	// Add Rule Form: Block checkbox toggle
	var rb = $('#rb');
	var rs = $('#rs');
	var ru = $('#ru');
	var addSize = $('#addSize');
	if (rb && rs && ru && addSize) {
		rb.onchange = function() {
			rs.disabled = ru.disabled = this.checked;
			addSize.style.opacity = this.checked ? '0.5' : '1';
			var rr = $('#rr');
			var addRes = $('#addRes');
			if (rr) {
				rr.disabled = this.checked;
				syncResolutionFields(rr, this.checked);
			}
			if (addRes) addRes.style.opacity = this.checked ? '0.5' : '1';
		};
	}

	var addResSelect = $('#rr');
	if (addResSelect) {
		addResSelect.addEventListener('change', function() { syncResolutionFields(addResSelect, rb && rb.checked); });
	}

	// Add Rule Form: save over AJAX so the page does not reload.
	var addForm = $('#fAdd');
	if (addForm) {
		addForm.addEventListener('submit', function(e) {
			e.preventDefault();
			if (!addForm.checkValidity()) {
				addForm.reportValidity();
				return;
			}
			var payload = {};
			new FormData(addForm).forEach(function(v, k) {
				if (k !== 'action' && k !== '_wpnonce' && k !== '_wp_http_referer') payload[k] = v;
			});
			var submitBtn = $('button[type=submit]', addForm);
			var label = submitBtn ? submitBtn.textContent : '';
			if (submitBtn) { submitBtn.disabled = true; submitBtn.textContent = 'Adding…'; }
			ajaxRequest('gupc_ajax_save_rule', payload)
				.then(function(data) {
					addForm.reset();
					if (rb && rb.onchange) rb.onchange.call(rb);
					applyRules(data.rules);
					toast(data.message);
				})
				.catch(function(err) {
					toast(err.message);
				})
				.then(function() {
					if (submitBtn) { submitBtn.disabled = false; submitBtn.textContent = label; }
				});
		});
	}

	/* ── SVG Security Panel Interactions ───────────────────────────────── */
	var se = $('#se');
	var sv = $('#sv');
	var su = $('#su');
	var svgSize = $('#svgSize');
	var svgHint = $('#svgHint');

	function updateSvgState() {
		if (!se) return;
		var on = se.checked;
		if (sv) sv.disabled = !on;
		if (su) su.disabled = !on;
		if (svgSize) svgSize.classList.toggle('gupc-disabled', !on);
		if (svgHint) {
			svgHint.textContent = on ? 'Larger SVGs are rejected.' : 'Turn on SVG uploads to set a limit.';
		}
		updateSummary();
	}

	if (se) {
		se.onchange = updateSvgState;
		updateSvgState();
	}

	// Show the "settings saved" message in view and clear it from the URL so a reload does not repeat it.
	var savedMsg = $('#gupcSaved');
	if (savedMsg) {
		if (savedMsg.scrollIntoView) savedMsg.scrollIntoView({ block: 'nearest' });
		if (history.replaceState) {
			var cleanUrl = new URL(window.location.href);
			cleanUrl.searchParams.delete('gupc_msg');
			history.replaceState(null, '', cleanUrl.toString());
		}
	}

	/* ── Suggested plugins: install from WordPress.org ─────────────────── */
	$$('.gupc-install-plugin', app).forEach(function(btn) {
		btn.addEventListener('click', function() {
			var slug = btn.getAttribute('data-slug');
			if (!slug || btn.disabled || !window.wp || !window.wp.updates) {
				return;
			}
			var original = btn.textContent;
			btn.disabled = true;
			btn.textContent = cfg.pluginInstalling || 'Installing...';

			window.wp.updates.installPlugin({
				slug: slug,
				success: function(response) {
					if (response && response.activateUrl) {
						var link = document.createElement('a');
						link.className = 'gupc-btn gupc-btn-primary';
						link.href = response.activateUrl;
						link.textContent = cfg.pluginActivate || 'Activate plugin';
						btn.parentNode.replaceChild(link, btn);
					} else {
						btn.disabled = false;
						btn.textContent = original;
					}
				},
				error: function() {
					btn.disabled = false;
					btn.textContent = original;
					toast(cfg.pluginFailed || 'Install failed.');
				}
			});
		});
	});

	// Initial render
	enhanceExtensionSelects($('#fAdd'));
	drawRules();
	updateSummary();
})();
