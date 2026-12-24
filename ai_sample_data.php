<?php
// AI sample-data generator for data-entry forms.
//
// The browser sends ONLY form-field metadata (name, label, type, options,
// constraints) -- never existing record values. This endpoint returns
// fictional sample values for the user to preview and approve in the
// browser. Nothing is written to the database here, and the form is
// never submitted by this feature.
//
// Engine: Google Gemini through the existing ai_service.php helpers
// (key from the GEMINI_API_KEY environment variable or ai_keys.local.php,
// exactly like Ask FinCon). When no key is configured, or Gemini is
// unreachable, a built-in local generator produces coherent sample data
// so demos still work offline.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/ai_service.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function fcs_json(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---- who may call this (same pattern as askfincon_extract.php) ----
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fcs_json(405, ['error' => 'POST only.']);
}
if (empty($_SESSION['user_id'])) {
    fcs_json(401, ['error' => 'Please log in again.']);
}
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($_SESSION['fc_sample_csrf']) || !hash_equals($_SESSION['fc_sample_csrf'], (string)$token)) {
    fcs_json(403, ['error' => 'Invalid request. Please reload the page.']);
}

// ---- rate limit: 20 generations per minute per session ----
$now = time();
$hits = array_values(array_filter($_SESSION['fc_sample_hits'] ?? [], function ($t) use ($now) {
    return $t > $now - 60;
}));
if (count($hits) >= 20) {
    fcs_json(429, ['error' => 'Too many sample-data requests. Please wait a minute.']);
}
$hits[] = $now;
$_SESSION['fc_sample_hits'] = $hits;
session_write_close();

// ---- read and validate the field metadata ----
$raw = file_get_contents('php://input');
if ($raw === false || strlen($raw) > 65536) {
    fcs_json(413, ['error' => 'Request too large.']);
}
$in = json_decode($raw, true);
if (!is_array($in) || empty($in['fields']) || !is_array($in['fields'])) {
    fcs_json(400, ['error' => 'No form fields were sent.']);
}
if (count($in['fields']) > 80) {
    fcs_json(400, ['error' => 'Too many fields in one form.']);
}
$page = substr(preg_replace('/[^\p{L}\p{N} \-\/&()]/u', '', (string)($in['page'] ?? '')), 0, 120);

$allowedTypes = ['text', 'email', 'tel', 'url', 'number', 'date', 'datetime-local',
    'time', 'month', 'week', 'select', 'textarea', 'checkbox', 'radio', 'color', 'range'];
$sensitive = '/password|passwd|secret|token|otp|cvv|\bpin\b|api[_ -]?key|private[_ -]?key/i';

$fields = [];
foreach ($in['fields'] as $f) {
    if (!is_array($f)) {
        continue;
    }
    $key = (string)($f['key'] ?? '');
    $name = substr((string)($f['name'] ?? ''), 0, 100);
    $label = substr(trim((string)($f['label'] ?? '')), 0, 140);
    $type = strtolower((string)($f['type'] ?? 'text'));
    if (!preg_match('/^f\d{1,3}$/', $key) || $name === '' || !in_array($type, $allowedTypes, true)) {
        continue;
    }
    if (preg_match($sensitive, $name) || preg_match($sensitive, $label)) {
        continue; // never generate values for sensitive fields
    }
    $options = [];
    if (($type === 'select' || $type === 'radio') && !empty($f['options']) && is_array($f['options'])) {
        foreach (array_slice($f['options'], 0, 60) as $o) {
            if (!is_array($o)) {
                continue;
            }
            $options[] = [
                'value' => substr((string)($o['value'] ?? ''), 0, 140),
                'label' => substr((string)($o['label'] ?? ''), 0, 140),
            ];
        }
    }
    $fields[$key] = [
        'key'         => $key,
        'name'        => $name,
        'label'       => $label !== '' ? $label : $name,
        'type'        => $type,
        'required'    => !empty($f['required']),
        'placeholder' => substr((string)($f['placeholder'] ?? ''), 0, 140),
        'options'     => $options,
        'min'         => isset($f['min']) ? substr((string)$f['min'], 0, 40) : '',
        'max'         => isset($f['max']) ? substr((string)$f['max'], 0, 40) : '',
        'step'        => isset($f['step']) ? substr((string)$f['step'], 0, 40) : '',
        'maxlength'   => isset($f['maxlength']) ? max(0, (int)$f['maxlength']) : 0,
        'occurrence'  => max(0, (int)($f['occurrence'] ?? 0)),
    ];
}
if (!$fields) {
    fcs_json(400, ['error' => 'No fillable fields were found in this form.']);
}

