<?php
// AI Assistant page: chat box inside the normal FinControl layout.
// When the assistant prepares a journal entry, a preview card with Confirm / Reject appears.
$pageTitle = 'AI Assistant';
require __DIR__ . '/includes/header.php';   // loads config.php and checks login

if (empty($_SESSION['chat_csrf'])) {
    $_SESSION['chat_csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['chat_csrf'];
?>
<style>
  .ai-wrap { max-width: 860px; }
  .ai-sub { color:#5b6785; margin:0 0 14px; font-size:14px; }
  #ai-log { background:#fff; border-radius:12px; padding:16px; min-height:320px; max-height:62vh; overflow-y:auto; box-shadow:0 2px 10px rgba(20,30,60,.08); }
  .ai-msg { margin:0 0 12px; padding:10px 12px; border-radius:10px; white-space:pre-wrap; line-height:1.45; color:#1b2540; }
  .ai-you { background:#e8f0ff; margin-left:15%; }
  .ai-bot { background:#f1f3f8; margin-right:15%; }
  .ai-err { background:#ffe9e9; color:#8a1f1f; margin-right:15%; }
  .ai-card { border:1px solid #c9d1e3; border-radius:12px; padding:14px; margin:0 15% 14px 0; background:#fbfcff; color:#1b2540; }
  .ai-card h4 { margin:0 0 6px; font-size:15px; }
  .ai-card .meta { font-size:13px; color:#5b6785; margin-bottom:8px; }
  .ai-card table { width:100%; border-collapse:collapse; font-size:14px; }
  .ai-card th, .ai-card td { padding:6px 8px; border-bottom:1px solid #e3e8f3; text-align:left; }
  .ai-card th.num, .ai-card td.num { text-align:right; }
  .ai-card .total td { font-weight:600; border-bottom:0; }
  .ai-actions { display:flex; gap:8px; margin-top:10px; align-items:center; flex-wrap:wrap; }
  .ai-actions button { padding:9px 16px; border:0; border-radius:9px; font-size:14px; cursor:pointer; color:#fff; }
  .ai-confirm { background:#2f9e63; }
  .ai-reject { background:#8892aa; }
  .ai-actions button:disabled { opacity:.6; cursor:default; }
  .ai-result { font-size:14px; }
  .ai-ok { color:#1d7a49; } .ai-bad { color:#8a1f1f; }
  #ai-form { display:flex; gap:8px; margin-top:12px; }
  #ai-q { flex:1; padding:12px; border:1px solid #c9d1e3; border-radius:10px; font-size:15px; }
  #ai-send { padding:12px 18px; border:0; border-radius:10px; background:#4a80d6; color:#fff; font-size:15px; cursor:pointer; }
  #ai-send:disabled { opacity:.6; cursor:default; }
  .ai-hint { font-size:13px; color:#5b6785; margin-top:10px; }
</style>

<div class="ai-wrap">
  <p class="ai-sub">Ask about your finance data, or ask the assistant to prepare an entry. It never posts anything on its own: you review a preview and press Confirm.</p>

  <div id="ai-log">
    <div class="ai-msg ai-bot">Hello! Try: "Which exceptions are still open?", "Is the trial balance balanced?" or "Record the December rent of 25000 paid from the bank".</div>
  </div>

  <form id="ai-form">
    <input type="text" id="ai-q" maxlength="500" placeholder="Type your question or instruction..." autocomplete="off" required>
    <button type="submit" id="ai-send">Send</button>
  </form>
  <p class="ai-hint">Entries prepared by the assistant stay pending for 15 minutes and are recorded in the Audit Trail. Check important figures on the Trial Balance and Ledger pages.</p>
</div>

<script>
(function () {
  var CSRF = <?= json_encode($csrf) ?>;
  var log = document.getElementById('ai-log');
  var form = document.getElementById('ai-form');
  var input = document.getElementById('ai-q');
  var sendBtn = document.getElementById('ai-send');
  var history = [];                      // plain text of the last messages, sent with each question

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text !== undefined) e.textContent = text;   // textContent: never inserts HTML
    return e;
  }
  function addMsg(text, cls) {
    var d = el('div', 'ai-msg ' + cls, text);
    log.appendChild(d);
    log.scrollTop = log.scrollHeight;
    return d;
  }
  function inr(v) { return Number(v).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

  function post(url, body) {
    return fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
      body: JSON.stringify(body)
    }).then(function (r) {
      return r.json().catch(function () { return { error: 'Unexpected response from the server.' }; });
    });
  }

  // Preview card for a prepared journal entry
  function addProposal(p) {
    var card = el('div', 'ai-card');
    card.appendChild(el('h4', '', 'Journal entry prepared (not posted yet)'));
    card.appendChild(el('div', 'meta', p.date + ' \u00b7 ' + p.reference + ' \u00b7 ' + p.description));

    var t = el('table');
    var head = el('tr');
    ['Account', 'Debit (\u20b9)', 'Credit (\u20b9)'].forEach(function (h, i) { head.appendChild(el('th', i ? 'num' : '', h)); });
    t.appendChild(head);
    p.lines.forEach(function (l) {
      var r = el('tr');
      r.appendChild(el('td', '', l.code + ' \u00b7 ' + l.name));
      r.appendChild(el('td', 'num', Number(l.debit) ? inr(l.debit) : ''));
      r.appendChild(el('td', 'num', Number(l.credit) ? inr(l.credit) : ''));
      t.appendChild(r);
    });
    var tot = el('tr', 'total');
    tot.appendChild(el('td', '', 'Total'));
    tot.appendChild(el('td', 'num', inr(p.total)));
    tot.appendChild(el('td', 'num', inr(p.total)));
    t.appendChild(tot);
    card.appendChild(t);

    var actions = el('div', 'ai-actions');
    var result = el('span', 'ai-result');
    var ok = el('button', 'ai-confirm', 'Confirm and post');
    var no = el('button', 'ai-reject', 'Reject');
    ok.type = 'button'; no.type = 'button';
    if (!p.can_confirm) {
      ok.disabled = true;
      result.textContent = 'Your role cannot post entries.';
    }

    function decide(decision) {
      ok.disabled = true; no.disabled = true;
      result.className = 'ai-result';
      result.textContent = 'Please wait...';
      post('chat_action', { proposal_id: p.id, decision: decision }).then(function (data) {
        if (data.ok) {
          result.className = 'ai-result ai-ok';
          result.textContent = data.message;
          ok.style.display = 'none'; no.style.display = 'none';
        } else {
          result.className = 'ai-result ai-bad';
          result.textContent = data.error || 'Something went wrong.';
          ok.style.display = 'none'; no.style.display = 'none';
        }
      }).catch(function () {
        result.className = 'ai-result ai-bad';
        result.textContent = 'Could not reach the server.';
        ok.disabled = !p.can_confirm; no.disabled = false;
      });
    }
    ok.addEventListener('click', function () { decide('confirm'); });
    no.addEventListener('click', function () { decide('reject'); });

    actions.appendChild(ok); actions.appendChild(no); actions.appendChild(result);
    card.appendChild(actions);
    log.appendChild(card);
    log.scrollTop = log.scrollHeight;
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var text = input.value.trim();
    if (!text) return;

    addMsg(text, 'ai-you');
    input.value = '';
    sendBtn.disabled = true;
    var waiting = addMsg('Thinking...', 'ai-bot');

    post('chat', { message: text, history: history.slice(-6) })
    .then(function (data) {
      if (data.answer) {
        waiting.textContent = data.answer;
        history.push({ role: 'user', content: text });
        history.push({ role: 'assistant', content: data.answer });
        if (data.proposal) addProposal(data.proposal);
      } else {
        waiting.className = 'ai-msg ai-err';
        waiting.textContent = data.error || 'Something went wrong.';
      }
    })
    .catch(function () {
      waiting.className = 'ai-msg ai-err';
      waiting.textContent = 'Could not reach the server.';
    })
    .then(function () { sendBtn.disabled = false; input.focus(); });
  });
})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
