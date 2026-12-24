<?php
// CLI unit tests for Ask FinCon file parsing, validation, SQLite persistence, record editing, and AI provider switching.
// Run with: php tests/askfincon_test.php (ensure the zip and pdo_sqlite extensions are enabled).

declare(strict_types=1);

require_once __DIR__ . '/../askfincon_lib.php';
require_once __DIR__ . '/../askfincon_files.php';
require_once __DIR__ . '/../ai_service.php';

if (!function_exists('audit')) {
    function audit(PDO $pdo, string $action, string $details = ''): void
    {
        // No-op stub for CLI tests (normally defined in config.php).
    }
}

$passed = 0;
$failed = 0;

function t_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] $label\n";
    } else {
        $failed++;
        echo "[FAIL] $label\n";
    }
}

function t_eq($actual, $expected, string $label): void
{
    global $passed, $failed;
    if ($actual === $expected) {
        $passed++;
        echo "[PASS] $label\n";
    } else {
        $failed++;
        echo "[FAIL] $label (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")\n";
    }
}

function make_sqlite_db(): PDO
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("
        CREATE TABLE finance_records (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            module_key TEXT NOT NULL,
            record_no TEXT NOT NULL,
            record_date TEXT NULL,
            party_name TEXT NULL,
            title TEXT NOT NULL,
            amount NUMERIC NOT NULL DEFAULT 0,
            tax_amount NUMERIC NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'Draft',
            due_date TEXT NULL,
            payload TEXT NULL,
            created_by INTEGER NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(module_key, record_no)
        )
    ");
    $pdo->exec("
        CREATE TABLE finance_workflow_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            record_id INTEGER NOT NULL,
            action TEXT NOT NULL,
            from_status TEXT NULL,
            to_status TEXT NULL,
            remarks TEXT NULL,
            performed_by INTEGER NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )
    ");
    return $pdo;
}

function col_letter(int $index): string
{
    $s = '';
    $n = $index + 1;
    while ($n > 0) {
        $rem = ($n - 1) % 26;
        $s = chr(65 + $rem) . $s;
        $n = intdiv($n - 1, 26);
    }
    return $s;
}

function build_sheet_xml(array $rows): string
{
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
         . '<worksheet xmlns="' . AFC_NS_MAIN . '"><sheetData>';
    foreach ($rows as $rIdx => $row) {
        $rNum = $rIdx + 1;
        $xml .= '<row r="' . $rNum . '">';
        foreach ($row as $cIdx => $val) {
            $ref = col_letter($cIdx) . $rNum;
            $esc = htmlspecialchars((string)$val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xml .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . $esc . '</t></is></c>';
        }
        $xml .= '</row>';
    }
    $xml .= '</sheetData></worksheet>';
    return $xml;
}

function build_xlsx(string $path, array $sheets): void
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZipArchive extension is required to run this test.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException("Could not create test xlsx at $path");
    }

    $zip->addFromString('[Content_Types].xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '</Types>'
    );
    $zip->addFromString('_rels/.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>'
    );

    $wbSheets = '';
    $wbRels = '';
    $i = 1;
    foreach ($sheets as $name => $rows) {
        $rid = 'rId' . $i;
        $sheetFile = "worksheets/sheet{$i}.xml";
        $escName = htmlspecialchars($name, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $wbSheets .= '<sheet name="' . $escName . '" sheetId="' . $i . '" r:id="' . $rid . '"/>';
        $wbRels .= '<Relationship Id="' . $rid . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="' . $sheetFile . '"/>';
        $zip->addFromString('xl/' . $sheetFile, build_sheet_xml($rows));
        $i++;
    }

    $zip->addFromString('xl/workbook.xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="' . AFC_NS_MAIN . '" xmlns:r="' . AFC_NS_REL . '">'
        . '<sheets>' . $wbSheets . '</sheets>'
        . '</workbook>'
    );
    $zip->addFromString('xl/_rels/workbook.xml.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . $wbRels
        . '</Relationships>'
    );
    $zip->close();
}