// ---------------------------------------------------------------------------
// Local fallback generator: coherent, clearly fictional Indian SME sample data.
// ---------------------------------------------------------------------------
function fcs_pick(array $items)
{
    return $items[random_int(0, count($items) - 1)];
}

function fcs_context(): array
{
    $companies = ['Kaveri Traders', 'Sri Lakshmi Enterprises', 'BluePeak Solutions',
        'Madurai Textiles', 'Nova Components', 'GreenLeaf Organics', 'Apex Logistics',
        'Sunrise Electronics'];
    $people = ['Priya Sharma', 'Arun Kumar', 'Meena Rajan', 'Vikram Nair',
        'Divya Menon', 'Karthik Iyer', 'Anitha Rao', 'Rahul Verma'];
    $amount = random_int(50, 950) * 100; // 5,000 .. 95,000
    $suffix = random_int(100, 999);
    return [
        'company'  => fcs_pick($companies) . ' (Sample)',
        'person'   => fcs_pick($people),
        'amount'   => $amount,
        'taxRate'  => 18,
        'tax'      => round($amount * 0.18, 2),
        'total'    => round($amount * 1.18, 2),
        'suffix'   => $suffix,
        'today'    => date('Y-m-d'),
        'due'      => date('Y-m-d', strtotime('+15 days')),
        'month'    => date('M Y'),
    ];
}

function fcs_ref(string $hay, array $ctx): string
{
    $year = date('Y');
    $n = $ctx['suffix'];
    if (strpos($hay, 'invoice') !== false) return "INV-$year-$n";
    if (strpos($hay, 'quotation') !== false || strpos($hay, 'quote') !== false) return "QTN-$year-$n";
    if (strpos($hay, 'purchase order') !== false || preg_match('/\bpo\b/', $hay)) return "PO-$year-$n";
    if (strpos($hay, 'journal') !== false || strpos($hay, 'jv') !== false) return "JV-$year-$n";
    if (strpos($hay, 'voucher') !== false) return "EV-$year-$n";
    if (strpos($hay, 'receipt') !== false) return "RCPT-$year-$n";
    if (strpos($hay, 'grn') !== false) return "GRN-$year-$n";
    if (strpos($hay, 'customer') !== false && strpos($hay, 'code') !== false) return "CUST-$n";
    if (strpos($hay, 'vendor') !== false && strpos($hay, 'code') !== false) return "VEND-$n";
    if (strpos($hay, 'sku') !== false) return "SKU-$n";
    if (strpos($hay, 'asset') !== false && strpos($hay, 'code') !== false) return "AST-$n";
    if (strpos($hay, 'cost centre') !== false || strpos($hay, 'cost center') !== false) return "CC-$n";
    if (strpos($hay, 'account') !== false && strpos($hay, 'code') !== false) return (string)(1100 + ($n % 40) * 10);
    if (strpos($hay, 'code') !== false) return "CODE-$n";
    return "REF-$year-$n";
}

