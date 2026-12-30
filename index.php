<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

$activeNav = 'dashboard';
$pageTitle = 'Dashboard Statistik Penduduk';

$pdo = getDB();
$lookups = getLookups();

// Default dashboard stats = penduduk aktif (keberadaan = 0)
$baseFilter = parseFilters(['keberadaan' => '0']);
$stats = getSummaryStats($baseFilter);

// Count total records across all keberadaan statuses
$kebCounts = $pdo->query("SELECT keberadaan, COUNT(*) AS cnt FROM oip_penduduk GROUP BY keberadaan")->fetchAll();
$kebMap = [0 => 0, 1 => 0, 2 => 0, 3 => 0];
$totalAll = 0;
foreach ($kebCounts as $row) {
    $k = (int)$row['keberadaan'];
    $c = (int)$row['cnt'];
    $kebMap[$k] = $c;
    $totalAll += $c;
}

// Custom age quick calculator right on dashboard
$calcMin = isset($_GET['calc_min']) && $_GET['calc_min'] !== '' ? max(0, min(150, (int)$_GET['calc_min'])) : 17;
$calcMax = isset($_GET['calc_max']) && $_GET['calc_max'] !== '' ? max(0, min(150, (int)$_GET['calc_max'])) : 60;
if ($calcMin > $calcMax) {
    [$calcMin, $calcMax] = [$calcMax, $calcMin];
}
$calcDusun = isset($_GET['calc_dusun']) && ctype_digit((string)$_GET['calc_dusun']) ? (string)$_GET['calc_dusun'] : '';
$calcKeb = ($_GET['calc_keb'] ?? '0') === 'all' ? 'all' : (string)max(0, min(3, (int)($_GET['calc_keb'] ?? 0)));

$calcFilter = parseFilters([
    'umur_min' => $calcMin,
    'umur_max' => $calcMax,
    'dusun' => $calcDusun,
    'keberadaan' => $calcKeb,
]);
$calcStats = getSummaryStats($calcFilter);

