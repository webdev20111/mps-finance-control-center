<?php
// Ask FinCon: the side panel behind the "Ask FinCon" button. Included by includes/header.php on every page.
require_once __DIR__ . '/askfincon_lib.php';

if (empty($_SESSION['afc_csrf'])) {
    $_SESSION['afc_csrf'] = bin2hex(random_bytes(16));
}
$afcRole    = afc_user_role($pdo, (int)($_SESSION['user_id'] ?? 0));
$afcCatalog = afc_catalog();
$afcCurrent = '';
if (basename($_SERVER['SCRIPT_NAME']) === 'workbench.php' && isset($_GET['module']) && isset($afcCatalog[$_GET['module']])) {
    $afcCurrent = (string)$_GET['module'];
}
$afcModules = [];
foreach ($afcCatalog as $k => $c) {
    $afcModules[] = ['key' => $k, 'label' => $c[1], 'group' => $c[0]];
}
$afcConfig = [
    'csrf'       => $_SESSION['afc_csrf'],
    'module'     => $afcCurrent,
    'canUse'     => afc_can_use_role($afcRole),
    'modules'    => $afcModules,
    'extractUrl' => $root . '/askfincon_extract',
    'saveUrl'    => $root . '/askfincon_save',
    'moduleUrl'  => $root . '/workbench?module=',
    'settingsUrl' => $root . '/askfincon_settings',
    'isAdmin'    => ($afcRole === 'Admin'),
];
?>
<style>
  .afc-btn { background:#1f3a5b; color:#fff; border:0; border-radius:20px; padding:8px 14px; font-size:14px; cursor:pointer; margin-right:12px; }
  .afc-btn:hover { background:#2b4f7c; }
  #afc-root[hidden] { display:none; }
  #afc-overlay { position:fixed; inset:0; background:rgba(15,25,45,.45); z-index:9998; }
  #afc-drawer { position:fixed; top:0; right:0; bottom:0; width:min(620px,100vw); background:#f7f9fd; z-index:9999; display:flex; flex-direction:column; box-shadow:-6px 0 24px rgba(15,25,45,.25); color:#1b2540; font-size:14px; }
  .afc-head { background:#1f3a5b; color:#fff; padding:14px 16px; display:flex; justify-content:space-between; align-items:center; }
  .afc-head h3 { margin:0; font-size:17px; }
  .afc-head small { opacity:.8; display:block; margin-top:2px; }
  .afc-x { background:transparent; border:0; color:#fff; font-size:22px; cursor:pointer; line-height:1; }
  .afc-body { flex:1; overflow-y:auto; padding:16px; }
  .afc-foot { padding:12px 16px; border-top:1px solid #dde3f0; background:#fff; display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
  .afc-lab { display:block; font-size:12px; font-weight:600; color:#475569; margin:12px 0 4px; }
  #afc-drawer select, #afc-drawer input[type=text], #afc-drawer input[type=date], #afc-drawer textarea { width:100%; box-sizing:border-box; padding:9px; border:1px solid #cbd5e1; border-radius:7px; font:inherit; background:#fff; }
  #afc-text { min-height:150px; resize:vertical; }
  .afc-or { text-align:center; color:#64748b; margin:10px 0 0; font-size:13px; }
  .afc-primary, .afc-ghost { padding:10px 16px; border:0; border-radius:8px; font-size:14px; cursor:pointer; }
  .afc-primary { background:#2f7d4f; color:#fff; } .afc-ghost { background:#e4e9f3; color:#1b2540; }
  .afc-primary:disabled, .afc-ghost:disabled { opacity:.55; cursor:default; }
  .afc-note { background:#eef3ff; border-left:3px solid #4a80d6; padding:8px 10px; margin:0 0 10px; border-radius:6px; }
  .afc-warnbox { background:#fff6e0; border-left:3px solid #e0a100; }
  .afc-err { color:#a32121; } .afc-ok { color:#1d7a49; }
  .afc-rec { background:#fff; border:1px solid #d5dcec; border-radius:10px; padding:12px; margin-bottom:12px; }
  .afc-rec.afc-saved { border-color:#9bd2aa; background:#f3fbf6; }
  .afc-rechead { display:flex; align-items:center; gap:8px; margin-bottom:8px; flex-wrap:wrap; }
  .afc-badge { font-size:12px; padding:2px 8px; border-radius:12px; background:#e5f4ea; color:#1d7a49; }
  .afc-badge.bad { background:#fde8e8; color:#a32121; } .afc-badge.warn { background:#fff1cc; color:#8a5a00; }
  .afc-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:10px; }
  .afc-field label { display:block; font-size:12px; font-weight:600; color:#475569; margin-bottom:3px; }
  .afc-field .afc-msg { font-size:12px; margin-top:3px; }
  .afc-field.bad input, .afc-field.bad select { border-color:#d33; background:#fff5f5; }
  .afc-field.warn input, .afc-field.warn select { border-color:#e0a100; background:#fffaf0; }
  .afc-field.bad .afc-msg { color:#a32121; } .afc-field.warn .afc-msg { color:#8a5a00; }
  .afc-radio { display:block; margin:8px 0; font-size:14px; cursor:pointer; }
  .afc-radio input { margin-right:6px; }
  .afc-iconbtn { background:transparent; border:0; color:#fff; font-size:19px; cursor:pointer; line-height:1; margin-right:8px; }
  /* live fill on the real page form */
  .afc-filling { box-shadow:0 0 0 3px #4a80d6 !important; background:#eef4ff !important; }
  .afc-filled { box-shadow:0 0 0 2px #5fb37e !important; background:#f3fbf6 !important; }
  .afc-tag { font-size:11px; color:#1d7a49; margin-left:6px; font-weight:700; }
  .afc-fillmsg { font-size:12px; margin-top:3px; }
  .afc-fillmsg.bad { color:#a32121; } .afc-fillmsg.warn { color:#8a5a00; }
  #afc-agent-tag { position:fixed; z-index:10000; background:#1f3a5b; color:#fff; border-radius:6px; padding:3px 9px; font-size:12px; pointer-events:none; box-shadow:0 2px 8px rgba(15,25,45,.35); }
  #afc-bar, #afc-queue { position:fixed; left:50%; transform:translateX(-50%); bottom:20px; z-index:10000; background:#1f3a5b; color:#fff; border-radius:12px; padding:10px 14px; display:flex; gap:10px; align-items:center; flex-wrap:wrap; box-shadow:0 6px 24px rgba(15,25,45,.4); max-width:min(760px,94vw); font-size:14px; }
  #afc-bar[hidden], #afc-queue[hidden] { display:none; }
  #afc-queue { bottom:76px; background:#2f7d4f; }
  #afc-bar button, #afc-queue button { border:0; border-radius:7px; padding:6px 12px; cursor:pointer; font-size:13px; background:#e4e9f3; color:#1b2540; }
  @keyframes afc-pulse { 0% { box-shadow:0 0 0 0 rgba(47,125,79,.65); } 100% { box-shadow:0 0 0 14px rgba(47,125,79,0); } }
  .afc-pulse { animation:afc-pulse 1.2s infinite; outline:3px solid #2f7d4f; }
</style>

<div id="afc-root" hidden>
  <div id="afc-overlay"></div>
  <aside id="afc-drawer" role="dialog" aria-label="Ask FinCon">
    <div class="afc-head">
      <div><h3>✦ Ask FinCon</h3><small>Give me data as text or a file. I fill the fields, you check, then save.</small></div>
      <div>
        <button type="button" class="afc-iconbtn" id="afc-gear" aria-label="AI engine settings" title="AI engine settings">&#9881;</button>
        <button type="button" class="afc-x" id="afc-close" aria-label="Close">&times;</button>
      </div>
    </div>

    <div class="afc-body" id="afc-body">
      <div id="afc-step-input">
        <label class="afc-lab" for="afc-module">Where should the data go?</label>
        <select id="afc-module"></select>

        <div id="afc-mode-box">
          <label class="afc-lab">How should I enter the data?</label>
          <label class="afc-radio"><input type="radio" name="afc-mode" id="afc-mode-live" value="live" checked> Fill the form on the page live (you watch, then press Save)</label>
          <label class="afc-radio"><input type="radio" name="afc-mode" id="afc-mode-cards" value="cards"> Show review cards (check several records, then save)</label>
        </div>
        <p class="afc-note" id="afc-live-hint" hidden></p>

        <label class="afc-lab" for="afc-text" id="afc-text-label">Paste or type the data</label>
        <textarea id="afc-text" maxlength="8000" placeholder="Example: New customer Sri Traders, Madurai. GSTIN 33ABCDE1234F1Z5, credit limit 2 lakh, payment terms 30 days, contact Ravi 9876543210."></textarea>
        <div id="afc-file-box">
          <p class="afc-or">or</p>
          <label class="afc-lab" for="afc-file">Upload a file (Excel, Word, CSV or text, up to 2 MB)</label>
          <input type="file" id="afc-file" accept=".xlsx,.docx,.csv,.txt">
        </div>
        <p id="afc-input-msg" style="margin-top:12px"></p>
      </div>
      <div id="afc-step-review" hidden></div>
      <div id="afc-step-settings" hidden>
        <h4 style="margin:0 0 8px">AI engine</h4>
        <p class="afc-note" id="afc-set-note"></p>
        <label class="afc-radio"><input type="radio" name="afc-set-provider" value="ollama"> Ollama (runs on your own computer, private)</label>
        <label class="afc-lab" for="afc-set-ollama">Ollama model</label>
        <input type="text" id="afc-set-ollama" maxlength="80" placeholder="llama3.2">
        <label class="afc-radio" style="margin-top:16px"><input type="radio" name="afc-set-provider" value="gemini"> Gemini (Google cloud)</label>
        <label class="afc-lab" for="afc-set-gemini">Gemini model</label>
        <input type="text" id="afc-set-gemini" maxlength="80" placeholder="gemini-2.5-flash">
        <p class="afc-note afc-warnbox" id="afc-set-key" style="margin-top:12px"></p>
        <p id="afc-set-msg"></p>
      </div>
    </div>

    <div class="afc-foot" id="afc-foot-input">
      <button type="button" class="afc-primary" id="afc-extract">Read the data</button>
      <span style="color:#64748b;font-size:12px">Nothing is saved until you check and press Save.</span>
    </div>
    <div class="afc-foot" id="afc-foot-settings" hidden>
      <button type="button" class="afc-ghost" id="afc-set-back">&larr; Back</button>
      <button type="button" class="afc-primary" id="afc-set-save">Save</button>
      <button type="button" class="afc-ghost" id="afc-set-test">Test connection</button>
    </div>
    <div class="afc-foot" id="afc-foot-review" hidden>
      <button type="button" class="afc-ghost" id="afc-back">&larr; Back</button>
      <button type="button" class="afc-primary" id="afc-save">Save selected</button>
      <button type="button" class="afc-ghost" id="afc-show" hidden>Show in table</button>
    </div>
  </aside>
</div>

<script>
(function () {
  function initAskFinCon() {
  var C = <?= json_encode($afcConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var $ = function (id) { return document.getElementById(id); };
  var openBtn = $('afc-open'), root = $('afc-root');
  if (!openBtn || !root || openBtn.dataset.afcBound) return;
  openBtn.dataset.afcBound = '1';

  var state = { module: '', fields: [], records: [], saved: 0, label: '' };

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text !== undefined) e.textContent = text;     // textContent: never inserts HTML
    return e;
  }

  // module dropdown, grouped
  var sel = $('afc-module');
  var groups = {};
  C.modules.forEach(function (m) {
    if (!groups[m.group]) { groups[m.group] = el('optgroup'); groups[m.group].label = m.group; sel.appendChild(groups[m.group]); }
    var o = el('option', '', m.label); o.value = m.key; groups[m.group].appendChild(o);
  });
  if (C.module) sel.value = C.module;

  function open() { root.hidden = false; }
  function close() {
    root.hidden = true;
    if (state.saved > 0) {                         // show the new rows in the table
      if (C.module && C.module === state.module) { location.reload(); return; }
      state.saved = 0;
    }
  }
  openBtn.addEventListener('click', function () {
    if (!C.canUse) { alert('Your role can read data but cannot add records.'); return; }
    open();
  });
  $('afc-close').addEventListener('click', close);
  $('afc-overlay').addEventListener('click', close);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !root.hidden) close(); });

  function step(name) {
    $('afc-step-input').hidden = (name !== 'input');
    $('afc-foot-input').hidden = (name !== 'input');
    $('afc-step-review').hidden = (name !== 'review');
    $('afc-foot-review').hidden = (name !== 'review');
    $('afc-step-settings').hidden = (name !== 'settings');
    $('afc-foot-settings').hidden = (name !== 'settings');
  }

  function msg(text, cls) { var m = $('afc-input-msg'); m.textContent = text || ''; m.className = cls || ''; }

  // ---------- page context: is there a Create/Edit form on this page that the agent can fill?
  var pageForm = document.getElementById('fc-record-form');
  var pageMode = pageForm ? pageForm.dataset.mode : '';           // 'create' | 'edit' | ''
  var pageModule = pageForm ? pageForm.dataset.module : '';
  var pageRecord = pageForm ? pageForm.dataset.record : '';
  var modeLive = $('afc-mode-live'), modeCards = $('afc-mode-cards');
  var origPlaceholder = $('afc-text').placeholder;

  function isLive() { return pageMode === 'edit' || modeLive.checked; }
  function selectedLabel() { var o = sel.options[sel.selectedIndex]; return o ? o.textContent : ''; }

  function updateModeUI() {
    var editing = (pageMode === 'edit');
    $('afc-mode-box').hidden = editing;                           // edit pages are always live
    $('afc-module').disabled = editing;
    if (editing) sel.value = pageModule;
    $('afc-file-box').hidden = editing;                           // files are only for new records
    var live = isLive();
    $('afc-extract').textContent = live ? (editing ? 'Fill the changes' : 'Fill the form') : 'Read the data';
    var hint = $('afc-live-hint');
    hint.hidden = !live;
    if (editing) {
      hint.textContent = 'You are editing a record. Tell me what to change, for example: "change the phone to 9876543210 and set the credit limit to 2 lakh". I type it into the form, you check it and press Update.';
    } else if (sel.value === pageModule && pageMode === 'create') {
      hint.textContent = 'I will type the values into the form on this page, field by field. Then you check them and press Save.';
    } else {
      hint.textContent = 'I will open ' + selectedLabel() + ' and type the values into its form there. Then you check them and press Save.';
    }
    $('afc-text').placeholder = editing ? 'Example: change the phone to 9876543210 and the credit limit to 2 lakh' : origPlaceholder;
    $('afc-text-label').textContent = editing ? 'What should I change?' : 'Paste or type the data';
  }
  sel.addEventListener('change', updateModeUI);
  modeLive.addEventListener('change', updateModeUI);
  modeCards.addEventListener('change', updateModeUI);
  updateModeUI();
  openBtn.addEventListener('click', updateModeUI);

  // ---------- step 1: read the data
  $('afc-extract').addEventListener('click', function () {
    var live = isLive();
    var editing = (pageMode === 'edit');
    var text = $('afc-text').value.trim();
    var file = editing ? null : $('afc-file').files[0];
    if (!text && !file) { msg(editing ? 'Tell me what to change.' : 'Type or paste some text, or choose a file.', 'afc-err'); return; }
    if (text && file) { msg('Please give either text or a file, not both.', 'afc-err'); return; }
    var fd = new FormData();
    fd.append('module', editing ? pageModule : sel.value);
    if (file) fd.append('file', file); else fd.append('text', text);
    fd.append('mode', editing ? 'edit' : 'create');
    if (editing) fd.append('edit_id', pageRecord);
    if (live) fd.append('live', '1');

    var b = $('afc-extract'); b.disabled = true; msg('Reading the data... this can take a little while.', '');
    fetch(C.extractUrl, { method: 'POST', headers: { 'X-CSRF-Token': C.csrf }, body: fd })
      .then(function (r) { return r.json().catch(function () { return { error: 'Unexpected response from the server.' }; }); })
      .then(function (d) {
        if (!d.ok) { msg(d.error || 'Something went wrong.', 'afc-err'); return; }
        state.module = d.module.key; state.label = d.module.label; state.fields = d.fields; state.records = d.records; state.saved = 0;
        msg('', '');
        if (live) { startLive(d); } else { renderReview(d); }
      })
      .catch(function () { msg('Could not reach the server.', 'afc-err'); })
      .then(function () { b.disabled = false; });
  });

  // ---------- step 2: review
  function recTitle(rec) { return rec.values.party_name || rec.values.title || rec.values.record_no || ''; }

  function renderReview(d) {
    var box = $('afc-step-review'); box.innerHTML = '';
    var bad = 0, warn = 0;
    d.records.forEach(function (r) {
      if (Object.keys(r.errors).length) bad++; else if (Object.keys(r.warnings).length) warn++;
    });
    box.appendChild(el('p', 'afc-note', 'Found ' + d.records.length + ' record(s) for ' + d.module.label + '. ' +
      (bad ? bad + ' need fixing (red). ' : '') + (warn ? warn + ' have something to check (orange). ' : '') +
      'Edit anything that is wrong, then press Save.'));
    d.notes.forEach(function (n) { box.appendChild(el('p', 'afc-note afc-warnbox', n)); });
    var sum = el('p', '', ''); sum.id = 'afc-summary'; box.appendChild(sum);

    d.records.forEach(function (rec, i) { box.appendChild(renderRecord(rec, i)); });
    updateCount();
    $('afc-show').hidden = true;
    step('review');
  }

  // Reconciliation modules: Difference = Book - Statement, linked in both directions on every review card.
  function bindDifference(card) {
    var bk = card.querySelector('input[data-fid="amount"]'), st = card.querySelector('input[data-fid="tax_amount"]'), df = card.querySelector('input[data-fid="p:Difference"]');
    if (!bk || !st || !df) return;
    function num(el) { var s = String(el.value).replace(/[,\u20B9\s]/g, ''); return /^-?\d+(\.\d+)?$/.test(s) ? parseFloat(s) : null; }
    function fmt(x) { return (Math.round(x * 100) / 100).toFixed(2); }
    function clear(el) { var w = el.closest('.afc-field'); if (w) { w.className = 'afc-field'; var m = w.querySelector('.afc-msg'); if (m) m.textContent = ''; } }
    function fromAmounts() {
      var b = num(bk), s = num(st);
      if (b === null && s === null) return;
      df.value = fmt((b || 0) - (s || 0)); clear(df);
    }
    function fromDifference() {
      var d = num(df); if (d === null) return;
      var b = num(bk), s = num(st);
      if (b === null && s === null) return;                       // nothing to work the amounts out from
      if (b === null) { bk.value = fmt(s + d); clear(bk); } else { st.value = fmt(b - d); clear(st); }
    }
    bk.addEventListener('input', fromAmounts);
    st.addEventListener('input', fromAmounts);
    df.addEventListener('input', fromDifference);
  }

  function renderRecord(rec, i) {
    var card = el('div', 'afc-rec'); card.dataset.i = i;
    var hasErr = Object.keys(rec.errors).length > 0, hasWarn = Object.keys(rec.warnings).length > 0;

    var head = el('div', 'afc-rechead');
    var cb = el('input'); cb.type = 'checkbox'; cb.checked = !hasErr && !(rec.flags && rec.flags.duplicate); cb.className = 'afc-pick';
    cb.addEventListener('change', updateCount);
    head.appendChild(cb);
    head.appendChild(el('strong', '', 'Record ' + (i + 1) + (recTitle(rec) ? ' \u00b7 ' + recTitle(rec) : '')));
    var badge = el('span', 'afc-badge' + (hasErr ? ' bad' : hasWarn ? ' warn' : ''), hasErr ? 'Needs fixing' : (rec.flags && rec.flags.duplicate) ? 'Possible duplicate (not selected)' : hasWarn ? 'Please check' : 'Ready');
    badge.className += ' afc-state'; head.appendChild(badge);
    card.appendChild(head);

    if (rec.errors._row) card.appendChild(el('p', 'afc-err', rec.errors._row));

    var grid = el('div', 'afc-grid');
    state.fields.forEach(function (f) {
      var wrap = el('div', 'afc-field'); wrap.dataset.fid = f.id;
      var lab = el('label', '', f.label); wrap.appendChild(lab);
      var inp;
      if (f.type === 'select') {
        inp = el('select');
        f.options.forEach(function (o) { var op = el('option', '', o); op.value = o; inp.appendChild(op); });
      } else {
        inp = el('input'); inp.type = (f.type === 'date') ? 'date' : 'text';
        if (f.type === 'number') inp.setAttribute('inputmode', 'decimal');
      }
      inp.value = rec.values[f.id] || '';
      inp.dataset.fid = f.id;
      wrap.appendChild(inp);
      var m = el('div', 'afc-msg');
      if (rec.errors[f.id]) { wrap.className += ' bad'; m.textContent = rec.errors[f.id]; }
      else if (rec.warnings[f.id]) { wrap.className += ' warn'; m.textContent = rec.warnings[f.id]; }
      wrap.appendChild(m);
      inp.addEventListener('input', function () { wrap.className = 'afc-field'; m.textContent = ''; });
      grid.appendChild(wrap);
    });
    card.appendChild(grid);
    bindDifference(card);
    return card;
  }

  function cards() { return Array.prototype.slice.call($('afc-step-review').querySelectorAll('.afc-rec')); }
  function picked() { return cards().filter(function (c) { return !c.classList.contains('afc-saved') && c.querySelector('.afc-pick').checked; }); }
  function updateCount() {
    var n = picked().length;
    $('afc-save').textContent = 'Save selected (' + n + ')';
    $('afc-save').disabled = (n === 0);
  }

  $('afc-back').addEventListener('click', function () {
    $('afc-text').value = '';
    $('afc-file').value = '';
    msg('', '');
    $('afc-step-review').innerHTML = '';

    var saved = state.saved;
    var savedModule = state.module;
    state = { module: saved > 0 ? savedModule : '', fields: [], records: [], saved: saved, label: '' };
    step('input');
  });

  // ---------- step 3: save
  $('afc-save').addEventListener('click', function () {
    var list = picked();
    if (!list.length) return;
    var recs = list.map(function (c) {
      var v = {};
      Array.prototype.forEach.call(c.querySelectorAll('[data-fid]'), function (i) { if (i.tagName === 'INPUT' || i.tagName === 'SELECT') v[i.dataset.fid] = i.value; });
      return { values: v };
    });
    var b = $('afc-save'); b.disabled = true; b.textContent = 'Saving...';
    fetch(C.saveUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': C.csrf },
      body: JSON.stringify({ module: state.module, records: recs })
    })
    .then(function (r) { return r.json().catch(function () { return { error: 'Unexpected response from the server.' }; }); })
    .then(function (d) {
      if (!d.ok) { $('afc-summary').textContent = d.error || 'Something went wrong.'; $('afc-summary').className = 'afc-err'; return; }
      d.results.forEach(function (res, k) {
        var card = list[k];
        var badge = card.querySelector('.afc-state');
        if (res.ok) {
          card.classList.add('afc-saved');
          Array.prototype.forEach.call(card.querySelectorAll('input,select'), function (i) { i.disabled = true; });
          card.querySelector('.afc-pick').style.display = 'none';
          badge.className = 'afc-badge afc-state'; badge.textContent = 'Saved as ' + res.record_no;
        } else {
          badge.className = 'afc-badge bad afc-state'; badge.textContent = 'Needs fixing';
          Object.keys(res.errors || {}).forEach(function (fid) {
            if (fid === '_row') { var p = el('p', 'afc-err', res.errors._row); card.insertBefore(p, card.querySelector('.afc-grid')); return; }
            var w = card.querySelector('.afc-field[data-fid="' + fid.replace(/"/g, '') + '"]');
            if (w) { w.className = 'afc-field bad'; w.querySelector('.afc-msg').textContent = res.errors[fid]; }
          });
        }
      });
      state.saved += d.saved;
      var s = $('afc-summary');
      s.textContent = 'Saved ' + d.saved + ' of ' + d.total + ' record(s).' + (d.saved < d.total ? ' Fix the red fields and press Save again.' : '');
      s.className = (d.saved === d.total) ? 'afc-ok' : 'afc-err';
      if (state.saved > 0) {
        var show = $('afc-show'); show.hidden = false;
        show.textContent = (C.module && C.module === state.module) ? 'Show in table' : 'Open ' + state.label;
      }
      $('afc-body').scrollTop = 0;
    })
    .catch(function () { $('afc-summary').textContent = 'Could not reach the server.'; $('afc-summary').className = 'afc-err'; })
    .then(function () { updateCount(); });
  });

  $('afc-show').addEventListener('click', function () {
    if (C.module && C.module === state.module) location.reload();
    else location.href = C.moduleUrl + encodeURIComponent(state.module);
  });

  // ====================================================================================
  // LIVE FILL: the agent types the values into the real form on the page, one field at a time.
  // It never presses Save. The person checks the form and presses Save or Update.
  // ====================================================================================
  var agent = { running: false, stop: false, prev: {} };

  function fieldEl(form, fid) {
    var q = (fid.indexOf('p:') === 0)
      ? '[name="payload[' + fid.slice(2).replace(/"/g, '\\"') + ']"]'
      : '[name="' + fid.replace(/"/g, '\\"') + '"]';
    return form.querySelector(q);
  }
  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
  function speedFactor() {
    var s = (typeof window.AFC_FILL_SPEED === 'number') ? window.AFC_FILL_SPEED : 1;        // 0 = instant
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    return (s > 0 && !reduce) ? s : 0;
  }
  function fire(node, type) { node.dispatchEvent(new Event(type, { bubbles: true })); }   // lets the page's own scripts (like Difference) react
  function setVal(node, v) { node.value = v; fire(node, 'input'); fire(node, 'change'); }

  function barEl() {
    var b = $('afc-bar');
    if (!b) { b = el('div'); b.id = 'afc-bar'; b.setAttribute('role', 'status'); document.body.appendChild(b); }
    return b;
  }
  function setBar(text, buttons) {
    var b = barEl(); b.innerHTML = ''; b.hidden = false;
    b.appendChild(el('span', '', text));
    (buttons || []).forEach(function (x) { var bt = el('button', '', x.label); bt.type = 'button'; bt.addEventListener('click', x.fn); b.appendChild(bt); });
  }
  function hideBar() { var b = $('afc-bar'); if (b) b.hidden = true; }
  function agentTag() {
    var t = $('afc-agent-tag');
    if (!t) { t = el('div'); t.id = 'afc-agent-tag'; document.body.appendChild(t); }
    t.hidden = false; return t;
  }
  function moveTag(t, node, label) {
    var r = node.getBoundingClientRect();
    t.textContent = '\u2726 Ask FinCon is filling: ' + label;
    t.style.top = Math.max(8, r.top - 30) + 'px'; t.style.left = Math.max(8, r.left) + 'px';
  }
  function clearFillMarks(form) {
    Array.prototype.forEach.call(form.querySelectorAll('.afc-filled, .afc-filling'), function (n) { n.classList.remove('afc-filled', 'afc-filling'); });
    Array.prototype.forEach.call(form.querySelectorAll('.afc-tag, .afc-fillmsg'), function (n) { n.parentNode.removeChild(n); });
  }
  function assistedInput(form) { return form.querySelector('[name="afc_assisted"]'); }

  async function agentFill(fields, rec, mode, idx, total) {
    var form = $('fc-record-form'); if (!form) return;
    var provided = rec.provided || [];
    var plan = fields.filter(function (f) { return provided.indexOf(f.id) >= 0 && fieldEl(form, f.id); });
    if (!plan.length) { setBar('I could not find any values to fill. Try mentioning field names and values.', [{ label: 'Close', fn: hideBar }]); return; }

    clearFillMarks(form);
    agent.running = true; agent.stop = false; agent.prev = {};
    var speed = speedFactor(), tag = agentTag(), done = 0, failed = 0;
    var prefix = total > 1 ? 'Record ' + idx + ' of ' + total + ': ' : '';
    setBar('\u2726 ' + prefix + 'filling the form...', [{ label: 'Stop', fn: function () { agent.stop = true; } }]);

    for (var i = 0; i < plan.length && !agent.stop; i++) {
      var f = plan[i], inp = fieldEl(form, f.id);
      var val = String(rec.values[f.id] == null ? '' : rec.values[f.id]);
      agent.prev[f.id] = inp.value;
      inp.classList.add('afc-filling');
      if (speed) { inp.scrollIntoView({ block: 'center', behavior: 'smooth' }); await sleep(280 / speed); }
      moveTag(tag, inp, f.label);

      var ok = true;
      if (inp.tagName === 'SELECT') {
        ok = Array.prototype.some.call(inp.options, function (o) { return o.value === val || o.textContent === val; });
        if (ok) { if (speed) await sleep(180 / speed); setVal(inp, val); }
      } else if (inp.type === 'date' || !speed) {
        if (speed) await sleep(180 / speed);
        setVal(inp, val);
      } else {
        for (var c = 1; c <= val.length && !agent.stop; c++) {
          inp.value = val.slice(0, c); fire(inp, 'input');
          await sleep(Math.max(6, Math.min(30, 900 / val.length)) / speed);
        }
        if (agent.stop) { inp.value = agent.prev[f.id]; fire(inp, 'input'); fire(inp, 'change'); inp.classList.remove('afc-filling'); break; }
        setVal(inp, val);
      }
      inp.classList.remove('afc-filling');
      if (!ok) { failed++; continue; }
      inp.classList.add('afc-filled'); done++;

      var wrap = inp.parentNode, lab = wrap ? wrap.querySelector('label') : null;
      if (lab) lab.appendChild(el('span', 'afc-tag', '\u2726 AI'));
      var em = (rec.errors && rec.errors[f.id]) ? ['bad', rec.errors[f.id]] : ((rec.warnings && rec.warnings[f.id]) ? ['warn', rec.warnings[f.id]] : null);
      if (em && wrap) wrap.appendChild(el('div', 'afc-fillmsg ' + em[0], em[1]));
    }

    var stopped = agent.stop;
    agent.running = false; tag.hidden = true;
    var a = assistedInput(form); if (a) a.value = String(form.querySelectorAll('.afc-filled').length);

    var submit = form.querySelector('button[type="submit"]');
    var verb = mode === 'edit' ? 'Update' : 'Save';
    var text = stopped
      ? 'Stopped after ' + done + ' field(s). Finish by hand, or press Undo.'
      : 'Done: ' + (mode === 'edit' ? 'changed ' : 'filled ') + done + ' field(s)' + (failed ? ' (' + failed + ' could not be set)' : '') + '. Check them, then press ' + verb + '.';
    setBar('\u2726 ' + prefix + text, [{ label: 'Undo', fn: function () { undoFill(form); } }, { label: 'Dismiss', fn: hideBar }]);
    if (submit && !stopped) {
      submit.classList.add('afc-pulse');
      submit.addEventListener('click', function () { submit.classList.remove('afc-pulse'); }, { once: true });
      if (speed) submit.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }
  }

  function undoFill(form) {
    Object.keys(agent.prev).forEach(function (fid) { var n = fieldEl(form, fid); if (n) setVal(n, agent.prev[fid]); });
    clearFillMarks(form);
    var a = assistedInput(form); if (a) a.value = '0';
    var submit = form.querySelector('button[type="submit"]'); if (submit) submit.classList.remove('afc-pulse');
    agent.prev = {};
    setBar('Undone: the form is back to how it was.', [{ label: 'Dismiss', fn: hideBar }]);
  }
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && agent.running) agent.stop = true; });

  // ---- several records (from an Excel / CSV file): fill the first, keep the rest for "Fill next"
  var QKEY = 'afc_queue', LKEY = 'afc_live';
  function saveQueue(module, fields, records) {
    try { if (records.length) sessionStorage.setItem(QKEY, JSON.stringify({ module: module, fields: fields, records: records, ts: Date.now() })); else sessionStorage.removeItem(QKEY); } catch (e) {}
  }
  function readQueue() {
    try { var q = JSON.parse(sessionStorage.getItem(QKEY) || 'null'); if (q && q.module && Array.isArray(q.records) && Date.now() - q.ts < 30 * 60 * 1000) return q; } catch (e) {}
    return null;
  }
  function showQueueBar() {
    var q = readQueue(), old = $('afc-queue');
    if (old) old.parentNode.removeChild(old);
    if (!q || q.module !== pageModule || pageMode !== 'create' || !q.records.length) return;
    var b = el('div'); b.id = 'afc-queue';
    b.appendChild(el('span', '', '\u2726 Ask FinCon has ' + q.records.length + ' more record(s) ready.'));
    var next = el('button', '', 'Fill next'), drop = el('button', '', 'Discard');
    next.type = 'button'; drop.type = 'button';
    next.addEventListener('click', function () {
      var rec = q.records.shift(); saveQueue(q.module, q.fields, q.records); showQueueBar();
      agentFill(q.fields, rec, 'create', 1, 1);
    });
    drop.addEventListener('click', function () { saveQueue(q.module, q.fields, []); showQueueBar(); });
    b.appendChild(next); b.appendChild(drop);
    document.body.appendChild(b);
  }

  function runLive(fields, records, mode) {
    var rest = records.slice(1);
    if (mode !== 'edit') { saveQueue(pageModule || state.module, fields, rest); showQueueBar(); }
    agentFill(fields, records[0], mode, 1, records.length);
  }
  function startLive(d) {
    if (!d.records.length) { msg('I could not find any values in that. Try mentioning field names and values.', 'afc-err'); return; }
    var key = d.module.key;
    if (pageMode !== 'edit' && !(pageMode === 'create' && key === pageModule)) {     // open the module the person chose, then fill there
      try { sessionStorage.setItem(LKEY, JSON.stringify({ module: key, fields: d.fields, records: d.records, ts: Date.now() })); }
      catch (e) { msg('Your browser blocked temporary storage, so I cannot open the module for you.', 'afc-err'); return; }
      location.href = C.moduleUrl + encodeURIComponent(key);
      return;
    }
    root.hidden = true;
    runLive(d.fields, d.records, pageMode);
  }
  // after opening a module page for a pending live fill, or when records are waiting in the queue
  (function resumeLive() {
    if (pageMode !== 'create') return;
    var p = null;
    try { p = JSON.parse(sessionStorage.getItem(LKEY) || 'null'); sessionStorage.removeItem(LKEY); } catch (e) {}
    if (p && p.module === pageModule && Array.isArray(p.records) && p.records.length && Date.now() - p.ts < 5 * 60 * 1000) {
      setTimeout(function () { runLive(p.fields, p.records, 'create'); }, 450);
      return;
    }
    showQueueBar();
  })();

  // ====================================================================================
  // SETTINGS: choose the AI engine (Ollama or Gemini). Only an Admin can change it.
  // ====================================================================================
  function setMsgText(text, cls) { var m = $('afc-set-msg'); m.textContent = text || ''; m.className = cls || ''; }
  function provRadios() { return Array.prototype.slice.call(document.querySelectorAll('input[name="afc-set-provider"]')); }
  function loadSettings() {
    setMsgText('Loading...', '');
    fetch(C.settingsUrl, { headers: { 'X-CSRF-Token': C.csrf } })
      .then(function (r) { return r.json().catch(function () { return { error: 'Unexpected response from the server.' }; }); })
      .then(function (d) {
        if (!d.ok) { setMsgText(d.error || 'Could not load the settings.', 'afc-err'); return; }
        provRadios().forEach(function (r) { r.checked = (r.value === d.provider); r.disabled = !d.can_change; });
        $('afc-set-ollama').value = d.ollama_model; $('afc-set-gemini').value = d.gemini_model;
        $('afc-set-ollama').disabled = $('afc-set-gemini').disabled = !d.can_change;
        $('afc-set-save').hidden = $('afc-set-test').hidden = !d.can_change;
        $('afc-set-note').textContent = 'Now using: ' + (d.provider === 'gemini' ? 'Gemini (' + d.gemini_model + ')' : d.provider === 'ollama' ? 'Ollama (' + d.ollama_model + ')' : d.provider) +
          (d.source === 'settings' ? ' (set here).' : ' (from the server settings).') + (d.can_change ? '' : ' Only an Admin can change the AI engine.');
        $('afc-set-key').textContent = d.gemini_key
          ? 'A Gemini API key was found on the server.'
          : 'No Gemini API key found. To use Gemini, set GEMINI_API_KEY on the server, or put it in ai_keys.local.php (the key is never stored in the database).';
        setMsgText('', '');
      })
      .catch(function () { setMsgText('Could not reach the server.', 'afc-err'); });
  }
  function postSettings(body, done) {
    fetch(C.settingsUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': C.csrf }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().catch(function () { return { error: 'Unexpected response from the server.' }; }); })
      .then(done)
      .catch(function () { setMsgText('Could not reach the server.', 'afc-err'); });
  }
  $('afc-gear').addEventListener('click', function () { step('settings'); loadSettings(); });
  $('afc-set-back').addEventListener('click', function () { step('input'); });
  $('afc-set-save').addEventListener('click', function () {
    var chosen = provRadios().filter(function (r) { return r.checked; })[0];
    if (!chosen) { setMsgText('Choose Ollama or Gemini.', 'afc-err'); return; }
    postSettings({ action: 'save', provider: chosen.value, ollama_model: $('afc-set-ollama').value, gemini_model: $('afc-set-gemini').value }, function (d) {
      if (d.saved) { setMsgText('Saved. Ask FinCon now uses ' + d.provider + '.', 'afc-ok'); loadSettingsQuiet(d); } else { setMsgText(d.error || 'Could not save.', 'afc-err'); }
    });
  });
  function loadSettingsQuiet(d) {
    $('afc-set-note').textContent = 'Now using: ' + (d.provider === 'gemini' ? 'Gemini (' + d.gemini_model + ')' : 'Ollama (' + d.ollama_model + ')') + ' (set here).';
  }
  $('afc-set-test').addEventListener('click', function () {
    var b = $('afc-set-test'); b.disabled = true; setMsgText('Testing the connection...', '');
    postSettings({ action: 'test' }, function (d) {
      b.disabled = false;
      if (!d.ok) { setMsgText(d.error || 'The test could not run.', 'afc-err'); return; }
      var t = d.test;
      setMsgText(t.ok ? 'Connected: ' + t.provider + ' / ' + t.model + ' answered in ' + t.ms + ' ms.' : 'Not working: ' + t.provider + ' / ' + t.model + ': ' + t.error, t.ok ? 'afc-ok' : 'afc-err');
    });
  });
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAskFinCon);
  } else {
    initAskFinCon();
  }
})();
</script>
