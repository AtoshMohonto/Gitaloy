<?php
/** Excel (.xlsx) and CSV files: writing for downloads, reading for imports. */
require_once __DIR__ . '/zip.php';

/**
 * Sends sheets as an Excel file or, for a single sheet, as CSV, and stops.
 * $sheets: [sheet name => rows]; the first row is the heading. Texts stay texts
 * (phone numbers keep their first 0); int and float values become numbers.
 */
function sendSpreadsheet(string $fileName, array $sheets, string $format = 'xlsx'): never
{
    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $fileName . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // Excel needs this to show Bangla
        foreach (reset($sheets) as $row) {
            fputcsv($out, array_map('csvSafe', array_values($row)), ',', '"', '');
        }
        exit;
    }
    $path = tempnam(sys_get_temp_dir(), 'git');
    register_shutdown_function(fn() => @unlink($path));
    writeXlsx($path, $sheets);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $fileName . '.xlsx"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

/** A text starting with = + - @ would run as a formula when the CSV is opened in Excel. */
function csvSafe(mixed $value): string
{
    $value = (string) $value;
    return is_numeric($value) || !preg_match('/^[=+\-@\t\r]/', $value) ? $value : "'" . $value;
}

function writeXlsx(string $path, array $sheets): void
{
    $zip = new ZipWriter($path);
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $types = $list = $links = '';
    $n = 0;
    foreach ($sheets as $name => $rows) {
        $n++;
        $safe = htmlspecialchars(mb_substr(preg_replace('~[\\\\/?*\[\]:]~u', ' ', (string) $name), 0, 31), ENT_XML1 | ENT_QUOTES);
        $types .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $list .= '<sheet name="' . $safe . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
        $links .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
        $zip->add("xl/worksheets/sheet$n.xml", xlsxSheet($xml, $rows));
    }
    $zip->addString('[Content_Types].xml', $xml . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $types . '</Types>');
    $zip->addString('_rels/.rels', $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addString('xl/workbook.xml', $xml . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $list . '</sheets></workbook>');
    $zip->addString('xl/_rels/workbook.xml.rels', $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $links . '<Relationship Id="rIdS" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    // Style 1 = bold heading; style 2 = text, so Excel never turns a phone number or date into something else.
    $zip->addString('xl/styles.xml', $xml . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="3"><xf xfId="0"/><xf xfId="0" fontId="1" applyFont="1"/><xf xfId="0" numFmtId="49" applyNumberFormat="1"/></cellXfs></styleSheet>');
    $zip->close();
}

function xlsxSheet(string $xml, iterable $rows): Generator
{
    yield $xml . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="60" width="18" style="2" customWidth="1"/></cols><sheetData>';
    $r = 0;
    foreach ($rows as $row) {
        $r++;
        $line = '<row r="' . $r . '">';
        foreach (array_values($row) as $c => $value) {
            $ref = xlsxColumn($c) . $r;
            if ($value === null || $value === '') {
                continue;
            }
            if (is_int($value) || is_float($value)) {
                $line .= '<c r="' . $ref . '"><v>' . $value . '</v></c>';
            } else {
                // Characters XML does not allow would make the whole file unreadable.
                $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value);
                $line .= '<c r="' . $ref . '" t="inlineStr" s="' . ($r === 1 ? 1 : 2) . '"><is><t xml:space="preserve">' . htmlspecialchars($text, ENT_XML1 | ENT_SUBSTITUTE) . '</t></is></c>';
            }
        }
        yield $line . '</row>';
    }
    yield '</sheetData></worksheet>';
}

/** 0 => A, 25 => Z, 26 => AA */
function xlsxColumn(int $index): string
{
    $name = '';
    for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
        $name = chr(65 + ($index - 1) % 26) . $name;
    }
    return $name;
}

/** Rows of an uploaded .xlsx or .csv file; every cell is a text. */
function readSpreadsheetUpload(array $file, int $maxMb = 5): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Please choose an Excel or CSV file.');
    }
    if ((int) $file['size'] > $maxMb * 1048576) {
        throw new RuntimeException('This file is too large.');
    }
    $start = (string) file_get_contents($file['tmp_name'], false, null, 0, 4);
    if (str_starts_with($start, "PK\x03\x04")) {
        return readXlsx($file['tmp_name']);
    }
    if (str_starts_with($start, "\xD0\xCF\x11\xE0")) {
        throw new RuntimeException('This is an old Excel file (.xls). Save it as .xlsx or CSV and try again.');
    }
    return readCsv((string) file_get_contents($file['tmp_name']));
}

