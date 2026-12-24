<?php
// Ask FinCon: reads text, CSV, Excel (.xlsx) and Word (.docx) files with PHP's built-in zip support.
// No extra installs. Nothing is stored: the uploaded file is only read and then discarded by PHP.

const AFC_NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
const AFC_NS_REL  = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
const AFC_NS_W    = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
const AFC_MAX_ROWS = 300;
const AFC_MAX_COLS = 60;

function afc_zip_open(string $path): ZipArchive
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Excel and Word files need the PHP zip extension. Please turn on extension=zip in php.ini.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('The file could not be opened. It may be damaged.');
    }
    $total = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $st = $zip->statIndex($i);
        $total += (int)$st['size'];
    }
    if ($zip->numFiles > 2000 || $total > 40 * 1024 * 1024) {
        $zip->close();
        throw new RuntimeException('The file is too large when unpacked.');
    }
    return $zip;
}

function afc_zip_xml(ZipArchive $zip, string $name): ?DOMDocument
{
    $s = $zip->getFromName($name);
    if ($s === false || stripos($s, '<!DOCTYPE') !== false || stripos($s, '<!ENTITY') !== false) {
        return null;
    }
    $d = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $ok = $d->loadXML($s, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_use_internal_errors($prev);
    return $ok ? $d : null;
}

function afc_col_index(string $ref): int
{
    preg_match('/^([A-Z]+)/', strtoupper($ref), $m);
    $n = 0;
    foreach (str_split($m[1] ?? 'A') as $ch) {
        $n = $n * 26 + (ord($ch) - 64);
    }
    return $n - 1;
}

function afc_is_date_format(int $id, array $custom): bool
{
    if (in_array($id, [14, 15, 16, 17, 18, 19, 20, 21, 22, 27, 28, 29, 30, 31, 32, 33, 34, 35, 36, 45, 46, 47, 50, 51, 52, 53, 54, 55, 56, 57, 58], true)) {
        return true;
    }
    if (isset($custom[$id])) {
        $code = preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\./', '', strtolower($custom[$id]));
        return (bool)preg_match('/[dmyhs]/', $code) && !preg_match('/^[#0,.\s%e+\-]*$/', $code);
    }
    return false;
}

function afc_parse_xlsx_sheet(DOMDocument $sd, array $shared, array $xfDate): array
{
    $x = new DOMXPath($sd);
    $x->registerNamespace('m', AFC_NS_MAIN);
    $grid = [];
    $maxCol = 0;
    $rowCount = 0;
    foreach ($x->query('//m:sheetData/m:row') as $row) {
        if (++$rowCount > AFC_MAX_ROWS + 1) {
            break;
        }
        $r = (int)$row->getAttribute('r') ?: $rowCount;
        foreach ($x->query('m:c', $row) as $c) {
            $ci = afc_col_index($c->getAttribute('r'));
            if ($ci >= AFC_MAX_COLS) {
                continue;
            }
            $t = $c->getAttribute('t');
            $s = $c->getAttribute('s');
            $vNode = $x->query('m:v', $c)->item(0);
            $v = $vNode ? $vNode->textContent : '';
            if ($t === 's') {
                $val = $shared[(int)$v] ?? '';
            } elseif ($t === 'inlineStr') {
                $val = '';
                foreach ($x->query('.//m:t', $c) as $tn) {
                    $val .= $tn->textContent;
                }
            } elseif ($t === 'b') {
                $val = $v === '1' ? 'TRUE' : 'FALSE';
            } elseif ($t === 'e') {
                $val = '';
            } elseif ($t === 'str') {
                $val = $v;
            } else {                                              // number
                if ($v !== '' && is_numeric($v)) {
                    if ($s !== '' && !empty($xfDate[(int)$s])) {
                        $n = (int)floor((float)$v);
                        $dt = new DateTime('1899-12-30');
                        $dt->modify(($n >= 0 ? '+' : '') . $n . ' days');
                        $val = $dt->format('Y-m-d');
                    } else {
                        $f = (float)$v;
                        $val = (abs($f) < 1e15 && floor($f) == $f) ? sprintf('%.0f', $f) : rtrim(rtrim(sprintf('%.10F', $f), '0'), '.');
                    }
                } else {
                    $val = $v;
                }
            }
            $grid[$r][$ci] = trim((string)$val);
            $maxCol = max($maxCol, $ci);
        }
    }
    ksort($grid);
    $rows = [];
    foreach ($grid as $cells) {
        $line = [];
        for ($i = 0; $i <= $maxCol; $i++) {
            $line[] = $cells[$i] ?? '';
        }
        $rows[] = $line;
    }
    return $rows;
}

// Returns rows of the first sheet (default), or [sheetName => rows] when $allSheets is true.
function afc_read_xlsx(string $path, bool $allSheets = false): array
{
    $zip = afc_zip_open($path);

    // shared strings
    $shared = [];
    if (($d = afc_zip_xml($zip, 'xl/sharedStrings.xml'))) {
        $x = new DOMXPath($d);
        $x->registerNamespace('m', AFC_NS_MAIN);
        foreach ($x->query('//m:si') as $si) {
            $t = '';
            foreach ($x->query('.//m:t', $si) as $tn) {
                if ($tn->parentNode->nodeName !== 'rPh') {
                    $t .= $tn->textContent;
                }
            }
            $shared[] = $t;
        }
    }

    // which cell styles are dates
    $custom = [];
    $xfDate = [];
    if (($d = afc_zip_xml($zip, 'xl/styles.xml'))) {
        $x = new DOMXPath($d);
        $x->registerNamespace('m', AFC_NS_MAIN);
        foreach ($x->query('//m:numFmts/m:numFmt') as $nf) {
            $custom[(int)$nf->getAttribute('numFmtId')] = $nf->getAttribute('formatCode');
        }
        $i = 0;
        foreach ($x->query('//m:cellXfs/m:xf') as $xf) {
            $xfDate[$i++] = afc_is_date_format((int)$xf->getAttribute('numFmtId'), $custom);
        }
    }

    // discover all sheets in workbook order
    $sheetEntries = [];
    if (($wb = afc_zip_xml($zip, 'xl/workbook.xml')) && ($rels = afc_zip_xml($zip, 'xl/_rels/workbook.xml.rels'))) {
        $relMap = [];
        foreach ($rels->getElementsByTagName('Relationship') as $rel) {
            $relMap[$rel->getAttribute('Id')] = $rel->getAttribute('Target');
        }
        $wx = new DOMXPath($wb);
        $wx->registerNamespace('m', AFC_NS_MAIN);
        $wx->registerNamespace('r', AFC_NS_REL);
        foreach ($wx->query('//m:sheets/m:sheet') as $sheetNode) {
            $rid = $sheetNode->getAttributeNS(AFC_NS_REL, 'id');
            if ($rid === '') {
                $rid = $sheetNode->getAttribute('r:id');
            }
            $target = $relMap[$rid] ?? '';
            if ($target === '' || strpos($target, '..') !== false) {
                continue;
            }
            $target = ltrim($target, '/');
            if (strpos($target, './') === 0) {
                $target = substr($target, 2);
            }
            $sheetPath = (strpos($target, 'xl/') === 0) ? $target : 'xl/' . $target;
            $name = trim((string)$sheetNode->getAttribute('name'));
            $sheetEntries[] = [
                'name' => ($name !== '') ? $name : 'Sheet ' . (count($sheetEntries) + 1),
                'path' => $sheetPath,
            ];
        }
    }
    if (!$sheetEntries) {
        $sheetEntries[] = ['name' => 'Sheet1', 'path' => 'xl/worksheets/sheet1.xml'];
    }

    if (!$allSheets) {
        $sd = afc_zip_xml($zip, $sheetEntries[0]['path']);
        $zip->close();
        if (!$sd) {
            throw new RuntimeException('The first sheet of the Excel file could not be read.');
        }
        return afc_parse_xlsx_sheet($sd, $shared, $xfDate);
    }

    $sheets = [];
    foreach ($sheetEntries as $entry) {
        $sd = afc_zip_xml($zip, $entry['path']);
        if (!$sd) {
            continue;
        }
        $label = $entry['name'];
        $n = 2;
        while (isset($sheets[$label])) {
            $label = $entry['name'] . ' (' . $n++ . ')';
        }
        $sheets[$label] = afc_parse_xlsx_sheet($sd, $shared, $xfDate);
    }
    $zip->close();
    if (!$sheets) {
        throw new RuntimeException('The Excel file could not be read.');
    }
    return $sheets;
}

function afc_dom_text(DOMNode $node, DOMXPath $x): string
{
    $out = '';
    foreach ($x->query('.//w:t | .//w:tab | .//w:br', $node) as $n) {
        if ($n->localName === 't') {
            $out .= $n->textContent;
        } elseif ($n->localName === 'tab') {
            $out .= ' ';
        } else {
            $out .= "\n";
        }
    }
    return trim($out);
}

// Returns ['paragraphs' => [...], 'tables' => [rows...], 'text' => everything as plain text]
function afc_read_docx(string $path): array
{
    $zip = afc_zip_open($path);
    $d = afc_zip_xml($zip, 'word/document.xml');
    $zip->close();
    if (!$d) {
        throw new RuntimeException('The Word file could not be read.');
    }
    $x = new DOMXPath($d);
    $x->registerNamespace('w', AFC_NS_W);

    $paras = [];
    $tables = [];
    $lines = [];
    $body = $x->query('//w:body')->item(0);
    if ($body) {
        foreach ($body->childNodes as $child) {
            if ($child->localName === 'p') {
                $t = afc_dom_text($child, $x);
                if ($t !== '') {
                    $paras[] = $t;
                    $lines[] = $t;
                }
            } elseif ($child->localName === 'tbl') {
                $rows = [];
                foreach ($x->query('w:tr', $child) as $tr) {
                    $cells = [];
                    foreach ($x->query('w:tc', $tr) as $tc) {
                        $cells[] = preg_replace('/\s+/', ' ', afc_dom_text($tc, $x));
                    }
                    $rows[] = $cells;
                    if (count($rows) >= AFC_MAX_ROWS + 1) {
                        break;
                    }
                }
                $tables[] = $rows;
                foreach ($rows as $r) {
                    $lines[] = implode(' | ', $r);
                }
            }
        }
    }
    return ['paragraphs' => $paras, 'tables' => $tables, 'text' => implode("\n", $lines)];
}

function afc_to_utf8(string $s): string
{
    $s = preg_replace('/^\xEF\xBB\xBF/', '', $s);
    if (!mb_check_encoding($s, 'UTF-8')) {
        $s = mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }
    return $s;
}

function afc_read_csv(string $path): array
{
    $s = afc_to_utf8((string)file_get_contents($path));
    $first = strtok($s, "\n");
    $delims = [',' => substr_count((string)$first, ','), ';' => substr_count((string)$first, ';'), "\t" => substr_count((string)$first, "\t")];
    arsort($delims);
    $delim = array_key_first($delims);

    $fh = fopen('php://memory', 'r+');
    fwrite($fh, $s);
    rewind($fh);
    $rows = [];
    while (($r = fgetcsv($fh, 0, $delim)) !== false) {
        $rows[] = array_map(fn($c) => trim((string)$c), array_slice($r, 0, AFC_MAX_COLS));
        if (count($rows) > AFC_MAX_ROWS) {
            break;
        }
    }
    fclose($fh);
    return $rows;
}

function afc_read_txt(string $path): string
{
    return trim(afc_to_utf8((string)file_get_contents($path)));
}
