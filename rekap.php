<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

$tab = in_array($_GET['tab'] ?? 'umur', ['umur', 'pekerjaan', 'kk'], true) ? (string)$_GET['tab'] : 'umur';
$activeNav = match ($tab) {
    'pekerjaan' => 'rekap_pekerjaan',
    'kk' => 'rekap_kk',
    default => 'rekap_umur',
};
$pageTitle = match ($tab) {
    'pekerjaan' => 'Rekap Data Pekerjaan',
    'kk' => 'Rekap Kepala Keluarga (L/P)',
    default => 'Rekap Custom Kelompok Umur (L/P)',
};

$pdo = getDB();
$lookups = getLookups();
$f = parseFilters($_GET);

// Common sub-filter for all tabs
$baseWhere = buildFilterWhere([
    'q' => '', 'jk' => '', 'umur_min' => ($tab === 'umur' ? null : $f['umur_min']),
    'umur_max' => ($tab === 'umur' ? null : $f['umur_max']), 'ref_date' => $f['ref_date'],
    'pekerjaan' => '', 'hubungan' => '', 'only_kk' => '',
    'dusun' => $f['dusun'], 'rw' => $f['rw'], 'rt' => $f['rt'],
    'agama' => '', 'pendidikan' => '', 'status_kawin' => '', 'status_tinggal' => '',
    'keberadaan' => $f['keberadaan'], 'sort' => 'nama', 'dir' => 'asc', 'per_page' => 50, 'page' => 1,
], 'p');

// Default custom brackets
$defaultBrackets = [
    ['label' => 'Balita', 'min' => 0, 'max' => 5],
    ['label' => 'Anak-anak', 'min' => 6, 'max' => 12],
    ['label' => 'Remaja', 'min' => 13, 'max' => 17],
    ['label' => 'Dewasa Muda', 'min' => 18, 'max' => 30],
    ['label' => 'Dewasa', 'min' => 31, 'max' => 45],
    ['label' => 'Pra-Lansia', 'min' => 46, 'max' => 59],
    ['label' => 'Lansia', 'min' => 60, 'max' => 120],
];

$brackets = [];
if (!empty($_GET['b_min']) && is_array($_GET['b_min']) && !empty($_GET['b_max']) && is_array($_GET['b_max'])) {
    foreach ($_GET['b_min'] as $idx => $minVal) {
        $maxVal = $_GET['b_max'][$idx] ?? '';
        if ($minVal === '' && $maxVal === '') {
            continue;
        }
        $mn = max(0, min(150, (int)$minVal));
        $mx = $maxVal === '' ? 150 : max(0, min(150, (int)$maxVal));
        if ($mn > $mx) {
            [$mn, $mx] = [$mx, $mn];
        }
        $lbl = trim((string)($_GET['b_label'][$idx] ?? ''));
        if ($lbl === '') {
            $lbl = "{$mn}–{$mx} Tahun";
        }
        $brackets[] = ['label' => $lbl, 'min' => $mn, 'max' => $mx];
    }
}
if (empty($brackets)) {
    $brackets = $defaultBrackets;
}

// Compute data per tab
$umurResults = [];
$singleUmurResult = null;
$singleMin = isset($_GET['single_min']) && $_GET['single_min'] !== '' ? max(0, min(150, (int)$_GET['single_min'])) : null;
$singleMax = isset($_GET['single_max']) && $_GET['single_max'] !== '' ? max(0, min(150, (int)$_GET['single_max'])) : null;

$jobResults = [];
$kkByWilayah = [];
$kkByKawin = [];
$kkByJob = [];
$kkByAge = [];
$kkStats = ['total' => 0, 'laki_laki' => 0, 'perempuan' => 0];

$exportBracketParams = [];
foreach ($brackets as $b) {
    $exportBracketParams[] = $b['label'] . ':' . $b['min'] . '-' . $b['max'];
}

