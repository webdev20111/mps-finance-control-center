<?php
require_once 'config.php';
require_once 'askfincon_lib.php';
require_login();

$catalog = require 'modules_catalog.php';
$key = $_GET['module'] ?? $_POST['module'] ?? '';
if (!isset($catalog[$key])) {
    http_response_code(404);
    die('Unknown module. <a href="modules.php">Back to modules</a>');
}

$cfg = $catalog[$key];
[$group, $label, $fields, $statuses] = $cfg;
$fieldDefs = afc_fields($cfg);                         // every field of this module, in form order
$bind = afc_difference_binding($cfg);                // reconciliation modules: Difference = Book - Statement (null elsewhere)

$userId = (int)($_SESSION['user_id'] ?? 0);
$userRole = (string)(afc_user_role($pdo, $userId) ?? '');
$canEditAny = afc_can_use_role($userRole);            // Admin, Accountant, CMA (Auditor is read-only)

if (empty($_SESSION['fc_csrf'])) {
    $_SESSION['fc_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['fc_csrf'];

// message left by the previous request (used after a successful edit: redirect, then show it)
$notice = '';
$noticeType = 'ok';
if (!empty($_SESSION['fc_flash'])) {
    $notice = (string)($_SESSION['fc_flash']['msg'] ?? '');
    $noticeType = (string)($_SESSION['fc_flash']['type'] ?? 'ok');
    unset($_SESSION['fc_flash']);
}
$highlightId = (int)($_GET['hl'] ?? 0);
$self = 'workbench?module=' . rawurlencode($key);

$form = null;   // set when the Edit form must be shown: id, token, values, errors, warnings

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        die('Invalid form token. Refresh and retry.');
    }
    // set by the Ask FinCon live-fill agent: how many fields it typed into the form (only used for the audit note)
    $assisted = max(0, min(200, (int)($_POST['afc_assisted'] ?? 0)));
    $via = ($assisted > 0) ? "via Ask FinCon live fill, $assisted field(s)" : '';

    if (isset($_POST['update_record'])) {
        // ---------- EDIT: save changes to an existing record
        $id = (int)($_POST['record_id'] ?? 0);
        $row = afc_load_record($pdo, $key, $id);                       // must belong to THIS module
        if (!$row) {
            http_response_code(404);
            die('Record not found in this module. <a href="' . h($self) . '">Back</a>');
        }
        if (!afc_can_edit($userRole, (string)$row['status'])) {         // checked on the server, not only by hiding the button
            http_response_code(403);
            die('You are not allowed to edit this record. <a href="' . h($self) . '">Back</a>');
        }

        // read ONLY the fields this module defines (anything else in the POST is ignored)
        $in = [];
        foreach ($fieldDefs as $f) {
            if (strpos($f['id'], 'p:') === 0) {
                $pv = is_array($_POST['payload'] ?? null) ? ($_POST['payload'][substr($f['id'], 2)] ?? '') : '';
                $in[$f['id']] = is_scalar($pv) ? trim((string)$pv) : '';
            } else {
                $v = $_POST[$f['id']] ?? '';
                $in[$f['id']] = is_scalar($v) ? trim((string)$v) : '';
            }
        }

        $r = afc_validate($pdo, $key, $cfg, $in, $id);
        $errors = $r['errors'];
        if ($in['status'] !== '' && !in_array($in['status'], $statuses, true)) {
            $errors['status'] = 'Please choose a valid status.';
        }
        if (($r['values']['title'] ?? '') === '') {
            $errors['title'] = 'Title is required.';
        }

        $token = (string)($_POST['loaded_token'] ?? '');
        if (!$errors) {
            try {
                $res = afc_update_record($pdo, $key, $cfg, $id, $r['values'], $token, $userId, $userRole, $via);
                if ($res['changed']) {
                    $_SESSION['fc_flash'] = ['type' => 'ok', 'msg' => 'Record ' . $res['record_no'] . ' updated (' . implode(', ', $res['changed']) . ').'];
                } else {
                    $_SESSION['fc_flash'] = ['type' => 'info', 'msg' => 'No changes made.'];
                }
                header('Location: ' . $self . '&hl=' . $id);
                exit;
            } catch (AfcEditException $e) {
                if ($e->kind === 'notfound') {
                    http_response_code(404);
                } elseif ($e->kind === 'forbidden') {
                    http_response_code(403);
                } elseif ($e->kind === 'conflict') {
                    http_response_code(409);
                }
                $errors['_form'] = $e->getMessage();
            } catch (Throwable $e) {
                error_log('Record update failed: ' . $e->getMessage());
                $errors['_form'] = 'The record could not be updated. Nothing was changed.';
            }
        }
        // show the form again with what the person typed and the messages
        $values = $r['values'];
        if (isset($errors['status'])) {
            $values['status'] = (string)$row['status'];
        }
        $form = ['id' => $id, 'token' => $token, 'values' => $values, 'errors' => $errors, 'warnings' => $r['warnings']];

    } elseif (isset($_POST['status_action'])) {
        // ---------- WORKFLOW: change the status
        $id = (int)($_POST['record_id'] ?? 0);
        $newStatus = trim((string)($_POST['status_action'] ?? ''));
        if (in_array($newStatus, $statuses, true)) {
            $st = $pdo->prepare('SELECT status FROM finance_records WHERE id = ? AND module_key = ?');
            $st->execute([$id, $key]);
            $old = $st->fetchColumn();
            if ($old !== false) {
                $pdo->beginTransaction();
                $u = $pdo->prepare('UPDATE finance_records SET status = ? WHERE id = ? AND module_key = ?');
                $u->execute([$newStatus, $id, $key]);
                $ev = $pdo->prepare('INSERT INTO finance_workflow_events(record_id, action, from_status, to_status, remarks, performed_by) VALUES(?, ?, ?, ?, ?, ?)');
                $ev->execute([$id, 'Status Change', $old, $newStatus, trim((string)($_POST['remarks'] ?? '')), $_SESSION['user_id'] ?? null]);
                $pdo->commit();
                audit($pdo, 'Module status change', "$key #$id: $old -> $newStatus");
                $notice = 'Status updated.';
            }
        }
    } else {
        // ---------- CREATE: saving is done by the shared function in askfincon_lib.php (the same one Ask FinCon uses)
        $rec = [
            'record_no'   => trim((string)($_POST['record_no'] ?? '')),
            'title'       => trim((string)($_POST['title'] ?? '')),
            'party_name'  => trim((string)($_POST['party_name'] ?? '')),
            'amount'      => (float)($_POST['amount'] ?? 0),
            'tax_amount'  => (float)($_POST['tax_amount'] ?? 0),
            'record_date' => $_POST['record_date'] ?? null,
            'due_date'    => $_POST['due_date'] ?? null,
            'status'      => trim((string)($_POST['status'] ?? 'Draft')),
            'payload'     => is_array($_POST['payload'] ?? null) ? $_POST['payload'] : [],
        ];
        afc_create_record($pdo, $key, $cfg, $rec, $_SESSION['user_id'] ?? null, $via);
        $notice = 'Record created successfully.';
    }
}