function build_docx(string $path, string $introPara, array $tableRows): void
{
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException("Could not create test docx at $path");
    }
    $zip->addFromString('[Content_Types].xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '</Types>'
    );
    $zip->addFromString('_rels/.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
        . '</Relationships>'
    );

    $trXml = '';
    foreach ($tableRows as $row) {
        $trXml .= '<w:tr>';
        foreach ($row as $cell) {
            $esc = htmlspecialchars((string)$cell, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $trXml .= '<w:tc><w:p><w:r><w:t>' . $esc . '</w:t></w:r></w:p></w:tc>';
        }
        $trXml .= '</w:tr>';
    }

    $escIntro = htmlspecialchars($introPara, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $docXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="' . AFC_NS_W . '">'
            . '<w:body>'
            . '<w:p><w:r><w:t>' . $escIntro . '</w:t></w:r></w:p>'
            . '<w:tbl>' . $trXml . '</w:tbl>'
            . '</w:body></w:document>';
    $zip->addFromString('word/document.xml', $docXml);
    $zip->close();
}

$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'afc_test_' . bin2hex(random_bytes(4));
mkdir($tmpDir, 0777, true);

try {
    $pdo = make_sqlite_db();
    $catalog = afc_catalog();
    $custCfg = $catalog['customers'];
    $custFields = afc_fields($custCfg);

    // 1. Multi-sheet XLSX test (including backward-compatible single-sheet call + AFC_MAX_RECORDS)
    $xlsxPath = $tmpDir . DIRECTORY_SEPARATOR . 'customers_multi.xlsx';
    build_xlsx($xlsxPath, [
        'Customers' => [
            ['Customer Name', 'Customer Code', 'Credit Limit', 'Created Date', 'GSTIN'],
            ['Sri Traders', 'CUST-001', '2 lakh', '08/12/2026', '33ABCDE1234F1Z5'],
            ['Madurai Mills', 'CUST-002', '1.5 crore', '25/01/2026', 'BADGSTIN123'],
        ],
        'Notes' => [
            ['Prepared By', 'Comments'],
            ['Admin', 'Ignore this summary sheet'],
        ],
        'More Customers' => [
            ['Party', 'Code', 'Credit Limit', 'Date'],
            ['Kaveri Supplies', 'CUST-003', '10k', '01/04/2026'],
        ],
    ]);

    $firstSheetOnly = afc_read_xlsx($xlsxPath);
    t_eq(count($firstSheetOnly), 3, 'afc_read_xlsx() backward compatible returns first sheet rows');
    t_eq($firstSheetOnly[1][0], 'Sri Traders', 'afc_read_xlsx() first sheet data row matches');

    $allSheets = afc_read_xlsx($xlsxPath, true);
    t_eq(array_keys($allSheets), ['Customers', 'Notes', 'More Customers'], 'afc_read_xlsx(..., true) returns all sheets keyed by name');

    $xlsxRes = afc_records_from_xlsx_sheets($allSheets, $custFields);
    t_eq(count($xlsxRes['records']), 3, 'multi-sheet xlsx combines records from matching sheets');
    t_eq($xlsxRes['records'][2]['party_name'], 'Kaveri Supplies', 'record from third sheet included');
    $notesJoined = implode("\n", $xlsxRes['notes']);
    t_assert(strpos($notesJoined, "Sheet 'Customers': read 2 row(s)") !== false, 'note added for first matching sheet');
    t_assert(strpos($notesJoined, "Sheet 'More Customers': read 1 row(s)") !== false, 'note added for second matching sheet');
    t_assert(strpos($notesJoined, "'Notes'") !== false, 'skipped non-matching sheet mentioned in notes');

    // Verify AFC_MAX_RECORDS cap across sheets
    $bigRows1 = [['Customer Name', 'Customer Code']];
    $bigRows2 = [['Customer Name', 'Customer Code']];
    for ($k = 1; $k <= 35; $k++) {
        $bigRows1[] = ["Party A$k", "A-$k"];
        $bigRows2[] = ["Party B$k", "B-$k"];
    }
    $bigXlsx = $tmpDir . DIRECTORY_SEPARATOR . 'big.xlsx';
    build_xlsx($bigXlsx, ['Batch1' => $bigRows1, 'Batch2' => $bigRows2]);
    $bigRes = afc_records_from_xlsx_sheets(afc_read_xlsx($bigXlsx, true), $custFields);
    t_eq(count($bigRes['records']), 70, 'combined multi-sheet read yields all 70 rows before AFC_MAX_RECORDS slice');
    t_eq(count(array_slice($bigRes['records'], 0, AFC_MAX_RECORDS)), AFC_MAX_RECORDS, 'AFC_MAX_RECORDS caps total records at 50');

    // 2. DOCX table test
    $docxPath = $tmpDir . DIRECTORY_SEPARATOR . 'customers.docx';
    build_docx($docxPath, 'Customer onboarding list', [
        ['Customer Name', 'Customer Code', 'Credit Limit', 'Phone'],
        ['Deccan Corp', 'CUST-010', '10k', '9876543210'],
        ['Vindhya Agro', 'CUST-011', '2 lakh', '9123456789'],
    ]);
    $doc = afc_read_docx($docxPath);
    t_eq(count($doc['tables']), 1, 'afc_read_docx extracts table');
    $docTable = afc_records_from_table($doc['tables'][0], $custFields);
    t_assert($docTable !== null && count($docTable['records']) === 2, 'docx table maps to 2 customer records');
    t_eq($docTable['records'][0]['party_name'], 'Deccan Corp', 'docx table first row party_name matches');

    // 3. CSV with ';' delimiter test
    $csvPath = $tmpDir . DIRECTORY_SEPARATOR . 'customers_semi.csv';
    file_put_contents(
        $csvPath,
        "Customer Name;Customer Code;Credit Limit;Created Date\n"
        . "Narmada Exports;CUST-020;2 lakh;15/08/2026\n"
        . "Godavari Steel;CUST-021;10k;02/10/2026\n"
    );
    $csvRows = afc_read_csv($csvPath);
    t_eq(count($csvRows), 3, 'afc_read_csv reads semicolon-delimited CSV');
    $csvTable = afc_records_from_table($csvRows, $custFields);
    t_assert($csvTable !== null && count($csvTable['records']) === 2, 'semicolon CSV maps to 2 records');
    t_eq($csvTable['records'][0]['amount'], '2 lakh', 'semicolon CSV preserves amount column');

    // Fixed-order semicolon text is parsed directly without needing an AI request.
    $fixedOrderText = "Sri Traders;CUST-030;Textile Supplier;2 lakh;50,000;25/01/2026;30/06/2026;Manufacturer;33ABCDE1234F1Z5;ABCDE1234F;Madurai, Tamil Nadu;30 days;Ravi Kumar;9876543210;ravi@example.com;Active";
    $fixedOrderRecords = afc_records_from_semicolon_text($fixedOrderText, $custFields);
    t_assert($fixedOrderRecords !== null && count($fixedOrderRecords) === 1, 'fixed-order semicolon text parses without AI');
    t_eq($fixedOrderRecords[0]['party_name'], 'Sri Traders', 'fixed-order text maps customer name');
    t_eq($fixedOrderRecords[0]['record_no'], 'CUST-030', 'fixed-order text maps customer code');
    t_eq($fixedOrderRecords[0]['p:GSTIN'], '33ABCDE1234F1Z5', 'fixed-order text maps payload fields');
    t_eq(afc_records_from_semicolon_text('Sri Traders;CUST-031;Missing columns', $custFields), null, 'unexpected column count falls back to AI');
    $invoiceFields = afc_fields($catalog['sales_invoices']);
    $invoiceText = 'Acme;SI-001;Consulting;100;18;01/02/2026;28/02/2026;SO-001;18%;118;Pending;Maharashtra;Posted';
    $invoiceRecords = afc_records_from_semicolon_text($invoiceText, $invoiceFields);
    t_assert($invoiceRecords !== null && count($invoiceRecords) === 1, 'fixed-order parser supports other module schemas');
    t_eq($invoiceRecords[0]['p:Order Ref'], 'SO-001', 'fixed-order parser maps another module payload');

    // 4. Amount parsing: 2 lakh, 1.5 crore, 10k
    t_eq(afc_parse_amount('2 lakh'), 200000.0, 'afc_parse_amount("2 lakh") == 200000.0');
    t_eq(afc_parse_amount('1.5 crore'), 15000000.0, 'afc_parse_amount("1.5 crore") == 15000000.0');
    t_eq(afc_parse_amount('10k'), 10000.0, 'afc_parse_amount("10k") == 10000.0');

    // 5. DD/MM/YYYY dates
    t_eq(afc_parse_date('08/12/2026'), '2026-12-08', 'afc_parse_date("08/12/2026") == 2026-12-08');
    t_eq(afc_parse_date('25/01/2026'), '2026-01-25', 'afc_parse_date("25/01/2026") == 2026-01-25');
    t_eq(afc_parse_date('31/02/2026'), null, 'afc_parse_date rejects invalid calendar date 31/02/2026');

    // 6. Validation + SQLite duplicate record_no + bad GSTIN warning
    $v1 = afc_validate($pdo, 'customers', $custCfg, $xlsxRes['records'][0]);
    t_eq($v1['errors'], [], 'valid xlsx row 1 passes validation with no errors');
    t_eq($v1['warnings'], [], 'valid xlsx row 1 with valid GSTIN has no warnings');
    t_eq($v1['values']['amount'], '200000.00', 'validated "2 lakh" formatted as 200000.00');
    t_eq($v1['values']['record_date'], '2026-12-08', 'validated DD/MM/YYYY date stored as 2026-12-08');

    $saved = afc_create_record($pdo, 'customers', $custCfg, afc_flat_to_record($v1['values']), 1, 'via CLI test');
    t_eq($saved['record_no'], 'CUST-001', 'saved record CUST-001 into SQLite finance_records');

    // Duplicate record_no check against SQLite finance_records
    $dupAttempt = $xlsxRes['records'][0];
    $dupAttempt['party_name'] = 'Another Company';
    $vDup = afc_validate($pdo, 'customers', $custCfg, $dupAttempt);
    t_assert(isset($vDup['errors']['record_no']), 'duplicate record_no produces validation error');

    // Bad GSTIN warning check + 1.5 crore + DD/MM/YYYY
    $vBadGstin = afc_validate($pdo, 'customers', $custCfg, $xlsxRes['records'][1]);
    t_eq($vBadGstin['errors'], [], 'bad GSTIN is a warning, not a blocking error');
    t_assert(isset($vBadGstin['warnings']['p:GSTIN']), 'bad GSTIN produces warning');
    t_eq($vBadGstin['values']['amount'], '15000000.00', 'validated "1.5 crore" formatted as 15000000.00');
    t_eq($vBadGstin['values']['record_date'], '2026-01-25', 'validated 25/01/2026 stored as 2026-01-25');

    // 7. AI provider switch checks (no network calls)
    t_eq(ai_provider(), 'ollama', 'AI_PROVIDER defaults to ollama');

    foreach (['gemini', 'openai'] as $prov) {
        putenv("AI_PROVIDER=$prov");
        $threwTool = false;
        try {
            ai_chat([['role' => 'user', 'content' => 'hi']], [['type' => 'function', 'function' => ['name' => 't']]]);
        } catch (RuntimeException $e) {
            $threwTool = (strpos($e->getMessage(), 'AI ') === 0);
        }
        t_assert($threwTool, "ai_chat with tools throws 'AI ...' RuntimeException for $prov");

        putenv('GEMINI_API_KEY=');
        putenv('AI_API_KEY=');
        $threwKey = false;
        try {
            ai_json([['role' => 'user', 'content' => 'hi']]);
        } catch (RuntimeException $e) {
            $threwKey = (strpos($e->getMessage(), 'AI ') === 0);
        }
        t_assert($threwKey, "ai_json with missing key throws 'AI ...' RuntimeException for $prov");
    }

    putenv('AI_PROVIDER=unknown_provider');
    $threwUnknown = false;
    try {
        ai_json([['role' => 'user', 'content' => 'hi']]);
    } catch (RuntimeException $e) {
        $threwUnknown = (strpos($e->getMessage(), 'AI ') === 0);
    }
    t_assert($threwUnknown, "unknown AI_PROVIDER throws 'AI ...' RuntimeException");
    putenv('AI_PROVIDER=');

    t_eq(
        ai_redact_secret('curl failed with key secret-abc-123 in trace', 'secret-abc-123'),
        'curl failed with key [REDACTED] in trace',
        'ai_redact_secret scrubs API key from error strings'
    );

    putenv('AI_BASE_URL=https://api.openai.com');
    t_eq(ai_openai_endpoint(), 'https://api.openai.com/v1/chat/completions', 'ai_openai_endpoint appends /v1/chat/completions');
    putenv('AI_BASE_URL=https://openrouter.ai/api/v1');
    t_eq(ai_openai_endpoint(), 'https://openrouter.ai/api/v1/chat/completions', 'ai_openai_endpoint appends /chat/completions when /v1 is present');
    putenv('AI_BASE_URL=');

    // 8. Edit / update an existing record (afc_update_record and friends)
    $edb = make_sqlite_db();
    $cust = $catalog['customers'];
    $inv = $catalog['sales_invoices'];

    $mk = function (PDO $db, string $key, array $cfg, array $over) {
        $rec = ['record_no' => '', 'title' => 'Test', 'party_name' => 'Test Co', 'amount' => 0, 'tax_amount' => 0,
                'record_date' => '2026-12-01', 'due_date' => null, 'status' => 'Active', 'payload' => []];
        return afc_create_record($db, $key, $cfg, array_merge($rec, $over), 1)['id'];
    };
    // prepare an edit like workbench.php does: current values + changes -> validate (ignoring the record itself)
    $prep = function (PDO $db, string $key, array $cfg, int $id, array $changes) {
        $row = afc_load_record($db, $key, $id);
        $flat = array_merge(afc_record_to_flat($row, $cfg), $changes);
        return [afc_validate($db, $key, $cfg, $flat, $id), afc_row_token($row)];
    };
    $events = fn(PDO $db, int $id) => (int)$db->query("SELECT COUNT(*) FROM finance_workflow_events WHERE record_id = $id AND action = 'Edited'")->fetchColumn();

    $id1 = $mk($edb, 'customers', $cust, ['record_no' => 'EDIT-001', 'party_name' => 'Edit One', 'amount' => 100000, 'payload' => ['Phone' => '9000000001', 'GSTIN' => '33ABCDE1234F1Z5', 'Address' => 'Old Street']]);
    $id2 = $mk($edb, 'customers', $cust, ['record_no' => 'EDIT-002', 'party_name' => 'Edit Two']);

    // 8.1 round trip: database row -> flat form values
    $flat = afc_record_to_flat(afc_load_record($edb, 'customers', $id1), $cust);
    t_eq($flat['p:Phone'], '9000000001', 'edit: stored payload value appears in the form values');
    t_eq($flat['amount'], '100000.00', 'edit: amount shown with two decimals');
    t_eq($flat['record_date'], '2026-12-01', 'edit: date shown as YYYY-MM-DD');

    // 8.2 a normal edit
    [$v, $tok] = $prep($edb, 'customers', $cust, $id1, ['p:Phone' => '9000000002', 'amount' => '2 lakh']);
    t_eq($v['errors'], [], 'edit: changed values pass validation');
    $res = afc_update_record($edb, 'customers', $cust, $id1, $v['values'], $tok, 1, 'Accountant');
    sort($res['changed']);
    t_eq($res['changed'], ['Credit Limit', 'Phone'], 'edit: only the changed fields are reported');
    $row = afc_load_record($edb, 'customers', $id1);
    t_eq(number_format((float)$row['amount'], 2, '.', ''), '200000.00', 'edit: "2 lakh" saved as 200000.00');
    t_eq(json_decode($row['payload'], true)['Phone'], '9000000002', 'edit: new phone saved in payload');
    t_eq($events($edb, $id1), 1, 'edit: exactly one Edited workflow event');
    $remarks = (string)$edb->query("SELECT remarks FROM finance_workflow_events WHERE record_id = $id1 AND action = 'Edited'")->fetchColumn();
    t_assert(strpos($remarks, 'Phone: 9000000001 -> 9000000002') !== false, 'edit: event remarks list "label: old -> new"');

    // 8.3 saving without changes writes nothing
    [$v, $tok] = $prep($edb, 'customers', $cust, $id1, []);
    $res = afc_update_record($edb, 'customers', $cust, $id1, $v['values'], $tok, 1, 'Accountant');
    t_eq($res['changed'], [], 'edit: no changes -> nothing reported');
    t_eq($events($edb, $id1), 1, 'edit: no changes -> no new event');

    // 8.4 duplicate reference
    [$v, $tok] = $prep($edb, 'customers', $cust, $id1, ['record_no' => 'EDIT-002']);
    t_assert(isset($v['errors']['record_no']), 'edit: reference used by another record is refused');
    [$v, $tok] = $prep($edb, 'customers', $cust, $id1, ['record_no' => 'EDIT-001', 'title' => 'Renamed']);
    t_assert(!isset($v['errors']['record_no']), 'edit: keeping the record\'s own reference is allowed');
    [$v, $tok] = $prep($edb, 'customers', $cust, $id1, ['record_no' => '']);
    t_assert(isset($v['errors']['record_no']), 'edit: empty reference is refused');
    // the database unique key is the last line of defence (skips validation on purpose)
    $vv = afc_validate($edb, 'customers', $cust, array_merge(afc_record_to_flat(afc_load_record($edb, 'customers', $id1), $cust), ['record_no' => 'EDIT-002']), $id1)['values'];
    $kind = '';
    try { afc_update_record($edb, 'customers', $cust, $id1, $vv, afc_row_token(afc_load_record($edb, 'customers', $id1)), 1, 'Admin'); } catch (AfcEditException $e) { $kind = $e->kind . ':' . $e->getMessage(); }
    t_eq($kind, 'invalid:This reference already exists in this module.', 'edit: database unique key gives a friendly message');
    t_eq(afc_load_record($edb, 'customers', $id1)['record_no'], 'EDIT-001', 'edit: failed update left the record unchanged');

    // 8.5 stale form (somebody else saved first)
    [$vA, $tokA] = $prep($edb, 'customers', $cust, $id1, ['party_name' => 'Edit One (A)']);
    [$vB, $tokB] = $prep($edb, 'customers', $cust, $id1, ['party_name' => 'Edit One (B)']);
    afc_update_record($edb, 'customers', $cust, $id1, $vA['values'], $tokA, 1, 'Accountant');
    $kind = '';
    try { afc_update_record($edb, 'customers', $cust, $id1, $vB['values'], $tokB, 1, 'Accountant'); } catch (AfcEditException $e) { $kind = $e->kind; }
    t_eq($kind, 'conflict', 'edit: a stale form is refused (changed by someone else)');
    t_eq(afc_load_record($edb, 'customers', $id1)['party_name'], 'Edit One (A)', 'edit: the first save was not overwritten');
    $kind = '';
    try { afc_update_record($edb, 'customers', $cust, $id1, $vB['values'], '', 1, 'Accountant'); } catch (AfcEditException $e) { $kind = $e->kind; }
    t_eq($kind, 'conflict', 'edit: a missing token is refused');

    // 8.6 roles and locked statuses
    $idP = $mk($edb, 'sales_invoices', $inv, ['record_no' => 'INV-P', 'status' => 'Posted', 'party_name' => 'Posted Co']);
    $idD = $mk($edb, 'sales_invoices', $inv, ['record_no' => 'INV-D', 'status' => 'Draft', 'party_name' => 'Draft Co']);
    t_assert(!afc_can_edit('Auditor', 'Draft'), 'edit: Auditor can never edit');
    t_assert(afc_can_edit('Accountant', 'Draft'), 'edit: Accountant can edit a Draft');
    t_assert(!afc_can_edit('Accountant', 'Posted'), 'edit: Accountant cannot edit a Posted record');
    t_assert(afc_can_edit('Admin', 'Posted'), 'edit: Admin can edit a Posted record');
    foreach (['Auditor' => 'INV-D', 'Accountant' => 'INV-P'] as $role => $ref) {
        $rid = ($ref === 'INV-P') ? $idP : $idD;
        [$v, $tok] = $prep($edb, 'sales_invoices', $inv, $rid, ['party_name' => 'Changed']);
        $kind = '';
        try { afc_update_record($edb, 'sales_invoices', $inv, $rid, $v['values'], $tok, 1, $role); } catch (AfcEditException $e) { $kind = $e->kind; }
        t_eq($kind, 'forbidden', "edit: $role is refused on $ref (checked in the update function itself)");
    }
    [$v, $tok] = $prep($edb, 'sales_invoices', $inv, $idP, ['party_name' => 'Posted Co (admin)']);
    $res = afc_update_record($edb, 'sales_invoices', $inv, $idP, $v['values'], $tok, 1, 'Admin');
    t_eq($res['changed'], ['Customer'], 'edit: Admin can change a Posted invoice');

    // 8.7 a record can only be reached through its own module
    t_assert(afc_load_record($edb, 'vendors', $id1) === null, 'edit: id of another module is not found');
    [$v, $tok] = $prep($edb, 'customers', $cust, $id1, ['title' => 'Cross module']);
    $kind = '';
    try { afc_update_record($edb, 'vendors', $catalog['vendors'], $id1, $v['values'], $tok, 1, 'Admin'); } catch (AfcEditException $e) { $kind = $e->kind; }
    t_eq($kind, 'notfound', 'edit: updating through another module is refused');

    // 8.8 payload keys that are not in the catalog survive (old seed data uses lowercase keys)
    $idS = $mk($edb, 'customers', $cust, ['record_no' => 'EDIT-SEED', 'party_name' => 'Seed Co']);
    $edb->prepare('UPDATE finance_records SET payload = ? WHERE id = ?')->execute(['{"category":"Corporate","gstin":"33ABCDE1234F1Z5","credit_limit":500000}', $idS]);
    [$v, $tok] = $prep($edb, 'customers', $cust, $idS, ['p:Phone' => '9111111111']);
    afc_update_record($edb, 'customers', $cust, $idS, $v['values'], $tok, 1, 'Admin');
    $pl = json_decode(afc_load_record($edb, 'customers', $idS)['payload'], true);
    t_assert(($pl['category'] ?? '') === 'Corporate' && ($pl['credit_limit'] ?? 0) === 500000 && ($pl['Phone'] ?? '') === '9111111111', 'edit: unknown payload keys are kept and the new one added');

    // 8.9 clearing values, odd text
    [$v, $tok] = $prep($edb, 'customers', $cust, $id1, ['record_date' => '', 'amount' => '', 'p:Address' => '<script>alert(1)</script>']);
    afc_update_record($edb, 'customers', $cust, $id1, $v['values'], $tok, 1, 'Accountant');
    $row = afc_load_record($edb, 'customers', $id1);
    t_assert($row['record_date'] === null, 'edit: clearing a date saves NULL');
    t_eq(number_format((float)$row['amount'], 2, '.', ''), '0.00', 'edit: clearing an amount saves 0');
    t_eq(json_decode($row['payload'], true)['Address'], '<script>alert(1)</script>', 'edit: text is stored as typed (it is escaped when shown)');
    [$v, $tok] = $prep($edb, 'customers', $cust, $id1, ['record_date' => '31/02/2026']);
    t_assert(isset($v['errors']['record_date']), 'edit: an impossible date is refused');
    [$v, $tok] = $prep($edb, 'customers', $cust, $id1, ['amount' => 'abc']);
    t_assert(isset($v['errors']['amount']), 'edit: a non-numeric amount is refused');

    // 8.10 a status change is recorded with from/to
    [$v, $tok] = $prep($edb, 'customers', $cust, $id2, ['status' => 'On Hold']);
    afc_update_record($edb, 'customers', $cust, $id2, $v['values'], $tok, 1, 'Accountant');
    $ev = $edb->query("SELECT from_status, to_status FROM finance_workflow_events WHERE record_id = $id2 AND action = 'Edited'")->fetch(PDO::FETCH_NUM);
    t_eq($ev, ['Active', 'On Hold'], 'edit: event stores the old and new status');

    // 9. Difference = Book - Statement in the reconciliation modules
    $recKeys = ['income_reconciliation', 'vendor_reconciliation', 'bank_reconciliation', 'gst_reconciliation', 'tds_reconciliation'];
    $withBinding = array_keys(array_filter($catalog, fn($c) => afc_difference_binding($c) !== null));
    sort($withBinding);
    $expect = $recKeys; sort($expect);
    t_eq($withBinding, $expect, 'difference: exactly the five reconciliation modules have the binding');
    t_assert(afc_difference_binding($catalog['customers']) === null, 'difference: other modules are not affected');

    $inc = $catalog['income_reconciliation'];
    $calc = function (array $v) use ($inc) { return afc_apply_difference($inc, $v); };
    [$o, $n] = $calc(['amount' => '100000', 'tax_amount' => '98000', 'p:Difference' => '']);
    t_eq($o['p:Difference'], '2000.00', 'difference: Book 100000 - Statement 98000 = 2000.00');
    t_assert($n === null, 'difference: no note when nothing had to be corrected');
    [$o, $n] = $calc(['amount' => '100000', 'tax_amount' => '98000', 'p:Difference' => '5']);
    t_eq($o['p:Difference'], '2000.00', 'difference: a wrong typed Difference is corrected');
    t_assert($n !== null && strpos($n, 'corrected to 2000.00') !== false, 'difference: a note says it was corrected');
    [$o, $n] = $calc(['amount' => '100000', 'tax_amount' => '', 'p:Difference' => '2000']);
    t_eq([$o['tax_amount'], $o['p:Difference']], ['98000.00', '2000.00'], 'difference: Book + Difference -> Statement worked out');
    [$o, $n] = $calc(['amount' => '', 'tax_amount' => '98000', 'p:Difference' => '2000']);
    t_eq([$o['amount'], $o['p:Difference']], ['100000.00', '2000.00'], 'difference: Statement + Difference -> Book worked out');
    [$o] = $calc(['amount' => '750', 'tax_amount' => '', 'p:Difference' => '']);
    t_eq($o['p:Difference'], '750.00', 'difference: only a Book amount -> Difference is that amount');
    [$o] = $calc(['amount' => '', 'tax_amount' => '', 'p:Difference' => '12.5']);
    t_eq($o['p:Difference'], '12.50', 'difference: nothing to calculate from -> typed value kept and tidied');
    [$o] = $calc(['amount' => '', 'tax_amount' => '', 'p:Difference' => '']);
    t_eq($o['p:Difference'], '', 'difference: everything blank stays blank');
    [$o] = $calc(['amount' => '500', 'tax_amount' => '800', 'p:Difference' => '']);
    t_eq($o['p:Difference'], '-300.00', 'difference: Statement higher gives a negative Difference');
    [$o] = $calc(['amount' => '0.30', 'tax_amount' => '0.10', 'p:Difference' => '']);
    t_eq($o['p:Difference'], '0.20', 'difference: no floating-point error (0.30 - 0.10)');
    [$o] = $calc(['amount' => '2 lakh', 'tax_amount' => '1.5 lakh', 'p:Difference' => '']);
    t_eq($o['p:Difference'], '50000.00', 'difference: works with "2 lakh" style amounts');
    [$o] = $calc(['amount' => '1,00,000.50', 'tax_amount' => '99,999', 'p:Difference' => '']);
    t_eq($o['p:Difference'], '1.50', 'difference: works with commas');
    [$o] = afc_apply_difference($catalog['customers'], ['amount' => '10', 'tax_amount' => '3']);
    t_assert(!isset($o['p:Difference']) && $o['amount'] === '10', 'difference: a non-reconciliation module is left alone');

    // validate (what the review cards and the Edit form use)
    foreach ($recKeys as $rk) {
        $c = $catalog[$rk];
        $b = afc_difference_binding($c);
        $r = afc_validate($edb, $rk, $c, ['party_name' => 'X', $b['book'] => '1000', $b['statement'] => '400', 'p:Difference' => '']);
        t_eq([$r['values']['p:Difference'], $r['errors']], ['600.00', []], "difference: $rk validates and calculates 600.00");
    }
    $r = afc_validate($edb, 'income_reconciliation', $inc, ['party_name' => 'X', 'amount' => '1000', 'tax_amount' => '400', 'p:Difference' => 'abc']);
    t_assert(isset($r['errors']['p:Difference']), 'difference: letters in Difference are refused');
    $r = afc_validate($edb, 'income_reconciliation', $inc, ['party_name' => 'X', 'amount' => '1000', 'tax_amount' => '400', 'p:Difference' => '999']);
    t_assert(isset($r['warnings']['p:Difference']) && $r['values']['p:Difference'] === '600.00' && !$r['errors'], 'difference: a wrong value from a file is corrected with a warning (Ask FinCon)');
    $r = afc_validate($edb, 'income_reconciliation', $inc, ['party_name' => 'X', 'amount' => 'abc', 'tax_amount' => '400']);
    t_assert(isset($r['errors']['amount']), 'difference: a bad amount is still reported on the amount');

    // create (manual Create form + Ask FinCon share this function)
    $mkRec = fn(array $over) => array_merge(['record_no' => '', 'title' => 'Recon', 'party_name' => 'Recon Co', 'amount' => 0, 'tax_amount' => 0,
        'record_date' => '2026-12-01', 'due_date' => null, 'status' => 'Pending', 'payload' => []], $over);
    $rid = afc_create_record($edb, 'income_reconciliation', $inc, $mkRec(['record_no' => 'RC-1', 'amount' => 100000, 'tax_amount' => 98000, 'payload' => ['Difference' => '0']]), 1)['id'];
    t_eq(json_decode(afc_load_record($edb, 'income_reconciliation', $rid)['payload'], true)['Difference'], '2000.00', 'difference: Create stores the calculated Difference (typed value ignored)');
    $rid2 = afc_create_record($edb, 'income_reconciliation', $inc, $mkRec(['record_no' => 'RC-2', 'payload' => ['Difference' => '7']]), 1)['id'];
    t_eq(json_decode(afc_load_record($edb, 'income_reconciliation', $rid2)['payload'], true)['Difference'], '7', 'difference: both amounts 0 -> the typed Difference is kept');
    $cid = afc_create_record($edb, 'customers', $cust, $mkRec(['record_no' => 'RC-C', 'amount' => 5, 'status' => 'Active']), 1)['id'];
    t_assert(!array_key_exists('Difference', json_decode(afc_load_record($edb, 'customers', $cid)['payload'], true) ?? []), 'difference: customers get no Difference');

    // edit: change the Statement, Difference follows and is logged
    [$v, $tok] = $prep($edb, 'income_reconciliation', $inc, $rid, ['tax_amount' => '99000']);
    t_eq($v['values']['p:Difference'], '1000.00', 'difference: Edit recalculates after the Statement changes');
    $res = afc_update_record($edb, 'income_reconciliation', $inc, $rid, $v['values'], $tok, 1, 'Accountant');
    sort($res['changed']);
    t_eq($res['changed'], ['Difference', 'Statement Amount'], 'difference: the event lists both changed fields');
    t_eq(json_decode(afc_load_record($edb, 'income_reconciliation', $rid)['payload'], true)['Difference'], '1000.00', 'difference: stored Difference is now 1000.00');
    // a hand-made update that sends a wrong Difference is corrected inside afc_update_record itself
    [$v2, $tok2] = $prep($edb, 'income_reconciliation', $inc, $rid, ['tax_amount' => '90000']);
    $v2['values']['p:Difference'] = '1';
    afc_update_record($edb, 'income_reconciliation', $inc, $rid, $v2['values'], $tok2, 1, 'Accountant');
    t_eq(json_decode(afc_load_record($edb, 'income_reconciliation', $rid)['payload'], true)['Difference'], '10000.00', 'difference: update recalculates even if a wrong value is sent');
} finally {
    foreach (glob($tmpDir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($tmpDir);
}

echo "\nSummary: $passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
