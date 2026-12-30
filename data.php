<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

$activeNav = 'data';
$pageTitle = 'Sortir & Data Penduduk';

$lookups = getLookups();
$f = parseFilters($_GET);
$stats = getSummaryStats($f);
$totalRows = $stats['total'];
$totalPages = max(1, (int)ceil($totalRows / $f['per_page']));
if ($f['page'] > $totalPages) {
    $f['page'] = $totalPages;
}
$offset = ($f['page'] - 1) * $f['per_page'];
$rows = getFilteredPenduduk($f, $f['per_page'], $offset);
$activeTags = describeActiveFilters($f);

// Base params without page for export/pagination links
$baseParams = [
    'q' => $f['q'],
    'jk' => $f['jk'],
    'umur_min' => $f['umur_min'],
    'umur_max' => $f['umur_max'],
    'ref_date' => $f['ref_date'],
    'pekerjaan' => $f['pekerjaan'],
    'hubungan' => $f['hubungan'],
    'only_kk' => $f['only_kk'],
    'dusun' => $f['dusun'],
    'rw' => $f['rw'],
    'rt' => $f['rt'],
    'agama' => $f['agama'],
    'pendidikan' => $f['pendidikan'],
    'status_kawin' => $f['status_kawin'],
    'status_tinggal' => $f['status_tinggal'],
    'keberadaan' => $f['keberadaan'],
    'sort' => $f['sort'],
    'dir' => $f['dir'],
    'per_page' => $f['per_page'],
];
$returnUrl = 'data.php?' . queryString($baseParams, ['page' => $f['page']]);

require_once __DIR__ . '/includes/header.php';
?>