/** CSV as saved by Excel, Google Sheets or a phone: comma, semicolon or tab; UTF-8 or UTF-16. */
function readCsv(string $data): array
{
    if (str_starts_with($data, "\xFF\xFE")) {
        $data = mb_convert_encoding(substr($data, 2), 'UTF-8', 'UTF-16LE');
    } elseif (str_starts_with($data, "\xFE\xFF")) {
        $data = mb_convert_encoding(substr($data, 2), 'UTF-8', 'UTF-16BE');
    }
    $data = str_starts_with($data, "\xEF\xBB\xBF") ? substr($data, 3) : $data;
    if (!mb_check_encoding($data, 'UTF-8')) {
        throw new RuntimeException('The letters in this file cannot be read. In Excel choose “CSV UTF-8” or save as .xlsx.');
    }
    $firstLine = strtok($data, "\r\n") ?: '';
    $counts = array_map(fn($mark) => substr_count($firstLine, $mark), [',' => ',', ';' => ';', "\t" => "\t"]);
    arsort($counts);
    $handle = fopen('php://temp', 'w+');
    fwrite($handle, $data);
    rewind($handle);
    $rows = [];
    while (($row = fgetcsv($handle, null, (string) array_key_first($counts), '"', '')) !== false) {
        // The quote mark added by csvSafe() goes away again.
        $row = array_map(fn($cell) => preg_replace("/^'(?=[=+\-@\t\r])/", '', trim((string) $cell)), $row);
        if (implode('', $row) !== '') {
            $rows[] = $row;
        }
    }
    fclose($handle);
    return $rows;
}

/** First sheet of an Excel file. */
function readXlsx(string $path): array
{
    $zip = new ZipReader($path);
    $sheet = null;
    foreach ($zip->names() as $name) { // the sheet with the lowest number comes first
        if (preg_match('~^xl/worksheets/sheet(\d+)\.xml$~', $name, $m) && ($sheet === null || (int) $m[1] < $sheet[0])) {
            $sheet = [(int) $m[1], $name];
        }
    }
    if ($sheet === null) {
        throw new RuntimeException('This file could not be read.');
    }
    $shared = [];
    if ($zip->has('xl/sharedStrings.xml')) {
        foreach (loadXml($zip->read('xl/sharedStrings.xml'))->si as $item) {
            $shared[] = xlsxText($item);
        }
    }
    $rows = [];
    foreach (loadXml($zip->read($sheet[1]))->sheetData->row as $row) {
        $cells = [];
        $next = 0;
        foreach ($row->c as $cell) {
            $column = preg_replace('/\d+/', '', (string) $cell['r']);
            $index = $column === '' ? $next : array_reduce(str_split($column), fn($sum, $letter) => $sum * 26 + ord($letter) - 64, 0) - 1;
            if ($index > 200) {
                break;
            }
            $value = match ((string) $cell['t']) {
                's' => $shared[(int) $cell->v] ?? '',
                'inlineStr' => xlsxText($cell->is),
                default => (string) $cell->v,
            };
            $cells[$index] = trim($value);
            $next = $index + 1;
        }
        if (implode('', $cells) !== '') {
            $full = array_fill(0, max(array_keys($cells)) + 1, '');
            $rows[] = array_replace($full, $cells);
        }
    }
    return $rows;
}

function loadXml(string $data): SimpleXMLElement
{
    // A document type is never needed in Excel files and could be used for attacks.
    $xml = str_contains($data, '<!DOCTYPE') ? false : @simplexml_load_string($data, SimpleXMLElement::class, LIBXML_NONET);
    if ($xml === false) {
        throw new RuntimeException('This file could not be read.');
    }
    return $xml;
}

/** Text of a cell, also when parts of it have their own colour or font. */
function xlsxText(SimpleXMLElement $item): string
{
    $text = (string) $item->t;
    foreach ($item->r as $run) {
        $text .= (string) $run->t;
    }
    return $text;
}

/**
 * A date typed in a sheet as YYYY-MM-DD, null when the cell is empty. Excel's own
 * date numbers and 25/12/2015 also work; 5/6/2015 is refused because nobody can
 * tell whether it means June or May.
 */
function sheetDate(string $text): ?string
{
    $text = trim(latinDigits($text));
    if ($text === '') {
        return null;
    }
    if (preg_match('/^\d{5}(\.\d+)?$/', $text)) {
        return date('Y-m-d', gmmktime(12, 0, 0, 12, 30, 1899) + (int) $text * 86400);
    }
    if (preg_match('~^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})~', $text, $m)) {
        [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    } elseif (preg_match('~^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$~', $text, $m)) {
        [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        if ($month > 12) {
            [$day, $month] = [$month, $day];
        } elseif ($day <= 12 && $day !== $month) {
            throw new RuntimeException(t('The date “%s” is not clear. Write it as 2015-12-25.', $text));
        }
    } else {
        throw new RuntimeException(t('The date “%s” is not clear. Write it as 2015-12-25.', $text));
    }
    if (!checkdate($month, $day, $year)) {
        throw new RuntimeException(t('The date “%s” is not clear. Write it as 2015-12-25.', $text));
    }
    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}