// ---------- open the Edit form (?edit=ID)
if ($form === null && isset($_GET['edit'])) {
    $row = afc_load_record($pdo, $key, (int)$_GET['edit']);
    if (!$row) {
        http_response_code(404);
        die('Record not found in this module. <a href="' . h($self) . '">Back</a>');
    }
    if (!afc_can_edit($userRole, (string)$row['status'])) {
        http_response_code(403);
        die('You are not allowed to edit this record. <a href="' . h($self) . '">Back</a>');
    }
    $form = ['id' => (int)$row['id'], 'token' => afc_row_token($row), 'values' => afc_record_to_flat($row, $cfg), 'errors' => [], 'warnings' => []];
}

$search = trim((string)($_GET['q'] ?? ''));
$sql = 'SELECT * FROM finance_records WHERE module_key = ?';
$params = [$key];
if ($search !== '') {
    $like = '%' . $search . '%';
    $sql .= ' AND (record_no LIKE ? OR party_name LIKE ? OR title LIKE ? OR LOWER(CAST(payload AS CHAR)) LIKE LOWER(?))';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$sql .= ' ORDER BY record_date DESC, id DESC LIMIT 200';
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

// Build ordered column definitions from the module catalog.
$coreOrder = ['record_no', 'record_date', 'party_name', 'title', 'due_date', 'amount', 'tax_amount'];
$coreColumns = [];
foreach ($coreOrder as $col) {
    if (isset($fields[$col])) {
        $coreColumns[] = ['key' => $col, 'label' => $fields[$col]];
    }
}
$payloadLabels = is_array($fields['payload'] ?? null) ? array_values($fields['payload']) : [];
$totalColumns = count($coreColumns) + 1 + count($payloadLabels) + 1 + 1; // core + Status + payload + Workflow + Actions

function wb_cell_text($value, $emptyAsDash = true): string
{
    if (is_array($value)) {
        $value = implode(', ', array_map('strval', array_filter($value, 'is_scalar')));
    } elseif (is_bool($value)) {
        $value = $value ? 'Yes' : 'No';
    } elseif (!is_scalar($value)) {
        $value = '';
    }
    $s = trim((string)$value);
    return ($s === '' && $emptyAsDash) ? '—' : h($s);
}

function wb_decode_payload($raw): array
{
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

// One input of the Create / Edit form. $fv = form values (flat), $fe = errors, $fw = warnings.
function wb_input(array $f, array $statuses, array $fv, array $fe, array $fw, bool $editing, ?array $bind = null): void
{
    $id = $f['id'];
    $isPayload = strpos($id, 'p:') === 0;
    $name = $isPayload ? 'payload[' . substr($id, 2) . ']' : $id;
    $val = (string)($fv[$id] ?? '');
    $labelText = ($id === 'status' && !$editing) ? 'Initial Status' : $f['label'];
    $msgClass = isset($fe[$id]) ? 'fc-msg-bad' : (isset($fw[$id]) ? 'fc-msg-warn' : '');
    echo '<div class="' . ($msgClass !== '' ? 'fc-has-' . ($msgClass === 'fc-msg-bad' ? 'error' : 'warning') : '') . '">';
    echo '<label>' . h($labelText) . '</label>';
    if ($f['type'] === 'select') {
        echo '<select name="' . h($name) . '">';
        foreach ($statuses as $s) {
            echo '<option' . (($editing && $s === $val) ? ' selected' : '') . '>' . h($s) . '</option>';
        }
        echo '</select>';
    } else {
        $attr = '';
        if ($f['type'] === 'date') {
            $attr = ' type="date"';
        } elseif ($f['type'] === 'number') {
            $attr = ' type="number" step="0.01"';
        }
        if ($id === 'title' || $id === 'record_no') {
            $attr .= ' required';
        }
        if ($bind) {                                   // reconciliation modules: fields linked in both directions
            if ($id === $bind['book']) {
                $attr .= ' data-bind="book"';
            } elseif ($id === $bind['statement']) {
                $attr .= ' data-bind="statement"';
            } elseif ($id === $bind['diff']) {
                $attr = ' type="number" step="0.01" data-bind="diff"';
            }
        }
        if ($isPayload) {
            $attr .= ' placeholder="Enter ' . h($f['label']) . '"';
        }
        echo '<input name="' . h($name) . '"' . $attr . ' value="' . h($val) . '">';
    }
    if (isset($fe[$id])) {
        echo '<div class="fc-msg fc-msg-bad">' . h($fe[$id]) . '</div>';
    } elseif (isset($fw[$id])) {
        echo '<div class="fc-msg fc-msg-warn">' . h($fw[$id]) . '</div>';
    }
    if ($bind && $id === $bind['diff']) {
        echo '<div class="fc-msg" style="color:#475569">= ' . h($bind['book_label']) . ' &minus; ' . h($bind['statement_label'])
           . '. Change either amount and this updates. Change this and ' . h($bind['statement_label']) . ' updates.</div>';
        echo '<div class="fc-msg" id="fc-diff-hint"></div>';
    }
    echo '</div>';
}

$pageTitle = $label;
require 'includes/header.php';
?>
<style>
  .fc-module{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:18px;margin-bottom:18px;min-width:0;max-width:100%}
  .fc-formgrid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px}
  .fc-module input,.fc-module select,.fc-module textarea{width:100%;padding:9px;border:1px solid #cbd5e1;border-radius:7px}
  .fc-module label{font-size:13px;color:#475569;font-weight:600}
  .fc-module button{padding:8px 12px;border:0;border-radius:7px;background:#1f3a5b;color:#fff;cursor:pointer}
  .fc-scroll{width:100%;max-width:100%;max-height:70vh;overflow:auto;border:1px solid #e5e7eb;border-radius:8px;margin-top:12px}
  .fc-table{width:max-content;min-width:100%;border-collapse:separate;border-spacing:0}
  .fc-table th,.fc-table td{padding:9px 12px;border-bottom:1px solid #e5e7eb;text-align:left;vertical-align:top;background:#fff;min-width:120px;max-width:260px;word-break:break-word}
  .fc-table th{position:sticky;top:0;z-index:2;background:#f8fafc;font-size:12px;color:#475569;white-space:nowrap;border-bottom:2px solid #cbd5e1}
  .fc-table th:first-child,.fc-table td:first-child{position:sticky;left:0;z-index:3;white-space:nowrap;box-shadow:2px 0 5px -2px rgba(15,23,42,.12);border-right:1px solid #e5e7eb}
  .fc-table thead th:first-child{z-index:4;background:#f8fafc}
  .fc-table tbody td:first-child{background:#fff;font-weight:600}
  .fc-table tbody tr:hover td{background:#f8fafc}
  .fc-table tbody tr.fc-hl td{background:#fff7cf}
  .fc-table th.fc-num,.fc-table td.fc-num{text-align:right;white-space:nowrap}
  .fc-table td.fc-workflow{min-width:270px;max-width:none}
  .fc-table td.fc-actions{min-width:90px;white-space:nowrap}
  .fc-status{display:inline-block;background:#edf2f7;border-radius:20px;padding:4px 8px;font-size:12px;white-space:nowrap}
  .fc-editbtn{display:inline-block;padding:6px 12px;border-radius:7px;background:#e8f0ff;color:#1f3a5b;text-decoration:none;font-size:13px;font-weight:600}
  .fc-editbtn:hover{background:#d5e3ff}
  .fc-lock{color:#64748b;font-size:13px}
  .fc-msg{font-size:12px;margin-top:3px}
  .fc-msg-bad{color:#a32121}.fc-msg-warn{color:#8a5a00}
  .fc-has-error input,.fc-has-error select{border-color:#d33!important;background:#fff5f5}
  .fc-has-warning input,.fc-has-warning select{border-color:#e0a100!important;background:#fffaf0}
  .fc-formerr{background:#fde8e8;color:#a32121;border-radius:8px;padding:9px 12px;margin-bottom:12px}
  .fc-cancel{display:inline-block;margin-left:12px;color:#475569}
</style>
<div style="margin-bottom:12px"><a href="modules">← All modules</a> · <?=h($group)?></div>
<?php if($notice): ?>
  <div class="fc-module" style="<?=$noticeType === 'ok' ? 'border-color:#9bd2aa;color:#166534' : ($noticeType === 'info' ? 'border-color:#bcd0f5;color:#1f3a5b' : 'border-color:#e8b4b4;color:#a32121')?>"><?=h($notice)?></div>
<?php endif ?>
<div class="fc-module">
  <?php $editing = ($form !== null); $fv = $editing ? $form['values'] : []; $fe = $editing ? $form['errors'] : []; $fw = $editing ? $form['warnings'] : []; ?>
  <h2><?=$editing ? 'Edit' : 'Create'?> <?=h($label)?> Record</h2>
  <?php if(isset($fe['_form'])): ?><div class="fc-formerr"><?=h($fe['_form'])?><?php if($editing && strpos($fe['_form'], 'changed by someone else') !== false): ?> <a href="<?=h($self . '&edit=' . $form['id'])?>">Reload the latest version</a><?php endif ?></div><?php endif ?>
  <?php if(isset($fe['_row'])): ?><div class="fc-formerr"><?=h($fe['_row'])?></div><?php endif ?>
  <form method="post" id="fc-record-form" data-mode="<?=$editing ? 'edit' : 'create'?>" data-module="<?=h($key)?>" data-record="<?=$editing ? h((string)$form['id']) : ''?>">
    <input type="hidden" name="module" value="<?=h($key)?>">
    <input type="hidden" name="csrf" value="<?=h($csrf)?>">
    <input type="hidden" name="afc_assisted" id="afc-assisted" value="0">
    <?php if($editing): ?>
      <input type="hidden" name="update_record" value="1">
      <input type="hidden" name="record_id" value="<?=h((string)$form['id'])?>">
      <input type="hidden" name="loaded_token" value="<?=h($form['token'])?>">
    <?php endif ?>
    <div class="fc-formgrid">
      <?php foreach($fieldDefs as $f): wb_input($f, $statuses, $fv, $fe, $fw, $editing, $bind); endforeach ?>
    </div>
    <div style="margin-top:12px">
      <button type="submit"><?=$editing ? 'Update Record' : 'Save Record'?></button>
      <?php if($editing): ?><a class="fc-cancel" href="<?=h($self)?>">Cancel</a><?php endif ?>
    </div>
  </form>
  <?php if($bind): ?>
  <script>
  // Two-way binding: Difference = Book - Statement.
  //   type in Book or Statement  -> Difference updates
  //   type in Difference         -> Statement updates (or Book, if only the Statement is filled)
  // The server calculates it again when you save, so the saved number is always consistent.
  (function () {
    var df = document.querySelector('[data-bind="diff"]');
    if (!df) return;
    var f = df.form, bk = f.querySelector('[data-bind="book"]'), st = f.querySelector('[data-bind="statement"]'), hint = document.getElementById('fc-diff-hint');
    function num(el) { var v = parseFloat(String(el.value).replace(/,/g, '')); return isNaN(v) ? null : v; }
    function fmt(x) { return (Math.round(x * 100) / 100).toFixed(2); }
    function show() {
      var d = num(df);
      hint.textContent = d === null ? '' : (Math.abs(d) < 0.005 ? 'Balanced: the two amounts match.' : 'Not balanced: ' + (d > 0 ? 'the book amount is higher' : 'the statement amount is higher') + ' by ' + fmt(Math.abs(d)) + '.');
    }
    function fromAmounts() {
      var b = num(bk), s = num(st);
      if (b === null && s === null) return;
      df.value = fmt((b || 0) - (s || 0)); show();
    }
    function fromDifference() {
      var d = num(df); if (d === null) return;
      var b = num(bk), s = num(st);
      if (b === null && s === null) { show(); return; }          // nothing to work the amounts out from
      if (b === null) { bk.value = fmt(s + d); } else { st.value = fmt(b - d); }
      show();
    }
    bk.addEventListener('input', fromAmounts);
    st.addEventListener('input', fromAmounts);
    df.addEventListener('input', fromDifference);
    show();
  })();
  </script>
  <?php endif ?>
</div>
<div class="fc-module">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
    <h2><?=h($label)?> Records (<?=count($rows)?>)</h2>
    <form method="get" style="display:flex;gap:8px;align-items:center">
      <input type="hidden" name="module" value="<?=h($key)?>">
      <input name="q" value="<?=h($search)?>" placeholder="Search reference, name, title, GSTIN, phone...">
      <button>Search</button>
    </form>
  </div>
  <div class="fc-scroll">
    <table class="fc-table">
      <thead>
        <tr>
          <?php foreach($coreColumns as $col): ?>
            <th class="<?=in_array($col['key'], ['amount', 'tax_amount'], true) ? 'fc-num' : ''?>"><?=h($col['label'])?></th>
          <?php endforeach ?>
          <th>Status</th>
          <?php foreach($payloadLabels as $pf): ?>
            <th><?=h($pf)?></th>
          <?php endforeach ?>
          <th>Workflow</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach($rows as $r): $payloadData = wb_decode_payload($r['payload'] ?? ''); ?>
          <tr class="<?=((int)$r['id'] === $highlightId) ? 'fc-hl' : ''?>">
            <?php foreach($coreColumns as $col): $ck = $col['key']; ?>
              <?php if(in_array($ck, ['amount', 'tax_amount'], true)): ?>
                <td class="fc-num"><?=($r[$ck] !== null && $r[$ck] !== '') ? h(money($r[$ck])) : '—'?></td>
              <?php else: ?>
                <td><?=wb_cell_text($r[$ck] ?? '')?></td>
              <?php endif ?>
            <?php endforeach ?>
            <td><span class="fc-status"><?=wb_cell_text($r['status'] ?? '')?></span></td>
            <?php foreach($payloadLabels as $pf): ?>
              <td><?=wb_cell_text($payloadData[$pf] ?? '', false)?></td>
            <?php endforeach ?>
            <td class="fc-workflow">
              <form method="post" style="display:flex;gap:5px;flex-wrap:wrap">
                <input type="hidden" name="module" value="<?=h($key)?>">
                <input type="hidden" name="csrf" value="<?=h($csrf)?>">
                <input type="hidden" name="record_id" value="<?=h((string)$r['id'])?>">
                <select name="status_action" style="width:auto">
                  <?php foreach($statuses as $s): ?><option <?=($s === ($r['status'] ?? '')) ? 'selected' : ''?>><?=h($s)?></option><?php endforeach ?>
                </select>
                <input name="remarks" placeholder="Workflow note" style="width:130px">
                <button>Update</button>
              </form>
            </td>
            <td class="fc-actions">
              <?php if(afc_can_edit($userRole, (string)($r['status'] ?? ''))): ?>
                <a class="fc-editbtn" href="<?=h($self . '&edit=' . (int)$r['id'])?>">Edit</a>
              <?php elseif($canEditAny): ?>
                <span class="fc-lock" title="Locked because the status is <?=h((string)$r['status'])?>. Only an Admin can edit it.">🔒 Locked</span>
              <?php else: ?>
                <span class="fc-lock">—</span>
              <?php endif ?>
            </td>
          </tr>
        <?php endforeach ?>
        <?php if(!$rows): ?>
          <tr><td colspan="<?=h((string)$totalColumns)?>">No records found. Create a record above.</td></tr>
        <?php endif ?>
      </tbody>
    </table>
  </div>
</div>
<?php require 'includes/footer.php'; ?>