function fcs_select_value(array $field, array $ctx, array &$usedEntityOptions)
{
    $opts = [];
    foreach ($field['options'] as $o) {
        if ($o['value'] === '') {
            continue;
        }
        if (preg_match('/^(select|choose|please select|--)/i', trim($o['label']))) {
            continue;
        }
        $opts[] = $o;
    }
    if (!$opts) {
        return '';
    }
    $hay = strtolower($field['name'] . ' ' . $field['label']);

    // Entity pickers (account_id[], customer_id, ...): choose distinct
    // options for the first two rows, leave extra rows empty so journal
    // lines stay a simple balanced pair.
    if (preg_match('/(_id|_id\[\])$/', $field['name']) || strpos($hay, 'account') !== false && $field['type'] === 'select' && count($opts) > 8) {
        if ($field['occurrence'] > 1) {
            return '';
        }
        foreach ($opts as $o) {
            if (!isset($usedEntityOptions[$field['name']][$o['value']])) {
                $usedEntityOptions[$field['name']][$o['value']] = true;
                return $o['value'];
            }
        }
        return $opts[0]['value'];
    }

    $prefer = [];
    if (strpos($hay, 'normal') !== false && strpos($hay, 'balance') !== false) $prefer = ['debit'];
    elseif (preg_match('/\btype\b/', $hay)) $prefer = ['asset', 'expense', 'revenue', 'liability', 'equity'];
    elseif (strpos($hay, 'status') !== false) $prefer = ['draft', 'pending', 'active', 'open', 'in progress'];
    elseif (strpos($hay, 'payment') !== false) $prefer = ['bank transfer', 'upi', 'neft', 'cash'];
    elseif (strpos($hay, 'currency') !== false) $prefer = ['inr', 'rupee'];
    elseif (strpos($hay, 'frequency') !== false) $prefer = ['monthly', 'quarterly'];
    elseif (strpos($hay, 'priority') !== false || strpos($hay, 'severity') !== false) $prefer = ['medium', 'normal'];
    elseif (strpos($hay, 'reason') !== false) $prefer = ['bank charges', 'timing difference', 'other'];
    foreach ($prefer as $want) {
        foreach ($opts as $o) {
            if (strpos(strtolower($o['label']), $want) !== false || strtolower($o['value']) === $want) {
                return $o['value'];
            }
        }
    }
    return $opts[0]['value'];
}

