<?php
declare(strict_types=1);

ini_set('memory_limit', '512M');
set_time_limit(120);

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/xlsx_writer.php';
require_once __DIR__ . '/includes/pdf_writer.php';

$format = strtolower((string)($_GET['format'] ?? 'xlsx'));
if (!in_array($format, ['xlsx', 'csv', 'pdf', 'doc', 'json', 'print'], true)) {
    $format = 'xlsx';
}

$type = strtolower((string)($_GET['type'] ?? 'data'));
if (!in_array($type, ['data', 'rekap_umur', 'rekap_pekerjaan', 'rekap_kk'], true)) {
    $type = 'data';
}

$pdo = getDB();
$desa = getDesaInfo();
$f = parseFilters($_GET);
$stamp = date('Ymd_His');

$title = '';
$subtitle = "Desa {$desa['nama_desa']}, Kec. {$desa['kecamatan']}, {$desa['kabupaten']}, {$desa['propinsi']}";
$headers = [];
$rows = [];
$colWidthsXlsx = [];
$colWidthsPdf = [];
$alignsPdf = [];
$summaryLines = [];
$summaryAssoc = [];
$filenameBase = "sedongkidul_{$type}_{$stamp}";

if ($type === 'data') {
    $title = 'Data Penduduk';
    $stats = getSummaryStats($f);
    $tags = describeActiveFilters($f);
    $data = getFilteredPenduduk($f, null, 0);
    $summaryAssoc = $stats;
    $summaryLines = [
        'Filter: ' . implode(' | ', $tags),
        sprintf(
            'Total: %s | Laki-laki: %s | Perempuan: %s | KK Laki-laki: %s | KK Perempuan: %s',
            num($stats['total']), num($stats['laki_laki']), num($stats['perempuan']),
            num($stats['kk_laki']), num($stats['kk_perempuan'])
        ),
    ];

    $headers = [
        'No', 'NIK', 'NKK', 'Nama Lengkap', 'JK', 'Tempat Lahir', 'Tgl Lahir', 'Umur',
        'Pekerjaan', 'Pendidikan', 'Status Kawin', 'Hubungan Keluarga', 'Agama',
        'Dusun', 'RW', 'RT', 'Alamat', 'Status',
    ];
    $colWidthsXlsx = [6, 20, 20, 28, 6, 18, 13, 7, 24, 22, 14, 18, 11, 10, 7, 7, 26, 14];
    $colWidthsPdf = [22, 68, 64, 96, 18, 44, 26, 76, 56, 62, 50, 32, 22, 22, 60];
    $alignsPdf = ['R', 'L', 'L', 'L', 'C', 'L', 'R', 'L', 'L', 'L', 'L', 'C', 'C', 'C', 'L'];

    foreach ($data as $i => $r) {
        $rows[] = [
            $i + 1,
            (string)$r['nik'],
            (string)$r['nkk'],
            (string)$r['nama_lengkap'],
            (string)$r['jenis_kelamin'],
            (string)$r['tempat_lahir'],
            formatTanggal($r['tanggal_lahir']),
            $r['umur'] !== null ? (int)$r['umur'] : '',
            (string)$r['nama_pekerjaan'],
            (string)$r['nama_pendidikan'],
            (string)$r['nama_status_kawin'],
            (string)$r['nama_hubungan'],
            (string)$r['nama_agama'],
            (string)$r['nama_dusun'],
            (string)$r['nama_rw'],
            (string)$r['nama_rt'],
            (string)$r['alamat'],
            keberadaanLabel($r['keberadaan']),
        ];
    }
} elseif ($type === 'rekap_umur') {
    $title = 'Rekap Custom Kelompok Umur (L & P)';
    $brackets = [];
    if (!empty($_GET['brackets'])) {
        foreach (explode('|', (string)$_GET['brackets']) as $part) {
            if (preg_match('/^(.+):(\d+)-(\d+)$/', trim($part), $m)) {
                $brackets[] = ['label' => trim($m[1]), 'min' => (int)$m[2], 'max' => (int)$m[3]];
            }
        }
    }
    if (empty($brackets)) {
        $brackets = [
            ['label' => 'Balita', 'min' => 0, 'max' => 5],
            ['label' => 'Anak-anak', 'min' => 6, 'max' => 12],
            ['label' => 'Remaja', 'min' => 13, 'max' => 17],
            ['label' => 'Dewasa Muda', 'min' => 18, 'max' => 30],
            ['label' => 'Dewasa', 'min' => 31, 'max' => 45],
            ['label' => 'Pra-Lansia', 'min' => 46, 'max' => 59],
            ['label' => 'Lansia', 'min' => 60, 'max' => 120],
        ];
    }

    $baseWhere = buildFilterWhere(array_merge($f, ['umur_min' => null, 'umur_max' => null, 'only_kk' => '', 'hubungan' => '', 'pekerjaan' => '']), 'p');
    $wSql = $baseWhere['sql'] ? ($baseWhere['sql'] . ' AND ') : 'WHERE ';
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN p.jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS L,
            SUM(CASE WHEN p.jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS P,
            SUM(CASE WHEN p.hubungan_keluarga = 1 AND p.jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS kk_L,
            SUM(CASE WHEN p.hubungan_keluarga = 1 AND p.jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS kk_P
        FROM oip_penduduk p
        $wSql p.tanggal_lahir IS NOT NULL AND p.tanggal_lahir > '1900-01-01' AND p.tanggal_lahir <= :r1
          AND TIMESTAMPDIFF(YEAR, p.tanggal_lahir, :r2) BETWEEN :mn AND :mx
    ");

    $headers = ['No', 'Kelompok Umur', 'Rentang', 'Laki-laki', 'Perempuan', 'Total', 'KK Laki-laki', 'KK Perempuan'];
    $colWidthsXlsx = [6, 24, 16, 14, 14, 14, 14, 14];
    $colWidthsPdf = [30, 175, 110, 90, 90, 90, 95, 95];
    $alignsPdf = ['R', 'L', 'C', 'R', 'R', 'R', 'R', 'R'];

    $sumL = $sumP = $sumT = $sumKkL = $sumKkP = 0;
    foreach ($brackets as $i => $b) {
        $params = $baseWhere['params'];
        $params[':r1'] = $f['ref_date'];
        $params[':r2'] = $f['ref_date'];
        $params[':mn'] = $b['min'];
        $params[':mx'] = $b['max'];
        $stmt->execute($params);
        $r = $stmt->fetch() ?: [];
        $L = (int)($r['L'] ?? 0);
        $P = (int)($r['P'] ?? 0);
        $T = (int)($r['total'] ?? 0);
        $kl = (int)($r['kk_L'] ?? 0);
        $kp = (int)($r['kk_P'] ?? 0);
        $sumL += $L; $sumP += $P; $sumT += $T; $sumKkL += $kl; $sumKkP += $kp;
        $rows[] = [$i + 1, $b['label'], $b['min'] . ' - ' . $b['max'] . ' thn', $L, $P, $T, $kl, $kp];
    }
    $rows[] = ['', 'TOTAL', '', $sumL, $sumP, $sumT, $sumKkL, $sumKkP];
    $summaryAssoc = ['total' => $sumT, 'laki_laki' => $sumL, 'perempuan' => $sumP, 'kk_laki' => $sumKkL, 'kk_perempuan' => $sumKkP];
    $summaryLines = ['Per tanggal: ' . formatTanggal($f['ref_date']) . ' | Total: ' . num($sumT) . ' (L: ' . num($sumL) . ', P: ' . num($sumP) . ', KK L: ' . num($sumKkL) . ', KK P: ' . num($sumKkP) . ')'];
} elseif ($type === 'rekap_pekerjaan') {
    $title = 'Rekap Data Pekerjaan';
    $baseWhere = buildFilterWhere(array_merge($f, ['only_kk' => '', 'hubungan' => '', 'pekerjaan' => '']), 'p');
    $joinCond = $baseWhere['sql'] ? str_replace('WHERE ', ' AND ', $baseWhere['sql']) : '';
    $stmt = $pdo->prepare("
        SELECT
            TRIM(pk.nama) AS nama,
            COUNT(p.nik) AS total,
            SUM(CASE WHEN p.jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS L,
            SUM(CASE WHEN p.jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS P,
            SUM(CASE WHEN p.hubungan_keluarga = 1 AND p.jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS kk_L,
            SUM(CASE WHEN p.hubungan_keluarga = 1 AND p.jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS kk_P
        FROM oip_pekerjaan pk
        LEFT JOIN oip_penduduk p ON p.pekerjaan = pk.id $joinCond
        GROUP BY pk.id, pk.nama
        HAVING total > 0
        ORDER BY total DESC, nama ASC
    ");
    $stmt->execute($baseWhere['params']);
    $data = $stmt->fetchAll();

    $headers = ['No', 'Pekerjaan', 'Laki-laki', 'Perempuan', 'Total', 'KK Laki-laki', 'KK Perempuan'];
    $colWidthsXlsx = [6, 36, 14, 14, 14, 14, 14];
    $colWidthsPdf = [32, 290, 90, 90, 90, 95, 95];
    $alignsPdf = ['R', 'L', 'R', 'R', 'R', 'R', 'R'];

    $sumL = $sumP = $sumT = $sumKkL = $sumKkP = 0;
    foreach ($data as $i => $r) {
        $L = (int)$r['L']; $P = (int)$r['P']; $T = (int)$r['total']; $kl = (int)$r['kk_L']; $kp = (int)$r['kk_P'];
        $sumL += $L; $sumP += $P; $sumT += $T; $sumKkL += $kl; $sumKkP += $kp;
        $rows[] = [$i + 1, (string)$r['nama'], $L, $P, $T, $kl, $kp];
    }
    $rows[] = ['', 'TOTAL', $sumL, $sumP, $sumT, $sumKkL, $sumKkP];
    $summaryAssoc = ['total' => $sumT, 'laki_laki' => $sumL, 'perempuan' => $sumP, 'kk_laki' => $sumKkL, 'kk_perempuan' => $sumKkP];
    $summaryLines = ['Total: ' . num($sumT) . ' jiwa | Laki-laki: ' . num($sumL) . ' | Perempuan: ' . num($sumP)];
} else {
    $title = 'Rekap Kepala Keluarga (L & P) per Wilayah';
    $kkFilter = array_merge($f, ['only_kk' => '1', 'hubungan' => '']);
    $kw = buildFilterWhere($kkFilter, 'p');
    $stmt = $pdo->prepare("
        SELECT
            TRIM(COALESCE(d.nama_dusun, '-')) AS nama_dusun,
            TRIM(COALESCE(rw.nama_rw, '-')) AS nama_rw,
            TRIM(COALESCE(rt.nama_rt, '-')) AS nama_rt,
            COUNT(*) AS total,
            SUM(CASE WHEN p.jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS L,
            SUM(CASE WHEN p.jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS P
        FROM oip_penduduk p
        LEFT JOIN oip_dusun d ON d.id_dusun = p.dusun
        LEFT JOIN oip_rw rw ON rw.id_rw = p.rw
        LEFT JOIN oip_rt rt ON rt.id_rt = p.rt
        {$kw['sql']}
        GROUP BY p.dusun, d.nama_dusun, p.rw, rw.nama_rw, p.rt, rt.nama_rt
        ORDER BY p.dusun, rw.nama_rw, rt.nama_rt
    ");
    $stmt->execute($kw['params']);
    $data = $stmt->fetchAll();

    $headers = ['No', 'Dusun', 'RW', 'RT', 'KK Laki-laki', 'KK Perempuan', 'Total KK'];
    $colWidthsXlsx = [6, 16, 10, 10, 15, 15, 14];
    $colWidthsPdf = [35, 130, 80, 80, 150, 150, 150];
    $alignsPdf = ['R', 'L', 'C', 'C', 'R', 'R', 'R'];

    $sumL = $sumP = $sumT = 0;
    foreach ($data as $i => $r) {
        $L = (int)$r['L']; $P = (int)$r['P']; $T = (int)$r['total'];
        $sumL += $L; $sumP += $P; $sumT += $T;
        $rows[] = [$i + 1, 'Dusun ' . $r['nama_dusun'], 'RW ' . $r['nama_rw'], 'RT ' . $r['nama_rt'], $L, $P, $T];
    }
    $rows[] = ['', 'TOTAL', '', '', $sumL, $sumP, $sumT];
    $summaryAssoc = ['kk_total' => $sumT, 'kk_laki' => $sumL, 'kk_perempuan' => $sumP];
    $summaryLines = ['Total KK: ' . num($sumT) . ' | KK Laki-laki: ' . num($sumL) . ' | KK Perempuan: ' . num($sumP)];
}

// ---------- OUTPUT DISPATCH ----------
if ($format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filenameBase . '.csv"');
    $out = fopen('php://output', 'w');
    // UTF-8 BOM for Microsoft Excel
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers, ';');
    foreach ($rows as $row) {
        $csvRow = [];
        foreach ($row as $idx => $val) {
            // Preserve leading zeros / prevent Excel scientific notation for NIK/NKK
            if ($type === 'data' && ($idx === 1 || $idx === 2) && $val !== '') {
                $csvRow[] = '="' . str_replace('"', '""', (string)$val) . '"';
            } else {
                $csvRow[] = $val;
            }
        }
        fputcsv($out, $csvRow, ';');
    }
    fclose($out);
    exit;
}

if ($format === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filenameBase . '.json"');
    $assocRows = [];
    foreach ($rows as $row) {
        $obj = [];
        foreach ($headers as $i => $hName) {
            $obj[$hName] = $row[$i] ?? '';
        }
        $assocRows[] = $obj;
    }
    echo json_encode([
        'title' => $title,
        'desa' => $desa['nama_desa'],
        'kecamatan' => $desa['kecamatan'],
        'kabupaten' => $desa['kabupaten'],
        'exported_at' => date('c'),
        'summary' => $summaryAssoc,
        'total_rows' => count($assocRows),
        'data' => $assocRows,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($format === 'xlsx') {
    $xlsx = new SimpleXlsxWriter();

    // Sheet 1: Ringkasan
    $sumRows = [
        [['v' => strtoupper($title . ' - DESA ' . $desa['nama_desa']), 's' => 2]],
        [$subtitle],
        ['Tanggal Ekspor', date('d/m/Y H:i') . ' WIB'],
        [],
        ['_style' => 1, '_cells' => ['Keterangan', 'Nilai']],
    ];
    foreach ($summaryLines as $sl) {
        $sumRows[] = ['Info', $sl];
    }
    foreach ($summaryAssoc as $k => $v) {
        $label = ucwords(str_replace('_', ' ', (string)$k));
        $sumRows[] = ['_style' => 3, '_cells' => [$label, ['v' => $v, 's' => 4, 'n' => true]]];
    }
    $xlsx->addSheet('Ringkasan', $sumRows, [28, 70]);

    // Sheet 2: Data Utama
    $sheetRows = [
        ['_style' => 1, '_cells' => $headers],
    ];
    foreach ($rows as $rIdx => $row) {
        $isTotal = ($type !== 'data' && $rIdx === count($rows) - 1);
        $styledCells = [];
        foreach ($row as $val) {
            if ($isTotal) {
                $styledCells[] = ['v' => $val, 's' => 5, 'n' => is_int($val) || is_float($val)];
            } elseif (is_int($val) || is_float($val)) {
                $styledCells[] = ['v' => $val, 's' => 4, 'n' => true];
            } else {
                $styledCells[] = ['v' => (string)$val, 's' => 3, 'n' => false];
            }
        }
        $sheetRows[] = $styledCells;
    }
    $xlsx->addSheet($type === 'data' ? 'Data Penduduk' : 'Rekap', $sheetRows, $colWidthsXlsx);
    $xlsx->output($filenameBase . '.xlsx');
}

if ($format === 'pdf') {
    $pdf = new SimplePdfWriter(strtoupper($title), $subtitle, $summaryLines);
    if ($type === 'data') {
        // Selected columns so A4 landscape stays crisp and readable
        $pdfHeaders = ['No', 'NIK', 'Nama Lengkap', 'JK', 'Tgl Lahir', 'Umur', 'Pekerjaan', 'Pendidikan', 'Status Kawin', 'Hubungan', 'Dusun', 'RW', 'RT', 'Alamat', 'Status'];
        $pdfRows = [];
        foreach ($rows as $r) {
            $pdfRows[] = [
                (string)$r[0], (string)$r[1], (string)$r[3], (string)$r[4],
                (string)$r[6], (string)$r[7], (string)$r[8], (string)$r[9],
                (string)$r[10], (string)$r[11], (string)$r[13], (string)$r[14],
                (string)$r[15], (string)$r[16], (string)$r[17],
            ];
        }
        $pdf->addTable($pdfHeaders, [22, 72, 92, 18, 48, 26, 74, 58, 52, 62, 34, 22, 22, 70, 50], $pdfRows,
            ['R', 'L', 'L', 'C', 'L', 'R', 'L', 'L', 'L', 'L', 'C', 'C', 'C', 'L', 'L'], 6.3);
    } else {
        $pdfRows = [];
        foreach ($rows as $r) {
            $pdfRows[] = array_map(static fn($v) => is_numeric($v) && $v !== '' ? num($v) : (string)$v, $r);
        }
        $pdf->addTable($headers, $colWidthsPdf, $pdfRows, $alignsPdf, 8.0);
    }
    $pdf->output($filenameBase . '.pdf');
}

if ($format === 'doc' || $format === 'print') {
    if ($format === 'doc') {
        header('Content-Type: application/msword; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filenameBase . '.doc"');
    } else {
        header('Content-Type: text/html; charset=utf-8');
    }
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title><?= h($title) ?> - Desa <?= h($desa['nama_desa']) ?></title>
  <style>
    @page { size: A4 landscape; margin: 12mm; }
    body { font-family: Arial, sans-serif; font-size: 11px; color: #0f172a; margin: 16px; }
    .kop { text-align: center; border-bottom: 2px solid #0f766e; padding-bottom: 8px; margin-bottom: 12px; }
    .kop h2 { margin: 0; font-size: 16px; color: #0f766e; text-transform: uppercase; }
    .kop p { margin: 3px 0 0; font-size: 11px; color: #475569; }
    .meta { margin-bottom: 10px; font-size: 10.5px; color: #334155; background: #f8fafc; padding: 8px 10px; border: 1px solid #e2e8f0; }
    table { width: 100%; border-collapse: collapse; font-size: 9.5px; }
    th, td { border: 1px solid #cbd5e1; padding: 4px 6px; text-align: left; }
    th { background: #0f766e; color: #fff; font-weight: bold; }
    tr:nth-child(even) td { background: #f8fafc; }
    .print-btn { margin-bottom: 12px; }
    @media print { .print-btn { display: none; } body { margin: 0; } }
  </style>
</head>
<body>
  <?php if ($format === 'print'): ?>
    <div class="print-btn">
      <button onclick="window.print()" style="padding:7px 14px;background:#0f766e;color:#fff;border:0;border-radius:6px;cursor:pointer;font-weight:bold;">Cetak / Simpan sebagai PDF</button>
      <button onclick="window.close()" style="padding:7px 14px;background:#e2e8f0;border:0;border-radius:6px;cursor:pointer;margin-left:6px;">Tutup</button>
    </div>
  <?php endif; ?>
  <div class="kop">
    <h2><?= h($title) ?></h2>
    <p><?= h($subtitle) ?> &bull; Dicetak: <?= date('d/m/Y H:i') ?> WIB</p>
  </div>
  <div class="meta">
    <?php foreach ($summaryLines as $sl): ?>
      <div><?= h($sl) ?></div>
    <?php endforeach; ?>
  </div>
  <table>
    <thead>
      <tr>
        <?php foreach ($headers as $hText): ?>
          <th><?= h($hText) ?></th>
        <?php endforeach; ?>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $row): ?>
        <tr>
          <?php foreach ($row as $val): ?>
            <td><?= h((string)$val) ?></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</body>
</html>
    <?php
    exit;
}
