<?php
/**
 * Pembaca file CSV dan XLSX sederhana (tanpa library eksternal) serta
 * penulis CSV untuk ekspor/template.
 */
declare(strict_types=1);

/**
 * Membaca file unggahan menjadi array baris. Baris pertama = header.
 * @return array<int, array<int, string>>
 */
function read_spreadsheet(string $path, string $originalName): array
{
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if ($ext === 'xlsx') {
        return read_xlsx($path);
    }
    if (in_array($ext, ['csv', 'txt'], true)) {
        return read_csv_file($path);
    }
    throw new RuntimeException('Format file harus .xlsx atau .csv');
}

function read_csv_file(string $path): array
{
    $raw = file_get_contents($path);
    if ($raw === false) {
        throw new RuntimeException('File tidak dapat dibaca.');
    }
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    if (!mb_check_encoding($raw, 'UTF-8')) {
        $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    }
    $first = strtok($raw, "\n") ?: '';
    $delims = [';' => substr_count($first, ';'), ',' => substr_count($first, ','), "\t" => substr_count($first, "\t")];
    arsort($delims);
    $d = (string)array_key_first($delims);
    $fh = fopen('php://temp', 'r+');
    fwrite($fh, $raw);
    rewind($fh);
    $out = [];
    while (($r = fgetcsv($fh, 0, $d, '"', '')) !== false) {
        if ($r === [null]) {
            continue;
        }
        $out[] = array_map(fn($v) => trim((string)$v), $r);
    }
    fclose($fh);
    return $out;
}

function read_xlsx(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Ekstensi PHP zip belum aktif. Simpan file sebagai CSV atau aktifkan ekstensi zip.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('File XLSX tidak valid.');
    }
    $strings = [];
    $ss = $zip->getFromName('xl/sharedStrings.xml');
    if ($ss !== false) {
        $x = simplexml_load_string($ss, 'SimpleXMLElement', LIBXML_NONET);
        foreach ($x->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string)$si->t;
            } else {
                $s = '';
                foreach ($si->r as $r) {
                    $s .= (string)$r->t;
                }
                $strings[] = $s;
            }
        }
    }
    // cari lembar pertama lewat workbook relationships
    $sheetPath = 'xl/worksheets/sheet1.xml';
    $wb = $zip->getFromName('xl/workbook.xml');
    $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
    if ($wb !== false && $rels !== false) {
        $wbx = simplexml_load_string($wb, 'SimpleXMLElement', LIBXML_NONET);
        $wbx->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $first = $wbx->xpath('//m:sheets/m:sheet')[0] ?? null;
        if ($first) {
            $rid = (string)$first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $rx = simplexml_load_string($rels, 'SimpleXMLElement', LIBXML_NONET);
            foreach ($rx->Relationship as $rel) {
                if ((string)$rel['Id'] === $rid) {
                    $t = ltrim((string)$rel['Target'], '/');
                    $sheetPath = str_starts_with($t, 'xl/') ? $t : 'xl/' . $t;
                }
            }
        }
    }
    $sheet = $zip->getFromName($sheetPath);
    $zip->close();
    if ($sheet === false) {
        throw new RuntimeException('Lembar kerja tidak ditemukan di file XLSX.');
    }
    $x = simplexml_load_string($sheet, 'SimpleXMLElement', LIBXML_NONET);
    $out = [];
    foreach ($x->sheetData->row as $row) {
        $line = [];
        foreach ($row->c as $c) {
            $ref = (string)$c['r'];
            $col = xlsx_col_index(preg_replace('/\d+/', '', $ref));
            $type = (string)$c['t'];
            if ($type === 's') {
                $v = $strings[(int)$c->v] ?? '';
            } elseif ($type === 'inlineStr') {
                $v = (string)$c->is->t;
            } else {
                $v = (string)$c->v;
            }
            $line[$col] = trim($v);
        }
        if (!$line) {
            continue;
        }
        $max = max(array_keys($line));
        $filled = [];
        for ($i = 0; $i <= $max; $i++) {
            $filled[] = $line[$i] ?? '';
        }
        $out[] = $filled;
    }
    return $out;
}

function xlsx_col_index(string $letters): int
{
    $n = 0;
    foreach (str_split(strtoupper($letters)) as $ch) {
        $n = $n * 26 + (ord($ch) - 64);
    }
    return $n - 1;
}

/**
 * Ubah baris spreadsheet menjadi array asosiatif berdasarkan header
 * (header dinormalkan: huruf kecil, spasi -> _).
 */
function rows_assoc(array $rows): array
{
    if (!$rows) {
        return [];
    }
    $head = array_map(fn($h) => trim(preg_replace('/[^a-z0-9]+/', '_', strtolower((string)$h)), '_'), array_shift($rows));
    $out = [];
    foreach ($rows as $r) {
        if (implode('', $r) === '') {
            continue;
        }
        $a = [];
        foreach ($head as $i => $h) {
            if ($h !== '') {
                $a[$h] = $r[$i] ?? '';
            }
        }
        $out[] = $a;
    }
    return $out;
}

/** Normalisasi tanggal dari berbagai format (termasuk serial Excel). */
function parse_tanggal(?string $v): ?string
{
    $v = trim((string)$v);
    if ($v === '') {
        return null;
    }
    if (is_numeric($v) && (float)$v > 1000 && (float)$v < 80000) {
        return gmdate('Y-m-d', (int)round(((float)$v - 25569) * 86400));
    }
    if (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{4})$#', $v, $m)) {
        return checkdate((int)$m[2], (int)$m[1], (int)$m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : null;
    }
    if (preg_match('#^(\d{4})[/\-.](\d{1,2})[/\-.](\d{1,2})#', $v, $m)) {
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : null;
    }
    $t = strtotime($v);
    return $t ? date('Y-m-d', $t) : null;
}

/** Kirim CSV ke browser (dibuka langsung oleh Excel). */
function send_csv(string $filename, array $header, array $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $header, ';', '"', '');
    foreach ($rows as $r) {
        fputcsv($out, array_values($r), ';', '"', '');
    }
    fclose($out);
    exit;
}