function fcs_fallback_value(array $field, array $ctx, array &$usedEntityOptions, array $allFields)
{
    $name = strtolower($field['name']);
    $label = strtolower($field['label']);
    $hay = $name . ' ' . $label;
    $type = $field['type'];

    if ($type === 'checkbox') {
        return (bool)preg_match('/active|enabled|agree|approved|verified|flag/', $hay);
    }
    if ($type === 'select' || $type === 'radio') {
        return fcs_select_value($field, $ctx, $usedEntityOptions);
    }
    if ($type === 'email' || strpos($hay, 'email') !== false) {
        return 'sample' . $ctx['suffix'] . '@example.com';
    }
    if ($type === 'tel' || preg_match('/phone|mobile|contact no/', $hay)) {
        return '+91 98765 ' . str_pad((string)($ctx['suffix'] % 1000), 3, '0', STR_PAD_LEFT) . '10';
    }
    if ($type === 'url' || preg_match('/website|url/', $hay)) {
        return 'https://example.com';
    }
    if ($type === 'color') {
        return '#4c83d5';
    }
    if ($type === 'date' || preg_match('/\bdate\b|due|expiry|valid until/', $hay) && $type === 'text' && strpos($hay, 'period') === false) {
        if (preg_match('/due|expiry|valid until|review|required|delivery|next run|end/', $hay)) {
            return $ctx['due'];
        }
        return $ctx['today'];
    }
    if ($type === 'datetime-local') return $ctx['today'] . 'T10:00';
    if ($type === 'month') return date('Y-m');
    if ($type === 'time') return '10:00';
    if ($type === 'week') return date('Y-\WW');

    // Journal debit/credit columns: first line debits, second credits the
    // same amount, remaining lines stay zero so the entry balances.
    if (preg_match('/^debit/', $name)) {
        return $field['occurrence'] === 0 ? number_format($ctx['amount'], 2, '.', '') : '0';
    }
    if (preg_match('/^credit/', $name) && strpos($hay, 'limit') === false) {
        return $field['occurrence'] === 1 ? number_format($ctx['amount'], 2, '.', '') : '0';
    }

    if ($type === 'number' || $type === 'range' || preg_match('/amount|total|price|rate|balance|cost|value|salary|rent|fee|charge/', $hay)) {
        if (preg_match('/percent|%|gst rate|tax rate|interest|discount|margin/', $hay)) {
            $v = strpos($hay, 'discount') !== false ? 10 : 18;
        } elseif (preg_match('/quantity|qty|units|opening quantity|reorder/', $hay)) {
            $v = random_int(10, 200);
        } elseif (preg_match('/years|useful life/', $hay)) {
            $v = 5;
        } elseif (preg_match('/difference/', $hay)) {
            $v = 0;
        } elseif (preg_match('/tax|gst amount|tds|adjustment/', $hay)) {
            $v = $ctx['tax'];
        } elseif (preg_match('/invoice total|grand total|total amount|net payable/', $hay)) {
            $v = $ctx['total'];
        } elseif (preg_match('/opening balance|residual/', $hay)) {
            $v = round($ctx['amount'] * 0.2, 2);
        } elseif (preg_match('/unit cost|unit price|per unit/', $hay)) {
            $v = random_int(100, 2500);
        } else {
            $v = $ctx['amount'];
        }
        // Respect min/max/step when the form declares them.
        if ($field['min'] !== '' && is_numeric($field['min']) && $v < (float)$field['min']) $v = (float)$field['min'];
        if ($field['max'] !== '' && is_numeric($field['max']) && $v > (float)$field['max']) $v = (float)$field['max'];
        if ($field['step'] !== '' && is_numeric($field['step']) && (float)$field['step'] > 0) {
            $step = (float)$field['step'];
            $v = round($v / $step) * $step;
        }
        return (floor($v) == $v) ? (string)(int)$v : number_format($v, 2, '.', '');
    }

    // Text-like fields, most specific first.
    if (preg_match('/gstin|gst no|gst_no/', $hay)) return '33AAAAA0000A1Z5'; // clearly dummy GSTIN pattern
    if (preg_match('/\bpan\b/', $hay)) return 'AAAAA0000A';                 // clearly dummy PAN pattern
    if (preg_match('/\bcin\b/', $hay)) return 'U00000TN2026PTC000000';     // clearly dummy CIN pattern
    if (preg_match('/ifsc/', $hay)) return 'SBIN0000001';
    if (preg_match('/account last four|last four/', $hay)) return '4321';
    if (preg_match('/account (number|no)/', $hay)) return '0000000004321';
    if (preg_match('/utr|cheque/', $hay)) return 'UTR' . date('Y') . $ctx['suffix'] . '001';
    if (preg_match('/challan/', $hay)) return 'CHLN' . $ctx['suffix'];
    if (preg_match('/section/', $hay)) return '194C';
    if (preg_match('/period/', $hay)) return $ctx['month'];
    if (preg_match('/place of supply|state/', $hay)) return 'Tamil Nadu';
    if (preg_match('/city/', $hay)) return 'Madurai';
    if (preg_match('/country/', $hay)) return 'India';
    if (preg_match('/pin ?code|postal|zip/', $hay)) return '625001';
    if (preg_match('/address|location|branch|warehouse/', $hay)) return '12 Sample Street, Madurai, Tamil Nadu 625001';
    if (preg_match('/industry/', $hay)) return 'Trading and Distribution';
    if (preg_match('/payment terms/', $hay)) return 'Net 30 days';
    if (preg_match('/terms/', $hay)) return 'Payment due within 30 days of invoice date.';
    if (preg_match('/currency/', $hay)) return 'INR';
    if (preg_match('/department/', $hay)) return 'Finance';
    if (preg_match('/cost cent(re|er)/', $hay)) return 'Head Office';
    if (preg_match('/category/', $hay)) return 'General';
    if (preg_match('/customer type|vendor type/', $hay)) return 'B2B';
    if (preg_match('/tax type/', $hay)) return 'CGST + SGST';
    if (preg_match('/transaction type/', $hay)) return 'Receipt';
    if (preg_match('/compliance type/', $hay)) return 'GST Return';
    if (preg_match('/status/', $hay)) return 'Draft';
    if (preg_match('/duplicate check/', $hay)) return 'No duplicates found';
    if (preg_match('/inspection/', $hay)) return 'Inspected - OK';
    if (preg_match('/active flag|receipt attached|auto approval/', $hay)) return 'Yes';
    if (preg_match('/uom|unit of measure/', $hay)) return 'Nos';
    if (preg_match('/frequency/', $hay)) return 'Monthly';
    if (preg_match('/payment (mode|method)|transfer mode/', $hay)) return 'Bank Transfer';
    if (preg_match('/bank/', $hay)) return 'Sample Bank (Demo)';
    if (preg_match('/account name/', $hay)) return 'Office Equipment';
    if (preg_match('/subtype/', $hay)) return 'Fixed Asset';
    if (preg_match('/gl account|account code/', $hay)) return (string)(1100 + ($ctx['suffix'] % 40) * 10);
    if (preg_match('/serial/', $hay)) return 'SN-SAMPLE-' . $ctx['suffix'];
    if (preg_match('/item|product|asset name/', $hay)) return 'Sample Office Laptop';
    if (preg_match('/scope|description|narration|notes|remarks|reason|detail|title|subject|summary|finding|task|compliance|expense|claim|requisition|forecast|budget line|transfer|transaction/', $hay)) {
        if ($type === 'textarea') {
            return 'Sample record created for demo purposes. Amounts and parties are fictional; please review before saving.';
        }
        return 'Sample ' . trim(preg_replace('/\s+/', ' ', $field['label'])) . ' for demo';
    }
    if (preg_match('/contact person|assigned|assignee|prepared by|requester|approver|reviewer|manager|owner|custodian|employee|person|responsible|action owner/', $hay)) {
        return $ctx['person'];
    }
    if (preg_match('/company|customer|vendor|supplier|client|party|payee|deductee|counterparty|name/', $hay)) {
        return $ctx['company'];
    }
    if (preg_match('/ref|reference|invoice|order|voucher|receipt|bill|record|code|number|\bno\b|sku/', $hay)) {
        return fcs_ref($hay, $ctx);
    }
    if ($type === 'textarea') {
        return 'Sample notes for demo purposes.';
    }
    return 'Sample ' . trim(preg_replace('/\s+/', ' ', $field['label']));
}