if ($tab === 'umur') {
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

    foreach ($brackets as $b) {
        $params = $baseWhere['params'];
        $params[':r1'] = $f['ref_date'];
        $params[':r2'] = $f['ref_date'];
        $params[':mn'] = $b['min'];
        $params[':mx'] = $b['max'];
        $stmt->execute($params);
        $r = $stmt->fetch() ?: [];
        $umurResults[] = [
            'label' => $b['label'],
            'min' => $b['min'],
            'max' => $b['max'],
            'L' => (int)($r['L'] ?? 0),
            'P' => (int)($r['P'] ?? 0),
            'total' => (int)($r['total'] ?? 0),
            'kk_L' => (int)($r['kk_L'] ?? 0),
            'kk_P' => (int)($r['kk_P'] ?? 0),
        ];
    }

    if ($singleMin !== null || $singleMax !== null) {
        $smn = $singleMin ?? 0;
        $smx = $singleMax ?? 150;
        if ($smn > $smx) {
            [$smn, $smx] = [$smx, $smn];
        }
        $params = $baseWhere['params'];
        $params[':r1'] = $f['ref_date'];
        $params[':r2'] = $f['ref_date'];
        $params[':mn'] = $smn;
        $params[':mx'] = $smx;
        $stmt->execute($params);
        $r = $stmt->fetch() ?: [];
        $singleUmurResult = [
            'min' => $smn,
            'max' => $smx,
            'L' => (int)($r['L'] ?? 0),
            'P' => (int)($r['P'] ?? 0),
            'total' => (int)($r['total'] ?? 0),
            'kk_L' => (int)($r['kk_L'] ?? 0),
            'kk_P' => (int)($r['kk_P'] ?? 0),
        ];
    }
} elseif ($tab === 'pekerjaan') {
    $showZero = !empty($_GET['show_zero']);
    $jobSort = $_GET['job_sort'] ?? 'total_desc';
    $jobOrder = match ($jobSort) {
        'nama_asc' => 'TRIM(pk.nama) ASC',
        'l_desc' => 'L DESC, total DESC',
        'p_desc' => 'P DESC, total DESC',
        default => 'total DESC, TRIM(pk.nama) ASC',
    };
    $joinCond = $baseWhere['sql'] ? str_replace('WHERE ', ' AND ', $baseWhere['sql']) : '';
    $having = $showZero ? '' : 'HAVING total > 0';
    $sql = "
        SELECT
            pk.id,
            TRIM(pk.nama) AS nama,
            COUNT(p.nik) AS total,
            SUM(CASE WHEN p.jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS L,
            SUM(CASE WHEN p.jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS P,
            SUM(CASE WHEN p.hubungan_keluarga = 1 AND p.jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS kk_L,
            SUM(CASE WHEN p.hubungan_keluarga = 1 AND p.jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS kk_P
        FROM oip_pekerjaan pk
        LEFT JOIN oip_penduduk p ON p.pekerjaan = pk.id $joinCond
        GROUP BY pk.id, pk.nama
        $having
        ORDER BY $jobOrder
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($baseWhere['params']);
    $jobResults = $stmt->fetchAll();
} else {
    // Kepala Keluarga tab
    $kkFilter = [
        'q' => '', 'jk' => '', 'umur_min' => $f['umur_min'], 'umur_max' => $f['umur_max'],
        'ref_date' => $f['ref_date'], 'pekerjaan' => '', 'hubungan' => '', 'only_kk' => '1',
        'dusun' => $f['dusun'], 'rw' => $f['rw'], 'rt' => $f['rt'],
        'agama' => '', 'pendidikan' => '', 'status_kawin' => '', 'status_tinggal' => '',
        'keberadaan' => $f['keberadaan'], 'sort' => 'nama', 'dir' => 'asc', 'per_page' => 50, 'page' => 1,
    ];
    $kkStats = getSummaryStats($kkFilter);
    $kw = buildFilterWhere($kkFilter, 'p');

    // KK per Dusun / RW / RT
    $stmt = $pdo->prepare("
        SELECT
            p.dusun, TRIM(COALESCE(d.nama_dusun, '-')) AS nama_dusun,
            p.rw, TRIM(COALESCE(rw.nama_rw, '-')) AS nama_rw,
            p.rt, TRIM(COALESCE(rt.nama_rt, '-')) AS nama_rt,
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
    $kkByWilayah = $stmt->fetchAll();

    // KK per Status Kawin
    $stmt = $pdo->prepare("
        SELECT
            p.status_kawin AS id,
            TRIM(COALESCE(sk.nama, 'Tidak Diketahui')) AS nama,
            COUNT(*) AS total,
            SUM(CASE WHEN p.jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS L,
            SUM(CASE WHEN p.jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS P
        FROM oip_penduduk p
        LEFT JOIN oip_status_kawin sk ON sk.id = p.status_kawin
        {$kw['sql']}
        GROUP BY p.status_kawin, sk.nama
        ORDER BY total DESC
    ");
    $stmt->execute($kw['params']);
    $kkByKawin = $stmt->fetchAll();

    // KK per Top 15 Pekerjaan
    $stmt = $pdo->prepare("
        SELECT
            p.pekerjaan AS id,
            TRIM(COALESCE(pk.nama, 'Tidak Diketahui')) AS nama,
            COUNT(*) AS total,
            SUM(CASE WHEN p.jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS L,
            SUM(CASE WHEN p.jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS P
        FROM oip_penduduk p
        LEFT JOIN oip_pekerjaan pk ON pk.id = p.pekerjaan
        {$kw['sql']}
        GROUP BY p.pekerjaan, pk.nama
        ORDER BY total DESC
        LIMIT 15
    ");
    $stmt->execute($kw['params']);
    $kkByJob = $stmt->fetchAll();

    // KK per Kelompok Umur
    $kkAgeBrackets = [['17–24 thn', 17, 24], ['25–35 thn', 25, 35], ['36–45 thn', 36, 45], ['46–59 thn', 46, 59], ['60+ thn', 60, 150]];
    $stmtAge = $pdo->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN p.jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS L,
            SUM(CASE WHEN p.jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS P
        FROM oip_penduduk p
        {$kw['sql']} AND p.tanggal_lahir IS NOT NULL AND p.tanggal_lahir > '1900-01-01' AND p.tanggal_lahir <= :kr1
          AND TIMESTAMPDIFF(YEAR, p.tanggal_lahir, :kr2) BETWEEN :kmn AND :kmx
    ");
    foreach ($kkAgeBrackets as [$lbl, $mn, $mx]) {
        $params = $kw['params'];
        $params[':kr1'] = $f['ref_date'];
        $params[':kr2'] = $f['ref_date'];
        $params[':kmn'] = $mn;
        $params[':kmx'] = $mx;
        $stmtAge->execute($params);
        $r = $stmtAge->fetch() ?: [];
        $kkByAge[] = ['label' => $lbl, 'min' => $mn, 'max' => $mx, 'total' => (int)($r['total'] ?? 0), 'L' => (int)($r['L'] ?? 0), 'P' => (int)($r['P'] ?? 0)];
    }
}

$exportCommon = [
    'dusun' => $f['dusun'],
    'rw' => $f['rw'],
    'rt' => $f['rt'],
    'keberadaan' => $f['keberadaan'],
    'ref_date' => $f['ref_date'],
    'umur_min' => $f['umur_min'],
    'umur_max' => $f['umur_max'],
];
if ($tab === 'umur') {
    $exportCommon['brackets'] = implode('|', $exportBracketParams);
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="tabs no-print">
  <a href="rekap.php?tab=umur" class="tab-link <?= $tab === 'umur' ? 'active' : '' ?>">Custom Umur (L &amp; P)</a>
  <a href="rekap.php?tab=pekerjaan" class="tab-link <?= $tab === 'pekerjaan' ? 'active' : '' ?>">Rekap Pekerjaan</a>
  <a href="rekap.php?tab=kk" class="tab-link <?= $tab === 'kk' ? 'active' : '' ?>">Kepala Keluarga (L &amp; P)</a>
</div>

<?php if ($tab === 'umur'): ?>
  <!-- TAB 1: CUSTOM UMUR -->
  <div class="card no-print">
    <div class="card-header">
      <div>
        <h2 class="card-title">Atur Rentang Umur Custom</h2>
        <div class="card-subtitle">Tambahkan, ubah, atau hapus kelompok umur sesuai kebutuhan laporan Anda.</div>
      </div>
      <a href="rekap.php?tab=umur" class="btn btn-outline btn-xs">Reset Preset</a>
    </div>
    <div class="card-body">
      <form method="get" action="rekap.php">
        <input type="hidden" name="tab" value="umur">
        <div class="form-grid" style="margin-bottom:14px;">
          <div class="form-group">
            <label class="form-label">Dusun</label>
            <select name="dusun" id="selectDusun" class="form-control">
              <option value="">Semua Dusun</option>
              <?php foreach ($lookups['dusun'] as $d): ?>
                <option value="<?= (int)$d['id'] ?>" <?= $f['dusun'] === (string)$d['id'] ? 'selected' : '' ?>>Dusun <?= h($d['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">RW</label>
            <select name="rw" id="selectRw" class="form-control" data-allow-empty="1" data-selected="<?= h($f['rw']) ?>">
              <option value="">Semua RW</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">RT</label>
            <select name="rt" id="selectRt" class="form-control" data-allow-empty="1" data-selected="<?= h($f['rt']) ?>">
              <option value="">Semua RT</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Status Keberadaan</label>
            <select name="keberadaan" class="form-control">
              <option value="0" <?= $f['keberadaan'] === '0' ? 'selected' : '' ?>>Aktif / Hidup</option>
              <option value="all" <?= $f['keberadaan'] === 'all' ? 'selected' : '' ?>>Semua Status</option>
              <option value="1" <?= $f['keberadaan'] === '1' ? 'selected' : '' ?>>Meninggal</option>
              <option value="2" <?= $f['keberadaan'] === '2' ? 'selected' : '' ?>>Pindah</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Per Tanggal</label>
            <input type="date" name="ref_date" class="form-control" value="<?= h($f['ref_date']) ?>">
          </div>
        </div>

        <div class="section-title">Cek 1 Rentang Khusus (Opsional)</div>
        <div class="form-grid" style="max-width:420px;margin-bottom:16px;">
          <div class="form-group">
            <label class="form-label">Umur Min</label>
            <input type="number" name="single_min" class="form-control" min="0" max="150" value="<?= $singleMin !== null ? $singleMin : '' ?>" placeholder="mis. 17">
          </div>
          <div class="form-group">
            <label class="form-label">Umur Max</label>
            <input type="number" name="single_max" class="form-control" min="0" max="150" value="<?= $singleMax !== null ? $singleMax : '' ?>" placeholder="mis. 25">
          </div>
        </div>

        <div class="section-title">Daftar Kelompok Umur (Multi-Rentang)</div>
        <div id="bracketContainer">
          <?php foreach ($brackets as $b): ?>
            <div class="bracket-row">
              <input type="text" name="b_label[]" class="form-control" value="<?= h($b['label']) ?>" placeholder="Label">
              <input type="number" name="b_min[]" class="form-control" min="0" max="150" value="<?= (int)$b['min'] ?>" placeholder="Min">
              <input type="number" name="b_max[]" class="form-control" min="0" max="150" value="<?= (int)$b['max'] ?>" placeholder="Max">
              <button type="button" class="btn btn-danger-outline btn-sm" onclick="this.parentElement.remove()">&times;</button>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="actions-row">
          <button type="button" class="btn btn-outline btn-sm" onclick="addBracketRow('bracketContainer')">+ Tambah Baris Kelompok</button>
          <button type="submit" class="btn btn-primary">Hitung Rekap Umur</button>
        </div>
      </form>
    </div>
  </div>

  <?php if ($singleUmurResult !== null): ?>
    <div class="card">
      <div class="card-header">
        <h2 class="card-title">Hasil Rentang Khusus: <?= $singleUmurResult['min'] ?> – <?= $singleUmurResult['max'] ?> Tahun</h2>
        <a class="btn btn-outline btn-xs" href="data.php?<?= h(queryString($exportCommon, ['umur_min' => $singleUmurResult['min'], 'umur_max' => $singleUmurResult['max']])) ?>">Lihat Daftar Penduduk &rarr;</a>
      </div>
      <div class="card-body">
        <div class="calc-result" style="margin-top:0;">
          <div class="calc-box"><div class="lbl">Total</div><div class="val"><?= num($singleUmurResult['total']) ?></div></div>
          <div class="calc-box l"><div class="lbl">Laki-laki</div><div class="val"><?= num($singleUmurResult['L']) ?></div></div>
          <div class="calc-box p"><div class="lbl">Perempuan</div><div class="val"><?= num($singleUmurResult['P']) ?></div></div>
          <div class="calc-box kk"><div class="lbl">KK Laki-laki</div><div class="val"><?= num($singleUmurResult['kk_L']) ?></div></div>
          <div class="calc-box kk"><div class="lbl">KK Perempuan</div><div class="val"><?= num($singleUmurResult['kk_P']) ?></div></div>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Tabel Rekap Kelompok Umur</h2>
        <div class="card-subtitle">Perhitungan per tanggal <?= h(formatTanggal($f['ref_date'])) ?></div>
      </div>
      <div class="export-bar">
        <a class="btn btn-excel btn-xs" href="export.php?<?= h(queryString($exportCommon, ['format' => 'xlsx', 'type' => 'rekap_umur'])) ?>">Excel (.xlsx)</a>
        <a class="btn btn-csv btn-xs" href="export.php?<?= h(queryString($exportCommon, ['format' => 'csv', 'type' => 'rekap_umur'])) ?>">CSV</a>
        <a class="btn btn-pdf btn-xs" href="export.php?<?= h(queryString($exportCommon, ['format' => 'pdf', 'type' => 'rekap_umur'])) ?>">PDF</a>
        <a class="btn btn-doc btn-xs" href="export.php?<?= h(queryString($exportCommon, ['format' => 'doc', 'type' => 'rekap_umur'])) ?>">Word (.doc)</a>
        <a class="btn btn-json btn-xs" href="export.php?<?= h(queryString($exportCommon, ['format' => 'json', 'type' => 'rekap_umur'])) ?>">JSON</a>
      </div>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Kelompok</th>
            <th class="center">Rentang</th>
            <th class="num">Laki-laki</th>
            <th class="num">Perempuan</th>
            <th class="num">Total</th>
            <th class="num">KK L</th>
            <th class="num">KK P</th>
            <th style="width:160px;">Grafik L / P</th>
            <th class="center no-print">Daftar</th>
          </tr>
        </thead>
        <tbody>
          <?php
          $sumL = $sumP = $sumT = $sumKkL = $sumKkP = 0;
          foreach ($umurResults as $r):
              $sumL += $r['L']; $sumP += $r['P']; $sumT += $r['total']; $sumKkL += $r['kk_L']; $sumKkP += $r['kk_P'];
              $wL = $r['total'] > 0 ? ($r['L'] / $r['total']) * 100 : 0;
              $wP = $r['total'] > 0 ? ($r['P'] / $r['total']) * 100 : 0;
          ?>
            <tr>
              <td><strong><?= h($r['label']) ?></strong></td>
              <td class="center nowrap"><?= $r['min'] ?> – <?= $r['max'] ?> thn</td>
              <td class="num" style="color:var(--male)"><?= num($r['L']) ?></td>
              <td class="num" style="color:var(--female)"><?= num($r['P']) ?></td>
              <td class="num"><strong><?= num($r['total']) ?></strong></td>
              <td class="num"><?= num($r['kk_L']) ?></td>
              <td class="num"><?= num($r['kk_P']) ?></td>
              <td>
                <div class="split-bar">
                  <div class="bar-l" style="width:<?= round($wL, 1) ?>%"></div>
                  <div class="bar-p" style="width:<?= round($wP, 1) ?>%"></div>
                </div>
              </td>
              <td class="center no-print">
                <a class="btn btn-outline btn-xs" href="data.php?<?= h(queryString($exportCommon, ['umur_min' => $r['min'], 'umur_max' => $r['max']])) ?>">Lihat</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr>
            <td colspan="2">TOTAL</td>
            <td class="num" style="color:var(--male)"><?= num($sumL) ?></td>
            <td class="num" style="color:var(--female)"><?= num($sumP) ?></td>
            <td class="num"><?= num($sumT) ?></td>
            <td class="num"><?= num($sumKkL) ?></td>
            <td class="num"><?= num($sumKkP) ?></td>
            <td colspan="2"></td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>

<?php elseif ($tab === 'pekerjaan'): ?>
  <!-- TAB 2: PEKERJAAN -->
  <div class="card no-print">
    <div class="card-body">
      <form method="get" action="rekap.php">
        <input type="hidden" name="tab" value="pekerjaan">
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label">Dusun</label>
            <select name="dusun" id="selectDusun" class="form-control">
              <option value="">Semua Dusun</option>
              <?php foreach ($lookups['dusun'] as $d): ?>
                <option value="<?= (int)$d['id'] ?>" <?= $f['dusun'] === (string)$d['id'] ? 'selected' : '' ?>>Dusun <?= h($d['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">RW</label>
            <select name="rw" id="selectRw" class="form-control" data-allow-empty="1" data-selected="<?= h($f['rw']) ?>">
              <option value="">Semua RW</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">RT</label>
            <select name="rt" id="selectRt" class="form-control" data-allow-empty="1" data-selected="<?= h($f['rt']) ?>">
              <option value="">Semua RT</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Rentang Umur</label>
            <div class="age-range-pair">
              <input type="number" name="umur_min" class="form-control" min="0" max="150" placeholder="Min" value="<?= $f['umur_min'] !== null ? $f['umur_min'] : '' ?>">
              <span style="font-size:12px;color:var(--text-soft);">s/d</span>
              <input type="number" name="umur_max" class="form-control" min="0" max="150" placeholder="Max" value="<?= $f['umur_max'] !== null ? $f['umur_max'] : '' ?>">
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">Urutkan</label>
            <select name="job_sort" class="form-control">
              <option value="total_desc" <?= ($_GET['job_sort'] ?? '') === 'total_desc' ? 'selected' : '' ?>>Total Terbanyak</option>
              <option value="l_desc" <?= ($_GET['job_sort'] ?? '') === 'l_desc' ? 'selected' : '' ?>>Laki-laki Terbanyak</option>
              <option value="p_desc" <?= ($_GET['job_sort'] ?? '') === 'p_desc' ? 'selected' : '' ?>>Perempuan Terbanyak</option>
              <option value="nama_asc" <?= ($_GET['job_sort'] ?? '') === 'nama_asc' ? 'selected' : '' ?>>Nama Pekerjaan A–Z</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Status</label>
            <select name="keberadaan" class="form-control">
              <option value="0" <?= $f['keberadaan'] === '0' ? 'selected' : '' ?>>Aktif / Hidup</option>
              <option value="all" <?= $f['keberadaan'] === 'all' ? 'selected' : '' ?>>Semua Status</option>
              <option value="1" <?= $f['keberadaan'] === '1' ? 'selected' : '' ?>>Meninggal</option>
              <option value="2" <?= $f['keberadaan'] === '2' ? 'selected' : '' ?>>Pindah</option>
            </select>
          </div>
          <div class="form-group">
            <label class="checkbox-row">
              <input type="checkbox" name="show_zero" value="1" <?= !empty($_GET['show_zero']) ? 'checked' : '' ?>>
              Tampilkan 0 jiwa
            </label>
          </div>
          <div class="form-group" style="justify-content:flex-end;">
            <button type="submit" class="btn btn-primary">Filter Pekerjaan</button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <?php
  $sumL = $sumP = $sumT = $sumKkL = $sumKkP = 0;
  foreach ($jobResults as $jr) {
      $sumL += (int)$jr['L'];
      $sumP += (int)$jr['P'];
      $sumT += (int)$jr['total'];
      $sumKkL += (int)$jr['kk_L'];
      $sumKkP += (int)$jr['kk_P'];
  }
  ?>

  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Rekap Pekerjaan (<?= count($jobResults) ?> jenis pekerjaan)</h2>
        <div class="card-subtitle">Total tercakup: <strong><?= num($sumT) ?></strong> jiwa (L: <?= num($sumL) ?>, P: <?= num($sumP) ?>)</div>
      </div>
      <div class="export-bar">
        <a class="btn btn-excel btn-xs" href="export.php?<?= h(queryString($exportCommon, ['format' => 'xlsx', 'type' => 'rekap_pekerjaan'])) ?>">Excel (.xlsx)</a>
        <a class="btn btn-csv btn-xs" href="export.php?<?= h(queryString($exportCommon, ['format' => 'csv', 'type' => 'rekap_pekerjaan'])) ?>">CSV</a>
        <a class="btn btn-pdf btn-xs" href="export.php?<?= h(queryString($exportCommon, ['format' => 'pdf', 'type' => 'rekap_pekerjaan'])) ?>">PDF</a>
        <a class="btn btn-doc btn-xs" href="export.php?<?= h(queryString($exportCommon, ['format' => 'doc', 'type' => 'rekap_pekerjaan'])) ?>">Word (.doc)</a>
        <a class="btn btn-json btn-xs" href="export.php?<?= h(queryString($exportCommon, ['format' => 'json', 'type' => 'rekap_pekerjaan'])) ?>">JSON</a>
      </div>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th style="width:45px;">No</th>
            <th>Pekerjaan</th>
            <th class="num">Laki-laki</th>
            <th class="num">Perempuan</th>
            <th class="num">Total</th>
            <th class="num">%</th>
            <th class="num">KK L</th>
            <th class="num">KK P</th>
            <th style="width:140px;">Proporsi</th>
            <th class="center no-print">Daftar</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($jobResults as $i => $r): ?>
            <?php
            $t = (int)$r['total'];
            $wL = $t > 0 ? ((int)$r['L'] / $t) * 100 : 0;
            $wP = $t > 0 ? ((int)$r['P'] / $t) * 100 : 0;
            ?>
            <tr>
              <td><?= $i + 1 ?></td>
              <td><strong><?= h($r['nama']) ?></strong></td>
              <td class="num" style="color:var(--male)"><?= num($r['L']) ?></td>
              <td class="num" style="color:var(--female)"><?= num($r['P']) ?></td>
              <td class="num"><strong><?= num($t) ?></strong></td>
              <td class="num"><?= pct($t, $sumT) ?></td>
              <td class="num"><?= num($r['kk_L']) ?></td>
              <td class="num"><?= num($r['kk_P']) ?></td>
              <td>
                <div class="split-bar">
                  <div class="bar-l" style="width:<?= round($wL, 1) ?>%"></div>
                  <div class="bar-p" style="width:<?= round($wP, 1) ?>%"></div>
                </div>
              </td>
              <td class="center no-print">
                <a class="btn btn-outline btn-xs" href="data.php?<?= h(queryString($exportCommon, ['pekerjaan' => $r['id']])) ?>">Lihat</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr>
            <td colspan="2">TOTAL</td>
            <td class="num" style="color:var(--male)"><?= num($sumL) ?></td>
            <td class="num" style="color:var(--female)"><?= num($sumP) ?></td>
            <td class="num"><?= num($sumT) ?></td>
            <td class="num">100,0%</td>
            <td class="num"><?= num($sumKkL) ?></td>
            <td class="num"><?= num($sumKkP) ?></td>
            <td colspan="2"></td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>

<?php else: ?>
  <!-- TAB 3: KEPALA KELUARGA -->
  <div class="card no-print">
    <div class="card-body">
      <form method="get" action="rekap.php">
        <input type="hidden" name="tab" value="kk">
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label">Dusun</label>
            <select name="dusun" id="selectDusun" class="form-control">
              <option value="">Semua Dusun</option>
              <?php foreach ($lookups['dusun'] as $d): ?>
                <option value="<?= (int)$d['id'] ?>" <?= $f['dusun'] === (string)$d['id'] ? 'selected' : '' ?>>Dusun <?= h($d['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">RW</label>
            <select name="rw" id="selectRw" class="form-control" data-allow-empty="1" data-selected="<?= h($f['rw']) ?>">
              <option value="">Semua RW</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">RT</label>
            <select name="rt" id="selectRt" class="form-control" data-allow-empty="1" data-selected="<?= h($f['rt']) ?>">
              <option value="">Semua RT</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Rentang Umur KK</label>
            <div class="age-range-pair">
              <input type="number" name="umur_min" class="form-control" min="0" max="150" placeholder="Min" value="<?= $f['umur_min'] !== null ? $f['umur_min'] : '' ?>">
              <span style="font-size:12px;color:var(--text-soft);">s/d</span>
              <input type="number" name="umur_max" class="form-control" min="0" max="150" placeholder="Max" value="<?= $f['umur_max'] !== null ? $f['umur_max'] : '' ?>">
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">Status Keberadaan</label>
            <select name="keberadaan" class="form-control">
              <option value="0" <?= $f['keberadaan'] === '0' ? 'selected' : '' ?>>Aktif / Hidup</option>
              <option value="all" <?= $f['keberadaan'] === 'all' ? 'selected' : '' ?>>Semua Status</option>
              <option value="1" <?= $f['keberadaan'] === '1' ? 'selected' : '' ?>>Meninggal</option>
              <option value="2" <?= $f['keberadaan'] === '2' ? 'selected' : '' ?>>Pindah</option>
            </select>
          </div>
          <div class="form-group" style="justify-content:flex-end;">
            <button type="submit" class="btn btn-primary">Filter Kepala Keluarga</button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <div class="kpi-grid">
    <div class="kpi-card amber">
      <div class="kpi-label">Total Kepala Keluarga</div>
      <div class="kpi-value"><?= num($kkStats['total']) ?></div>
      <div class="kpi-meta"><a href="data.php?<?= h(queryString($exportCommon, ['only_kk' => '1'])) ?>">Lihat semua daftar KK &rarr;</a></div>
    </div>
    <div class="kpi-card male">
      <div class="kpi-label">Kepala Keluarga Laki-laki</div>
      <div class="kpi-value"><?= num($kkStats['laki_laki']) ?></div>
      <div class="kpi-meta"><?= pct($kkStats['laki_laki'], $kkStats['total']) ?> &bull; <a href="data.php?<?= h(queryString($exportCommon, ['only_kk' => '1', 'jk' => 'L'])) ?>">Lihat daftar &rarr;</a></div>
    </div>
    <div class="kpi-card female">
      <div class="kpi-label">Kepala Keluarga Perempuan</div>
      <div class="kpi-value"><?= num($kkStats['perempuan']) ?></div>
      <div class="kpi-meta"><?= pct($kkStats['perempuan'], $kkStats['total']) ?> &bull; <a href="data.php?<?= h(queryString($exportCommon, ['only_kk' => '1', 'jk' => 'P'])) ?>">Lihat daftar &rarr;</a></div>
    </div>
  </div>

  <div class="grid-2">
    <div class="card">
      <div class="card-header">
        <h2 class="card-title">KK Menurut Status Perkawinan</h2>
      </div>
      <div class="table-wrap">
        <table class="data-table">
          <thead><tr><th>Status Kawin</th><th class="num">KK L</th><th class="num">KK P</th><th class="num">Total</th></tr></thead>
          <tbody>
            <?php foreach ($kkByKawin as $r): ?>
              <tr>
                <td><strong><?= h($r['nama']) ?></strong></td>
                <td class="num" style="color:var(--male)"><?= num($r['L']) ?></td>
                <td class="num" style="color:var(--female)"><?= num($r['P']) ?></td>
                <td class="num"><strong><?= num($r['total']) ?></strong></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <h2 class="card-title">KK Menurut Kelompok Umur</h2>
      </div>
      <div class="table-wrap">
        <table class="data-table">
          <thead><tr><th>Kelompok Umur</th><th class="num">KK L</th><th class="num">KK P</th><th class="num">Total</th></tr></thead>
          <tbody>
            <?php foreach ($kkByAge as $r): ?>
              <tr>
                <td><a href="data.php?<?= h(queryString($exportCommon, ['only_kk' => '1', 'umur_min' => $r['min'], 'umur_max' => $r['max']])) ?>"><strong><?= h($r['label']) ?></strong></a></td>
                <td class="num" style="color:var(--male)"><?= num($r['L']) ?></td>
                <td class="num" style="color:var(--female)"><?= num($r['P']) ?></td>
                <td class="num"><strong><?= num($r['total']) ?></strong></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">15 Pekerjaan Terbanyak Kepala Keluarga</h2>
      <div class="export-bar">
        <a class="btn btn-excel btn-xs" href="export.php?<?= h(queryString($exportCommon, ['format' => 'xlsx', 'type' => 'rekap_kk'])) ?>">Excel (.xlsx)</a>
        <a class="btn btn-csv btn-xs" href="export.php?<?= h(queryString($exportCommon, ['format' => 'csv', 'type' => 'rekap_kk'])) ?>">CSV</a>
        <a class="btn btn-pdf btn-xs" href="export.php?<?= h(queryString($exportCommon, ['format' => 'pdf', 'type' => 'rekap_kk'])) ?>">PDF</a>
        <a class="btn btn-doc btn-xs" href="export.php?<?= h(queryString($exportCommon, ['format' => 'doc', 'type' => 'rekap_kk'])) ?>">Word (.doc)</a>
        <a class="btn btn-json btn-xs" href="export.php?<?= h(queryString($exportCommon, ['format' => 'json', 'type' => 'rekap_kk'])) ?>">JSON</a>
      </div>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Pekerjaan</th><th class="num">KK Laki-laki</th><th class="num">KK Perempuan</th><th class="num">Total</th><th class="num">%</th></tr></thead>
        <tbody>
          <?php foreach ($kkByJob as $r): ?>
            <tr>
              <td><a href="data.php?<?= h(queryString($exportCommon, ['only_kk' => '1', 'pekerjaan' => $r['id']])) ?>"><strong><?= h($r['nama']) ?></strong></a></td>
              <td class="num" style="color:var(--male)"><?= num($r['L']) ?></td>
              <td class="num" style="color:var(--female)"><?= num($r['P']) ?></td>
              <td class="num"><strong><?= num($r['total']) ?></strong></td>
              <td class="num"><?= pct($r['total'], $kkStats['total']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">Sebaran Kepala Keluarga per Dusun / RW / RT</h2>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Dusun</th><th>RW</th><th>RT</th><th class="num">KK Laki-laki</th><th class="num">KK Perempuan</th><th class="num">Total KK</th><th class="center no-print">Daftar</th></tr></thead>
        <tbody>
          <?php foreach ($kkByWilayah as $r): ?>
            <tr>
              <td>Dusun <?= h($r['nama_dusun']) ?></td>
              <td>RW <?= h($r['nama_rw']) ?></td>
              <td>RT <?= h($r['nama_rt']) ?></td>
              <td class="num" style="color:var(--male)"><?= num($r['L']) ?></td>
              <td class="num" style="color:var(--female)"><?= num($r['P']) ?></td>
              <td class="num"><strong><?= num($r['total']) ?></strong></td>
              <td class="center no-print"><a class="btn btn-outline btn-xs" href="data.php?<?= h(queryString($exportCommon, ['only_kk' => '1', 'dusun' => $r['dusun'], 'rw' => $r['rw'], 'rt' => $r['rt']])) ?>">Lihat</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
  initWilayahCascade(<?= json_encode(['rw' => $lookups['rw'], 'rt' => $lookups['rt']], JSON_UNESCAPED_UNICODE) ?>);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