// Distribusi per Dusun (aktif)
$dusunRows = $pdo->query("
    SELECT
        d.id_dusun,
        TRIM(d.nama_dusun) AS nama_dusun,
        COUNT(p.nik) AS total,
        SUM(CASE WHEN p.jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS L,
        SUM(CASE WHEN p.jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS P,
        SUM(CASE WHEN p.hubungan_keluarga = 1 AND p.jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS kk_L,
        SUM(CASE WHEN p.hubungan_keluarga = 1 AND p.jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS kk_P
    FROM oip_dusun d
    LEFT JOIN oip_penduduk p ON p.dusun = d.id_dusun AND p.keberadaan = 0
    GROUP BY d.id_dusun, d.nama_dusun
    ORDER BY d.id_dusun
")->fetchAll();

// Top 10 Pekerjaan (aktif)
$topJobs = $pdo->query("
    SELECT
        pk.id,
        TRIM(pk.nama) AS nama,
        COUNT(p.nik) AS total,
        SUM(CASE WHEN p.jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS L,
        SUM(CASE WHEN p.jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS P
    FROM oip_pekerjaan pk
    JOIN oip_penduduk p ON p.pekerjaan = pk.id AND p.keberadaan = 0
    GROUP BY pk.id, pk.nama
    ORDER BY total DESC
    LIMIT 10
")->fetchAll();

// Kelompok Umur bawaan DB (oip_kelompok_umur)
$refDate = date('Y-m-d');
$ageGroups = [];
$stmtAge = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS L,
        SUM(CASE WHEN jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS P,
        SUM(CASE WHEN hubungan_keluarga = 1 AND jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS kk_L,
        SUM(CASE WHEN hubungan_keluarga = 1 AND jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS kk_P
    FROM oip_penduduk
    WHERE keberadaan = 0
      AND tanggal_lahir IS NOT NULL AND tanggal_lahir > '1900-01-01' AND tanggal_lahir <= :r1
      AND TIMESTAMPDIFF(YEAR, tanggal_lahir, :r2) BETWEEN :awal AND :akhir
");
foreach ($lookups['kelompok_umur'] as $ku) {
    $awal = (int)$ku['awal'];
    $akhir = min(150, (int)$ku['akhir']);
    $stmtAge->execute([':r1' => $refDate, ':r2' => $refDate, ':awal' => $awal, ':akhir' => $akhir]);
    $r = $stmtAge->fetch() ?: [];
    $ageGroups[] = [
        'label' => $ku['kelompok'],
        'awal' => $awal,
        'akhir' => $akhir,
        'total' => (int)($r['total'] ?? 0),
        'L' => (int)($r['L'] ?? 0),
        'P' => (int)($r['P'] ?? 0),
        'kk_L' => (int)($r['kk_L'] ?? 0),
        'kk_P' => (int)($r['kk_P'] ?? 0),
    ];
}

// Data anomalies check
$dupGroups = (int)$pdo->query("
    SELECT COUNT(*) FROM (
        SELECT nama_lengkap, tanggal_lahir
        FROM oip_penduduk
        WHERE TRIM(nama_lengkap) <> ''
        GROUP BY nama_lengkap, tanggal_lahir
        HAVING COUNT(*) > 1
    ) t
")->fetchColumn();

require_once __DIR__ . '/includes/header.php';
?>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Penduduk Aktif</div>
    <div class="kpi-value"><?= num($stats['total']) ?></div>
    <div class="kpi-meta">
      <span>Total semua status: <strong><?= num($totalAll) ?></strong></span>
    </div>
  </div>

  <div class="kpi-card male">
    <div class="kpi-label">Laki-laki (Aktif)</div>
    <div class="kpi-value"><?= num($stats['laki_laki']) ?></div>
    <div class="kpi-meta">
      <span><?= pct($stats['laki_laki'], $stats['total']) ?> dari penduduk aktif</span>
    </div>
  </div>

  <div class="kpi-card female">
    <div class="kpi-label">Perempuan (Aktif)</div>
    <div class="kpi-value"><?= num($stats['perempuan']) ?></div>
    <div class="kpi-meta">
      <span><?= pct($stats['perempuan'], $stats['total']) ?> dari penduduk aktif</span>
    </div>
  </div>

  <div class="kpi-card amber">
    <div class="kpi-label">Kepala Keluarga (Aktif)</div>
    <div class="kpi-value"><?= num($stats['kk_total']) ?></div>
    <div class="kpi-meta">
      <span>L: <strong style="color:var(--male)"><?= num($stats['kk_laki']) ?></strong></span>
      <span>P: <strong style="color:var(--female)"><?= num($stats['kk_perempuan']) ?></strong></span>
    </div>
  </div>

  <div class="kpi-card slate">
    <div class="kpi-label">Meninggal / Pindah</div>
    <div class="kpi-value"><?= num($kebMap[1] + $kebMap[2]) ?></div>
    <div class="kpi-meta">
      <span>Meninggal: <strong><?= num($kebMap[1]) ?></strong></span>
      <span>Pindah: <strong><?= num($kebMap[2]) ?></strong></span>
    </div>
  </div>
</div>

<!-- Kalkulator Cepat Custom Umur -->
<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">Cek Cepat Custom Rentang Umur (Laki-laki &amp; Perempuan)</h2>
      <div class="card-subtitle">Masukkan rentang umur bebas untuk melihat jumlah Laki-laki, Perempuan, dan Kepala Keluarga secara instan.</div>
    </div>
    <div class="export-bar">
      <a class="btn btn-excel btn-xs" href="export.php?<?= h(queryString(['format' => 'xlsx', 'type' => 'data', 'umur_min' => $calcMin, 'umur_max' => $calcMax, 'dusun' => $calcDusun, 'keberadaan' => $calcKeb])) ?>">Excel (.xlsx)</a>
      <a class="btn btn-pdf btn-xs" href="export.php?<?= h(queryString(['format' => 'pdf', 'type' => 'data', 'umur_min' => $calcMin, 'umur_max' => $calcMax, 'dusun' => $calcDusun, 'keberadaan' => $calcKeb])) ?>">PDF</a>
      <a class="btn btn-csv btn-xs" href="export.php?<?= h(queryString(['format' => 'csv', 'type' => 'data', 'umur_min' => $calcMin, 'umur_max' => $calcMax, 'dusun' => $calcDusun, 'keberadaan' => $calcKeb])) ?>">CSV</a>
      <a class="btn btn-outline btn-xs" href="data.php?<?= h(queryString(['umur_min' => $calcMin, 'umur_max' => $calcMax, 'dusun' => $calcDusun, 'keberadaan' => $calcKeb])) ?>">Lihat Daftar &rarr;</a>
    </div>
  </div>
  <div class="card-body">
    <form method="get" action="index.php">
      <div class="form-grid">
        <div class="form-group">
          <label class="form-label">Umur Dari (Tahun)</label>
          <input type="number" name="calc_min" class="form-control" min="0" max="150" value="<?= $calcMin ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Umur Sampai (Tahun)</label>
          <input type="number" name="calc_max" class="form-control" min="0" max="150" value="<?= $calcMax ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Dusun</label>
          <select name="calc_dusun" class="form-control">
            <option value="">Semua Dusun</option>
            <?php foreach ($lookups['dusun'] as $d): ?>
              <option value="<?= (int)$d['id'] ?>" <?= $calcDusun === (string)$d['id'] ? 'selected' : '' ?>>Dusun <?= h($d['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Status Keberadaan</label>
          <select name="calc_keb" class="form-control">
            <option value="0" <?= $calcKeb === '0' ? 'selected' : '' ?>>Aktif / Hidup</option>
            <option value="all" <?= $calcKeb === 'all' ? 'selected' : '' ?>>Semua Status</option>
            <option value="1" <?= $calcKeb === '1' ? 'selected' : '' ?>>Meninggal</option>
            <option value="2" <?= $calcKeb === '2' ? 'selected' : '' ?>>Pindah</option>
          </select>
        </div>
        <div class="form-group" style="justify-content:flex-end;">
          <button type="submit" class="btn btn-primary">Hitung Sekarang</button>
        </div>
      </div>
      <div class="presets">
        <span style="font-size:12px;color:var(--text-soft);align-self:center;">Preset:</span>
        <?php
        $presets = [
            ['Balita 0–5', 0, 5],
            ['Anak 6–12', 6, 12],
            ['Remaja 13–17', 13, 17],
            ['Hak Pilih 17+', 17, 150],
            ['Pemuda 18–30', 18, 30],
            ['Produktif 15–64', 15, 64],
            ['Lansia 60+', 60, 150],
        ];
        foreach ($presets as [$lbl, $mn, $mx]):
        ?>
          <a class="preset-btn" href="index.php?<?= h(queryString(['calc_min' => $mn, 'calc_max' => $mx, 'calc_dusun' => $calcDusun, 'calc_keb' => $calcKeb])) ?>"><?= h($lbl) ?></a>
        <?php endforeach; ?>
      </div>
    </form>

    <div class="calc-result">
      <div class="calc-box">
        <div class="lbl">Total (<?= $calcMin ?>–<?= $calcMax ?> thn)</div>
        <div class="val"><?= num($calcStats['total']) ?></div>
      </div>
      <div class="calc-box l">
        <div class="lbl">Laki-laki</div>
        <div class="val"><?= num($calcStats['laki_laki']) ?></div>
      </div>
      <div class="calc-box p">
        <div class="lbl">Perempuan</div>
        <div class="val"><?= num($calcStats['perempuan']) ?></div>
      </div>
      <div class="calc-box kk">
        <div class="lbl">KK Laki-laki</div>
        <div class="val"><?= num($calcStats['kk_laki']) ?></div>
      </div>
      <div class="calc-box kk">
        <div class="lbl">KK Perempuan</div>
        <div class="val"><?= num($calcStats['kk_perempuan']) ?></div>
      </div>
    </div>
  </div>
</div>

<div class="grid-2">
  <!-- Kelompok Umur -->
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Distribusi Kelompok Umur (Aktif)</h2>
        <div class="card-subtitle">Berdasarkan tabel <code>oip_kelompok_umur</code></div>
      </div>
      <a href="rekap.php?tab=umur" class="btn btn-outline btn-xs">Atur Custom &rarr;</a>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Kelompok</th>
            <th class="num">L</th>
            <th class="num">P</th>
            <th class="num">Total</th>
            <th class="num">KK L/P</th>
            <th style="width:120px;">Proporsi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($ageGroups as $g): ?>
            <?php $wL = $g['total'] > 0 ? ($g['L'] / $g['total']) * 100 : 0; ?>
            <?php $wP = $g['total'] > 0 ? ($g['P'] / $g['total']) * 100 : 0; ?>
            <tr>
              <td><a href="data.php?<?= h(queryString(['umur_min' => $g['awal'], 'umur_max' => $g['akhir'], 'keberadaan' => '0'])) ?>"><?= h($g['label']) ?></a></td>
              <td class="num" style="color:var(--male)"><?= num($g['L']) ?></td>
              <td class="num" style="color:var(--female)"><?= num($g['P']) ?></td>
              <td class="num"><strong><?= num($g['total']) ?></strong></td>
              <td class="num"><?= num($g['kk_L']) ?> / <?= num($g['kk_P']) ?></td>
              <td>
                <div class="split-bar" title="L: <?= pct($g['L'], $g['total']) ?> | P: <?= pct($g['P'], $g['total']) ?>">
                  <div class="bar-l" style="width:<?= round($wL, 1) ?>%"></div>
                  <div class="bar-p" style="width:<?= round($wP, 1) ?>%"></div>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Distribusi Dusun & KK -->
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Penduduk &amp; Kepala Keluarga per Dusun</h2>
        <div class="legend-inline">
          <span><i class="legend-dot l"></i>Laki-laki</span>
          <span><i class="legend-dot p"></i>Perempuan</span>
        </div>
      </div>
      <a href="rekap.php?tab=kk" class="btn btn-outline btn-xs">Detail KK &rarr;</a>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Dusun</th>
            <th class="num">L</th>
            <th class="num">P</th>
            <th class="num">Total</th>
            <th class="num">KK L</th>
            <th class="num">KK P</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($dusunRows as $d): ?>
            <tr>
              <td><a href="data.php?dusun=<?= (int)$d['id_dusun'] ?>&amp;keberadaan=0"><strong>Dusun <?= h($d['nama_dusun']) ?></strong></a></td>
              <td class="num" style="color:var(--male)"><?= num($d['L']) ?></td>
              <td class="num" style="color:var(--female)"><?= num($d['P']) ?></td>
              <td class="num"><strong><?= num($d['total']) ?></strong></td>
              <td class="num"><a href="data.php?dusun=<?= (int)$d['id_dusun'] ?>&amp;only_kk=1&amp;jk=L&amp;keberadaan=0"><?= num($d['kk_L']) ?></a></td>
              <td class="num"><a href="data.php?dusun=<?= (int)$d['id_dusun'] ?>&amp;only_kk=1&amp;jk=P&amp;keberadaan=0"><?= num($d['kk_P']) ?></a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card-body" style="border-top:1px solid var(--border);background:var(--surface-alt);">
      <div style="font-size:12.5px;color:var(--text-muted);margin-bottom:8px;"><strong>Ekspor Cepat Semua Penduduk Aktif:</strong></div>
      <div class="export-bar">
        <a class="btn btn-excel btn-sm" href="export.php?format=xlsx&amp;type=data&amp;keberadaan=0">Excel (.xlsx)</a>
        <a class="btn btn-csv btn-sm" href="export.php?format=csv&amp;type=data&amp;keberadaan=0">CSV</a>
        <a class="btn btn-pdf btn-sm" href="export.php?format=pdf&amp;type=data&amp;keberadaan=0">PDF</a>
        <a class="btn btn-doc btn-sm" href="export.php?format=doc&amp;type=data&amp;keberadaan=0">Word (.doc)</a>
        <a class="btn btn-json btn-sm" href="export.php?format=json&amp;type=data&amp;keberadaan=0">JSON</a>
      </div>
    </div>
  </div>
</div>

<!-- Top 10 Pekerjaan -->
<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title">10 Pekerjaan Terbanyak (Penduduk Aktif)</h2>
      <div class="card-subtitle">Klik nama pekerjaan untuk menyortir daftar penduduknya</div>
    </div>
    <a href="rekap.php?tab=pekerjaan" class="btn btn-outline btn-xs">Lihat Semua Pekerjaan &rarr;</a>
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
          <th style="width:180px;">Perbandingan L / P</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($topJobs as $i => $j): ?>
          <?php $wL = $j['total'] > 0 ? ($j['L'] / $j['total']) * 100 : 0; ?>
          <?php $wP = $j['total'] > 0 ? ($j['P'] / $j['total']) * 100 : 0; ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td><a href="data.php?pekerjaan=<?= (int)$j['id'] ?>&amp;keberadaan=0"><strong><?= h($j['nama']) ?></strong></a></td>
            <td class="num" style="color:var(--male)"><?= num($j['L']) ?></td>
            <td class="num" style="color:var(--female)"><?= num($j['P']) ?></td>
            <td class="num"><strong><?= num($j['total']) ?></strong></td>
            <td class="num"><?= pct($j['total'], $stats['total']) ?></td>
            <td>
              <div class="split-bar">
                <div class="bar-l" style="width:<?= round($wL, 1) ?>%"></div>
                <div class="bar-p" style="width:<?= round($wP, 1) ?>%"></div>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($dupGroups > 0 || $stats['tgl_tidak_valid'] > 0 || $stats['jk_lain'] > 0): ?>
<div class="alert alert-warning">
  <span>
    Ditemukan catatan kualitas data di database:
    <strong><?= num($dupGroups) ?></strong> kelompok nama &amp; tanggal lahir sama,
    <strong><?= num($stats['tgl_tidak_valid']) ?></strong> tanggal lahir kosong/tidak valid,
    <strong><?= num($stats['jk_lain']) ?></strong> jenis kelamin belum terisi.
    <a href="duplikat.php" style="font-weight:700;color:#92400e;text-decoration:underline;">Periksa &amp; Bersihkan Data &rarr;</a>
  </span>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