function fcs_fallback(array $fields): array
{
    $ctx = fcs_context();
    $used = [];
    $values = [];
    foreach ($fields as $key => $field) {
        $v = fcs_fallback_value($field, $ctx, $used, $fields);
        if (is_string($v) && $field['maxlength'] > 0) {
            $v = substr($v, 0, $field['maxlength']);
        }
        $values[$key] = $v;
    }
    return $values;
}

// Validate one AI-supplied value against its field definition.
function fcs_valid_ai_value(array $field, $v)
{
    if ($field['type'] === 'checkbox') {
        return is_bool($v) ? $v : null;
    }
    if (!is_string($v) && !is_int($v) && !is_float($v)) {
        return null;
    }
    $v = trim((string)$v);
    if ($v === '') {
        return null;
    }
    if ($field['type'] === 'select' || $field['type'] === 'radio') {
        foreach ($field['options'] as $o) {
            if ($o['value'] === $v) {
                return $v;
            }
        }
        return null;
    }
    if ($field['type'] === 'number' || $field['type'] === 'range') {
        if (!is_numeric(str_replace(',', '', $v))) {
            return null;
        }
        $n = (float)str_replace(',', '', $v);
        if ($field['min'] !== '' && is_numeric($field['min']) && $n < (float)$field['min']) $n = (float)$field['min'];
        if ($field['max'] !== '' && is_numeric($field['max']) && $n > (float)$field['max']) $n = (float)$field['max'];
        return (floor($n) == $n) ? (string)(int)$n : number_format($n, 2, '.', '');
    }
    if ($field['type'] === 'date' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return null;
    if ($field['type'] === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) return null;
    if (strlen($v) > 500) $v = substr($v, 0, 500);
    if ($field['maxlength'] > 0) $v = substr($v, 0, $field['maxlength']);
    return $v;
}

// ---- generate: Gemini when a key exists, local fallback otherwise ----
$values = null;
$source = 'fallback';
$notice = 'Generated locally (no Gemini key configured, or Gemini was unreachable).';

if (ai_env('GEMINI_API_KEY') !== '') {
    try {
        $fieldList = array_values($fields);
        $messages = [
            ['role' => 'system', 'content' =>
                'You generate fictional sample data for a demo financial ERP form. ' .
                'Reply with JSON only: {"values":{"<key>":"<value>", ...}} using exactly the keys given. ' .
                'Rules: invent a realistic Indian SME scenario; mark company/customer/vendor names with " (Sample)"; ' .
                'use example.com emails and clearly dummy GSTIN/PAN/CIN patterns; keep amounts coherent ' .
                '(tax = 18% of taxable amount, total = taxable + tax, total debits = total credits, ' .
                'for repeated debit[]/credit[] journal lines use one debit line and one equal credit line and 0 elsewhere, ' .
                'and leave account selects beyond the first two rows as empty string); ' .
                'dates must be YYYY-MM-DD with due dates after document dates; ' .
                'for select/radio fields return one of the given option values exactly; ' .
                'for checkbox fields return true or false; respect min/max/maxlength.'],
            ['role' => 'user', 'content' =>
                'Page: ' . ($page !== '' ? $page : 'FinControl form') . "\n" .
                'Today: ' . date('Y-m-d') . "\nFields:\n" .
                json_encode($fieldList, JSON_UNESCAPED_UNICODE)],
        ];
        $decoded = ai_decode_json_text(ai_gemini_generate($messages, true, 45));
        $aiValues = (isset($decoded['values']) && is_array($decoded['values'])) ? $decoded['values'] : $decoded;
        $values = [];
        foreach ($fields as $key => $field) {
            if (array_key_exists($key, $aiValues)) {
                $valid = fcs_valid_ai_value($field, $aiValues[$key]);
                if ($valid !== null) {
                    $values[$key] = $valid;
                }
            }
        }
        if ($values) {
            $source = 'gemini';
            $notice = 'Generated by Gemini.';
            if (count($values) < count($fields)) {
                // Top up anything Gemini missed or returned invalidly.
                $fallback = fcs_fallback($fields);
                foreach ($fallback as $key => $v) {
                    if (!array_key_exists($key, $values)) {
                        $values[$key] = $v;
                    }
                }
                $source = 'gemini+fallback';
                $notice = 'Generated by Gemini, with local sample data for a few fields.';
            }
        } else {
            $values = null;
        }
    } catch (Throwable $e) {
        // Never leak provider errors or key details to the browser.
        error_log('AI sample data: Gemini failed, using fallback. ' . $e->getMessage());
        $values = null;
    }
}

if ($values === null) {
    $values = fcs_fallback($fields);
}

fcs_json(200, [
    'ok'     => true,
    'source' => $source,
    'notice' => $notice,
    'values' => $values,
]);
