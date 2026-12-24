/* FinControl: "Fill sample data with AI" for data-entry forms.
 *
 * Adds a button above every suitable POST form. Clicking it sends only
 * field metadata (name/label/type/options/constraints) to
 * ai_sample_data.php, shows the generated values in a preview modal, and
 * fills the fields the user approves. It never submits the form, and
 * fields that already contain a value are unchecked by default so typed
 * data is not overwritten without an explicit tick.
 */
(function () {
  'use strict';
  var CFG = window.FC_SAMPLE_DATA || {};
  if (!CFG.endpoint) return;

  var SENSITIVE = /password|passwd|secret|token|otp|cvv|\bpin\b|api[_ -]?key|csrf/i;
  var SKIP_TYPES = { hidden: 1, password: 1, file: 1, submit: 1, button: 1, reset: 1, image: 1 };

  function labelFor(el) {
    var text = '';
    if (el.id) {
      var lab = document.querySelector('label[for="' + CSS.escape(el.id) + '"]');
      if (lab) text = lab.textContent;
    }
    if (!text) {
      var wrap = el.closest('.field, div, td, label');
      var l = wrap ? wrap.querySelector('label') : null;
      if (l) text = l.textContent;
    }
    if (!text && el.closest('td')) {
      // Table forms (journal lines): use the column header + row number.
      var td = el.closest('td');
      var table = el.closest('table');
      var idx = Array.prototype.indexOf.call(td.parentNode.children, td);
      var th = table ? table.querySelectorAll('thead th')[idx] : null;
      var row = Array.prototype.indexOf.call(td.parentNode.parentNode.children, td.parentNode) + 1;
      if (th) text = th.textContent + ' (line ' + row + ')';
    }
    text = (text || el.getAttribute('aria-label') || el.placeholder || el.name || '')
      .replace(/\*/g, '').replace(/\s+/g, ' ').trim();
    return text;
  }

  function isEligible(el) {
    if (!el.name || el.disabled || el.readOnly) return false;
    var type = (el.type || 'text').toLowerCase();
    if (SKIP_TYPES[type]) return false;
    if (SENSITIVE.test(el.name) || SENSITIVE.test(labelFor(el))) return false;
    return true;
  }

  // Collect one entry per fillable field. Radio groups collapse to one
  // entry; repeated names (debit[], account_id[]) keep an occurrence index.
  function collectFields(form) {
    var els = form.querySelectorAll('input, select, textarea');
    var entries = [];
    var seenRadio = {};
    var occurrence = {};
    Array.prototype.forEach.call(els, function (el) {
      if (!isEligible(el)) return;
      var type = (el.tagName === 'SELECT') ? 'select'
        : (el.tagName === 'TEXTAREA') ? 'textarea'
        : (el.type || 'text').toLowerCase();
      if (type === 'search') type = 'text';

      if (type === 'radio') {
        if (seenRadio[el.name]) {
          seenRadio[el.name].elements.push(el);
          seenRadio[el.name].meta.options.push({ value: el.value, label: labelFor(el) || el.value });
          return;
        }
      }
      var occ = occurrence[el.name] || 0;
      occurrence[el.name] = occ + 1;

      var meta = {
        key: 'f' + entries.length,
        name: el.name,
        label: labelFor(el),
        type: type,
        required: !!el.required,
        placeholder: el.placeholder || '',
        occurrence: occ
      };
      if (el.min) meta.min = el.min;
      if (el.max) meta.max = el.max;
      if (el.step && el.step !== 'any') meta.step = el.step;
      if (el.maxLength && el.maxLength > 0) meta.maxlength = el.maxLength;

      if (type === 'select') {
        var opts = Array.prototype.map.call(el.options, function (o) {
          return { value: o.value, label: o.textContent.trim() };
        });
        // Entity pickers (account_id, customer_id, ...) list existing
        // records. Send values with generic labels so record names never
        // leave the browser; the preview maps values back to real labels.
        var entityPicker = /(_id|_id\[\])$/.test(el.name) || opts.length > 20;
        meta.options = entityPicker
          ? opts.map(function (o, i) { return { value: o.value, label: o.value === '' ? '' : 'Choice ' + i }; })
          : opts;
        meta._realOptions = opts;
      }
      if (type === 'radio') meta.options = [{ value: el.value, label: labelFor(el) || el.value }];

      var entry = { el: el, elements: [el], meta: meta, current: currentValue(el, type) };
      entries.push(entry);
      if (type === 'radio') seenRadio[el.name] = entry;
    });
    return entries;
  }

  function currentValue(el, type) {
    if (type === 'checkbox') return el.checked ? 'Yes' : '';
    if (type === 'radio') {
      var checked = el.form.querySelector('input[type="radio"][name="' + CSS.escape(el.name) + '"]:checked');
      return checked ? checked.value : '';
    }
    if (type === 'select') {
      var o = el.options[el.selectedIndex];
      return o && o.value !== '' ? o.textContent.trim() : '';
    }
    return (el.value || '').trim();
  }

  function isEffectivelyEmpty(entry) {
    var v = entry.current;
    if (v === '') return true;
    // Journal debit/credit columns start at 0; treat that as empty.
    if (entry.meta.type === 'number' && /^0(\.0+)?$/.test(v)) return true;
    return false;
  }

  function displayValue(entry, value) {
    if (value === '' || value === null || value === undefined) return '(leave empty)';
    if (entry.meta.type === 'checkbox') return value ? 'Yes' : 'No';
    if (entry.meta.type === 'select' && entry.meta._realOptions) {
      for (var i = 0; i < entry.meta._realOptions.length; i++) {
        if (entry.meta._realOptions[i].value === String(value)) {
          return entry.meta._realOptions[i].label;
        }
      }
    }
    return String(value);
  }

  function applyValue(entry, value) {
    var type = entry.meta.type;
    if (value === '' || value === null || value === undefined) return false;
    if (type === 'checkbox') {
      entry.el.checked = !!value;
    } else if (type === 'radio') {
      var hit = false;
      entry.elements.forEach(function (r) {
        r.checked = (r.value === String(value));
        if (r.checked) hit = true;
      });
      if (!hit) return false;
    } else {
      entry.el.value = String(value);
      if (type === 'select' && entry.el.value !== String(value)) return false;
    }
    entry.elements.forEach(function (el) {
      el.dispatchEvent(new Event('input', { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
      el.classList.add('fc-ai-filled');
      setTimeout(function () { el.classList.remove('fc-ai-filled'); }, 4000);
    });
    return true;
  }

  // ---- preview modal ----
  var modal = null;
  function closeModal() {
    if (modal) { modal.remove(); modal = null; }
    document.removeEventListener('keydown', onKey);
  }
  function onKey(e) { if (e.key === 'Escape') closeModal(); }

  function showPreview(form, entries, data, statusEl) {
    closeModal();
    modal = document.createElement('div');
    modal.className = 'fc-ai-overlay';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.setAttribute('aria-label', 'Preview AI sample data');

    var box = document.createElement('div');
    box.className = 'fc-ai-modal';

    var h = document.createElement('h3');
    h.textContent = '✦ Sample data preview';
    box.appendChild(h);

    var note = document.createElement('p');
    note.className = 'fc-ai-note';
    note.textContent = (data.notice || '') +
      ' Nothing is saved yet: tick the fields to fill, then review the form and click Save yourself.' +
      ' Fields that already have a value are unticked.';
    box.appendChild(note);

    var table = document.createElement('table');
    table.className = 'fc-ai-table';
    var thead = document.createElement('thead');
    thead.innerHTML = '<tr><th>Fill</th><th>Field</th><th>Current</th><th>Sample value</th></tr>';
    table.appendChild(thead);
    var tbody = document.createElement('tbody');

    var rows = [];
    entries.forEach(function (entry) {
      var value = data.values ? data.values[entry.meta.key] : undefined;
      if (value === undefined) return;
      var tr = document.createElement('tr');
      var tdCheck = document.createElement('td');
      var check = document.createElement('input');
      check.type = 'checkbox';
      check.checked = isEffectivelyEmpty(entry) && value !== '';
      check.disabled = value === '';
      tdCheck.appendChild(check);
      tr.appendChild(tdCheck);

      var tdLabel = document.createElement('td');
      tdLabel.textContent = entry.meta.label + (entry.meta.required ? ' *' : '');
      tr.appendChild(tdLabel);

      var tdCur = document.createElement('td');
      tdCur.className = 'fc-ai-current';
      tdCur.textContent = entry.current || '—';
      tr.appendChild(tdCur);

      var tdVal = document.createElement('td');
      tdVal.className = 'fc-ai-value';
      tdVal.textContent = displayValue(entry, value);
      tr.appendChild(tdVal);

      tbody.appendChild(tr);
      rows.push({ entry: entry, value: value, check: check });
    });
    table.appendChild(tbody);
    var scroll = document.createElement('div');
    scroll.className = 'fc-ai-scroll';
    scroll.appendChild(table);
    box.appendChild(scroll);

    var actions = document.createElement('div');
    actions.className = 'fc-ai-actions';
    var cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.className = 'btn secondary';
    cancel.textContent = 'Cancel';
    cancel.addEventListener('click', closeModal);
    var fill = document.createElement('button');
    fill.type = 'button';
    fill.className = 'btn';
    fill.textContent = 'Fill selected fields';
    fill.addEventListener('click', function () {
      var n = 0;
      rows.forEach(function (r) {
        if (r.check.checked && applyValue(r.entry, r.value)) n++;
      });
      closeModal();
      statusEl.textContent = n
        ? 'Filled ' + n + ' field' + (n === 1 ? '' : 's') + ' with sample data — review, then click Save yourself.'
        : 'No fields were filled.';
    });
    actions.appendChild(cancel);
    actions.appendChild(fill);
    box.appendChild(actions);

    modal.appendChild(box);
    modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
    document.body.appendChild(modal);
    document.addEventListener('keydown', onKey);
    fill.focus();
  }

  function generate(form, button, statusEl) {
    var entries = collectFields(form);
    if (!entries.length) {
      statusEl.textContent = 'No fillable fields in this form.';
      return;
    }
    var payload = {
      page: document.title.replace(/\s*\|\s*FinControl\s*$/, ''),
      fields: entries.map(function (e) {
        var m = {};
        Object.keys(e.meta).forEach(function (k) {
          if (k.charAt(0) !== '_') m[k] = e.meta[k];
        });
        return m;
      })
    };
    button.disabled = true;
    var oldText = button.textContent;
    button.textContent = '✦ Generating sample data…';
    statusEl.textContent = '';
    fetch(CFG.endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CFG.csrf || '' },
      body: JSON.stringify(payload),
      credentials: 'same-origin'
    }).then(function (res) {
      return res.json().catch(function () { return { error: 'Unexpected response from the server.' }; })
        .then(function (data) { return { ok: res.ok, data: data }; });
    }).then(function (r) {
      if (!r.ok || r.data.error) {
        statusEl.textContent = r.data.error || 'Could not generate sample data.';
        return;
      }
      showPreview(form, entries, r.data, statusEl);
    }).catch(function () {
      statusEl.textContent = 'Could not reach the sample-data service. Check XAMPP is running, then try again.';
    }).finally(function () {
      button.disabled = false;
      button.textContent = oldText;
    });
  }

  function suitableForm(form) {
    if ((form.method || 'get').toLowerCase() !== 'post') return false;
    if (form.hasAttribute('data-no-ai-sample')) return false;
    if (form.closest('td')) return false; // per-row workflow/status forms
    if (/login|logout|delete/i.test(form.action || '')) return false;
    if (form.querySelector('input[type="password"]')) return false;
    return collectFields(form).length >= 2;
  }

  function init() {
    document.querySelectorAll('form').forEach(function (form) {
      if (!suitableForm(form)) return;
      var bar = document.createElement('div');
      bar.className = 'fc-ai-bar';
      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'btn secondary fc-ai-btn';
      button.textContent = '✦ Fill sample data with AI';
      var status = document.createElement('span');
      status.className = 'fc-ai-status';
      status.setAttribute('aria-live', 'polite');
      button.addEventListener('click', function () { generate(form, button, status); });
      bar.appendChild(button);
      bar.appendChild(status);
      form.parentNode.insertBefore(bar, form);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