<!-- Panel Sortir & Filter -->
<div class="card no-print">
  <div class="card-header">
    <div>
      <h2 class="card-title">Filter &amp; Sortir Data Penduduk</h2>
      <div class="card-subtitle">Kombinasikan filter custom umur, jenis kelamin, pekerjaan, kepala keluarga, dan wilayah.</div>
    </div>
    <a href="data.php" class="btn btn-outline btn-xs">Reset Semua Filter</a>
  </div>
  <div class="card-body">
    <form method="get" action="data.php">
      <div class="form-grid">
        <div class="form-group span-2">
          <label class="form-label">Pencarian (NIK / NKK / Nama / Alamat / Ortu)</label>
          <input type="text" name="q" class="form-control" value="<?= h($f['q']) ?>" placeholder="Ketik kata kunci...">
        </div>

        <div class="form-group">
          <label class="form-label">Rentang Umur (Custom)</label>
          <div class="age-range-pair">
            <input type="number" name="umur_min" class="form-control" min="0" max="150" placeholder="Min" value="<?= $f['umur_min'] !== null ? $f['umur_min'] : '' ?>">
            <span style="color:var(--text-soft);font-size:12px;">s/d</span>
            <input type="number" name="umur_max" class="form-control" min="0" max="150" placeholder="Max" value="<?= $f['umur_max'] !== null ? $f['umur_max'] : '' ?>">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Jenis Kelamin</label>
          <select name="jk" class="form-control">
            <option value="">Semua (L &amp; P)</option>
            <option value="L" <?= $f['jk'] === 'L' ? 'selected' : '' ?>>Laki-laki (L)</option>
            <option value="P" <?= $f['jk'] === 'P' ? 'selected' : '' ?>>Perempuan (P)</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Pekerjaan</label>
          <select name="pekerjaan" class="form-control">
            <option value="">Semua Pekerjaan</option>
            <?php foreach ($lookups['pekerjaan'] as $pk): ?>
              <option value="<?= (int)$pk['id'] ?>" <?= $f['pekerjaan'] === (string)$pk['id'] ? 'selected' : '' ?>><?= h($pk['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Hubungan Keluarga</label>
          <select name="hubungan" class="form-control">
            <option value="">Semua Hubungan</option>
            <?php foreach ($lookups['hubungan_keluarga'] as $hk): ?>
              <option value="<?= (int)$hk['id'] ?>" <?= $f['hubungan'] === (string)$hk['id'] ? 'selected' : '' ?>><?= h($hk['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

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
          <label class="form-label">Pendidikan</label>
          <select name="pendidikan" class="form-control">
            <option value="">Semua Pendidikan</option>
            <?php foreach ($lookups['pendidikan'] as $pd): ?>
              <option value="<?= (int)$pd['id'] ?>" <?= $f['pendidikan'] === (string)$pd['id'] ? 'selected' : '' ?>><?= h($pd['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Status Kawin</label>
          <select name="status_kawin" class="form-control">
            <option value="">Semua Status</option>
            <?php foreach ($lookups['status_kawin'] as $sk): ?>
              <option value="<?= (int)$sk['id'] ?>" <?= $f['status_kawin'] === (string)$sk['id'] ? 'selected' : '' ?>><?= h($sk['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Agama</label>
          <select name="agama" class="form-control">
            <option value="">Semua Agama</option>
            <?php foreach ($lookups['agama'] as $ag): ?>
              <option value="<?= (int)$ag['id'] ?>" <?= $f['agama'] === (string)$ag['id'] ? 'selected' : '' ?>><?= h($ag['nama']) ?></option>
            <?php endforeach; ?>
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
          <label class="form-label">Hitung Umur Per Tanggal</label>
          <input type="date" name="ref_date" class="form-control" value="<?= h($f['ref_date']) ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Urutkan Berdasarkan</label>
          <select name="sort" class="form-control">
            <option value="nama" <?= $f['sort'] === 'nama' ? 'selected' : '' ?>>Nama Lengkap</option>
            <option value="umur" <?= $f['sort'] === 'umur' ? 'selected' : '' ?>>Umur</option>
            <option value="nik" <?= $f['sort'] === 'nik' ? 'selected' : '' ?>>NIK</option>
            <option value="nkk" <?= $f['sort'] === 'nkk' ? 'selected' : '' ?>>No. KK (NKK)</option>
            <option value="pekerjaan" <?= $f['sort'] === 'pekerjaan' ? 'selected' : '' ?>>Pekerjaan</option>
            <option value="wilayah" <?= $f['sort'] === 'wilayah' ? 'selected' : '' ?>>Wilayah (Dusun/RW/RT)</option>
            <option value="terdaftar" <?= $f['sort'] === 'terdaftar' ? 'selected' : '' ?>>Tanggal Terdaftar</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Arah Sortir &amp; Baris</label>
          <div class="age-range-pair" style="grid-template-columns:1fr 90px;">
            <select name="dir" class="form-control">
              <option value="asc" <?= $f['dir'] === 'asc' ? 'selected' : '' ?>>A–Z / Kecil–Besar</option>
              <option value="desc" <?= $f['dir'] === 'desc' ? 'selected' : '' ?>>Z–A / Besar–Kecil</option>
            </select>
            <select name="per_page" class="form-control">
              <?php foreach ([25, 50, 100, 250] as $pp): ?>
                <option value="<?= $pp ?>" <?= $f['per_page'] === $pp ? 'selected' : '' ?>><?= $pp ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="form-group">
          <label class="checkbox-row">
            <input type="checkbox" name="only_kk" value="1" <?= $f['only_kk'] === '1' ? 'checked' : '' ?>>
            Hanya Kepala Keluarga
          </label>
        </div>
      </div>

      <div class="presets">
        <span style="font-size:12px;color:var(--text-soft);align-self:center;">Preset Umur:</span>
        <button type="button" class="preset-btn" data-age-min="0" data-age-max="5">Balita (0–5)</button>
        <button type="button" class="preset-btn" data-age-min="6" data-age-max="12">SD (6–12)</button>
        <button type="button" class="preset-btn" data-age-min="13" data-age-max="17">Remaja (13–17)</button>
        <button type="button" class="preset-btn" data-age-min="17" data-age-max="150">Pemilih (17+)</button>
        <button type="button" class="preset-btn" data-age-min="18" data-age-max="35">Pemuda (18–35)</button>
        <button type="button" class="preset-btn" data-age-min="15" data-age-max="64">Produktif (15–64)</button>
        <button type="button" class="preset-btn" data-age-min="60" data-age-max="150">Lansia (60+)</button>
        <button type="button" class="preset-btn" data-age-min="" data-age-max="">Hapus Umur</button>
      </div>

      <div class="actions-row">
        <button type="submit" class="btn btn-primary">Terapkan Filter &amp; Sortir</button>
        <a href="data.php?only_kk=1&amp;jk=L&amp;keberadaan=0" class="btn btn-outline btn-sm">KK Laki-laki</a>
        <a href="data.php?only_kk=1&amp;jk=P&amp;keberadaan=0" class="btn btn-outline btn-sm">KK Perempuan</a>
        <a href="input.php" class="btn btn-outline btn-sm">+ Tambah Data Baru</a>
      </div>
    </form>
  </div>
</div>

<!-- Hasil Data & Ekspor -->
<div class="card">
  <div class="summary-strip">
    <span class="stat-chip">Total: <strong><?= num($stats['total']) ?></strong></span>
    <span class="stat-chip male">Laki-laki: <strong><?= num($stats['laki_laki']) ?></strong> (<?= pct($stats['laki_laki'], $stats['total']) ?>)</span>
    <span class="stat-chip female">Perempuan: <strong><?= num($stats['perempuan']) ?></strong> (<?= pct($stats['perempuan'], $stats['total']) ?>)</span>
    <span class="stat-chip kk">KK Laki-laki: <strong><?= num($stats['kk_laki']) ?></strong></span>
    <span class="stat-chip kk">KK Perempuan: <strong><?= num($stats['kk_perempuan']) ?></strong></span>
  </div>

  <div class="card-header">
    <div>
      <h2 class="card-title">Daftar Penduduk (<?= num($totalRows) ?> data cocok)</h2>
      <div class="filter-tags">
        <?php foreach ($activeTags as $tag): ?>
          <span class="filter-tag"><?= h($tag) ?></span>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="export-bar">
      <span style="font-size:12px;color:var(--text-soft);font-weight:600;">Ekspor:</span>
      <a class="btn btn-excel btn-xs" href="export.php?<?= h(queryString($baseParams, ['format' => 'xlsx', 'type' => 'data'])) ?>">Excel (.xlsx)</a>
      <a class="btn btn-csv btn-xs" href="export.php?<?= h(queryString($baseParams, ['format' => 'csv', 'type' => 'data'])) ?>">CSV</a>
      <a class="btn btn-pdf btn-xs" href="export.php?<?= h(queryString($baseParams, ['format' => 'pdf', 'type' => 'data'])) ?>">PDF</a>
      <a class="btn btn-doc btn-xs" href="export.php?<?= h(queryString($baseParams, ['format' => 'doc', 'type' => 'data'])) ?>">Word (.doc)</a>
      <a class="btn btn-json btn-xs" href="export.php?<?= h(queryString($baseParams, ['format' => 'json', 'type' => 'data'])) ?>">JSON</a>
      <a class="btn btn-outline btn-xs" target="_blank" href="export.php?<?= h(queryString($baseParams, ['format' => 'print', 'type' => 'data'])) ?>">Cetak</a>
    </div>
  </div>

  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th style="width:45px;">No</th>
          <th>NIK / NKK</th>
          <th>Nama Lengkap</th>
          <th class="center">JK</th>
          <th class="nowrap">Tgl Lahir</th>
          <th class="num">Umur</th>
          <th>Pekerjaan</th>
          <th>Hubungan</th>
          <th>Wilayah</th>
          <th class="center">Status</th>
          <th class="center no-print">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr><td colspan="11" class="empty-state">Tidak ada data penduduk yang sesuai dengan filter.</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $i => $r): ?>
            <tr>
              <td><?= $offset + $i + 1 ?></td>
              <td class="mono">
                <div><strong><?= $r['nik'] !== '' ? h($r['nik']) : '<em style="color:#b91c1c">(kosong)</em>' ?></strong></div>
                <div style="font-size:11px;color:var(--text-soft);"><?= $r['nkk'] !== '' ? h($r['nkk']) : '-' ?></div>
              </td>
              <td>
                <a href="detail.php?nik=<?= urlencode($r['nik']) ?>&amp;rt=<?= (int)$r['rt'] ?>">
                  <strong><?= trim($r['nama_lengkap']) !== '' ? h($r['nama_lengkap']) : '<em style="color:#b91c1c">(Tanpa Nama)</em>' ?></strong>
                </a>
                <div style="font-size:11.5px;color:var(--text-soft);"><?= h($r['nama_pendidikan']) ?> &bull; <?= h($r['nama_status_kawin']) ?></div>
              </td>
              <td class="center">
                <?php if ($r['jenis_kelamin'] === 'L'): ?>
                  <span class="badge badge-male">L</span>
                <?php elseif ($r['jenis_kelamin'] === 'P'): ?>
                  <span class="badge badge-female">P</span>
                <?php else: ?>
                  <span class="badge badge-danger">?</span>
                <?php endif; ?>
              </td>
              <td class="nowrap"><?= h(formatTanggal($r['tanggal_lahir'])) ?></td>
              <td class="num"><?= $r['umur'] !== null ? (int)$r['umur'] . ' thn' : '<span style="color:#b91c1c">-</span>' ?></td>
              <td><?= h($r['nama_pekerjaan']) ?></td>
              <td>
                <?php if ((int)$r['hubungan_keluarga'] === 1): ?>
                  <span class="badge badge-kk">Kepala Keluarga</span>
                <?php else: ?>
                  <?= h($r['nama_hubungan']) ?>
                <?php endif; ?>
              </td>
              <td class="nowrap">Dsn <?= h($r['nama_dusun']) ?> / RW <?= h($r['nama_rw']) ?> / RT <?= h($r['nama_rt']) ?></td>
              <td class="center"><span class="badge <?= h(keberadaanBadgeClass($r['keberadaan'])) ?>"><?= h(keberadaanLabel($r['keberadaan'])) ?></span></td>
              <td class="center nowrap no-print">
                <a href="detail.php?nik=<?= urlencode($r['nik']) ?>&amp;rt=<?= (int)$r['rt'] ?>" class="btn btn-outline btn-xs">Detail</a>
                <a href="input.php?edit=<?= urlencode($r['nik']) ?>&amp;rt=<?= (int)$r['rt'] ?>" class="btn btn-outline btn-xs">Edit</a>
                <button type="button" class="btn btn-danger-outline btn-xs"
                  onclick='confirmDelete(<?= json_encode($r["nik"]) ?>, <?= (int)$r["rt"] ?>, <?= json_encode($r["nama_lengkap"]) ?>, <?= json_encode($returnUrl) ?>)'>Hapus</button>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
    <div class="pagination-bar">
      <div style="font-size:12.5px;color:var(--text-muted);">
        Menampilkan <?= num($offset + 1) ?>–<?= num(min($totalRows, $offset + $f['per_page'])) ?> dari <strong><?= num($totalRows) ?></strong> data (Halaman <?= $f['page'] ?> / <?= $totalPages ?>)
      </div>
      <div class="pagination">
        <?php if ($f['page'] > 1): ?>
          <a class="page-btn" href="data.php?<?= h(queryString($baseParams, ['page' => 1])) ?>">&laquo;</a>
          <a class="page-btn" href="data.php?<?= h(queryString($baseParams, ['page' => $f['page'] - 1])) ?>">&lsaquo; Prev</a>
        <?php endif; ?>
        <?php
        $startP = max(1, $f['page'] - 2);
        $endP = min($totalPages, $f['page'] + 2);
        for ($p = $startP; $p <= $endP; $p++):
        ?>
          <a class="page-btn <?= $p === $f['page'] ? 'active' : '' ?>" href="data.php?<?= h(queryString($baseParams, ['page' => $p])) ?>"><?= $p ?></a>
        <?php endfor; ?>
        <?php if ($f['page'] < $totalPages): ?>
          <a class="page-btn" href="data.php?<?= h(queryString($baseParams, ['page' => $f['page'] + 1])) ?>">Next &rsaquo;</a>
          <a class="page-btn" href="data.php?<?= h(queryString($baseParams, ['page' => $totalPages])) ?>">&raquo;</a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  initWilayahCascade(<?= json_encode(['rw' => $lookups['rw'], 'rt' => $lookups['rt']], JSON_UNESCAPED_UNICODE) ?>);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
