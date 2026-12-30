<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

$activeNav = 'duplikat';
$pageTitle = 'Cek & Hapus Data Duplikat / Anomali';

$pdo = getDB();

// Find duplicate groups by exact nama_lengkap + tanggal_lahir
$dupGroups = $pdo->query("
    SELECT nama_lengkap, tanggal_lahir, COUNT(*) AS cnt
    FROM oip_penduduk
    WHERE TRIM(nama_lengkap) <> ''
    GROUP BY nama_lengkap, tanggal_lahir
    HAVING cnt > 1
    ORDER BY cnt DESC, nama_lengkap ASC
")->fetchAll();

$groupedRows = [];
if (!empty($dupGroups)) {
    $stmt = $pdo->prepare("
        SELECT
            p.nik, p.nkk, p.nama_lengkap, p.tanggal_lahir, p.jenis_kelamin,
            p.keberadaan, p.hubungan_keluarga, p.rt, p.tanggal_terdaftar,
            TRIM(COALESCE(d.nama_dusun, '-')) AS nama_dusun,
            TRIM(COALESCE(rw.nama_rw, '-')) AS nama_rw,
            TRIM(COALESCE(rt.nama_rt, '-')) AS nama_rt,
            TRIM(COALESCE(pk.nama, '-')) AS nama_pekerjaan
        FROM oip_penduduk p
        LEFT JOIN oip_dusun d ON d.id_dusun = p.dusun
        LEFT JOIN oip_rw rw ON rw.id_rw = p.rw
        LEFT JOIN oip_rt rt ON rt.id_rt = p.rt
        LEFT JOIN oip_pekerjaan pk ON pk.id = p.pekerjaan
        WHERE p.nama_lengkap = :nama AND p.tanggal_lahir = :tgl
        ORDER BY p.keberadaan ASC, p.tanggal_terdaftar DESC
    ");
    foreach ($dupGroups as $g) {
        $stmt->execute([':nama' => $g['nama_lengkap'], ':tgl' => $g['tanggal_lahir']]);
        $groupedRows[] = [
            'nama' => $g['nama_lengkap'],
            'tgl' => $g['tanggal_lahir'],
            'rows' => $stmt->fetchAll(),
        ];
    }
}

// Find empty NIK / empty name / invalid gender rows
$anomalies = $pdo->query("
    SELECT
        p.nik, p.nkk, p.nama_lengkap, p.tanggal_lahir, p.jenis_kelamin,
        p.keberadaan, p.rt, p.tanggal_terdaftar,
        TRIM(COALESCE(d.nama_dusun, '-')) AS nama_dusun,
        TRIM(COALESCE(rw.nama_rw, '-')) AS nama_rw,
        TRIM(COALESCE(rt.nama_rt, '-')) AS nama_rt
    FROM oip_penduduk p
    LEFT JOIN oip_dusun d ON d.id_dusun = p.dusun
    LEFT JOIN oip_rw rw ON rw.id_rw = p.rw
    LEFT JOIN oip_rt rt ON rt.id_rt = p.rt
    WHERE TRIM(p.nik) = '' OR TRIM(p.nama_lengkap) = '' OR p.jenis_kelamin NOT IN ('L','P')
    ORDER BY p.nik ASC
")->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="alert alert-info">
  <span>
    Halaman ini membantu Anda memeriksa dan menghapus <strong>data serupa / duplikat</strong> di dalam tabel <code>oip_penduduk</code> secara aman.
    Centang hanya baris yang memang ingin dihapus, lalu klik tombol hapus. Pastikan Anda menyimpan cadangan database terlebih dahulu.
  </span>
</div>

<form method="post" action="action.php" onsubmit="return confirm('Hapus semua baris yang dicentang dari database sedongkidul?');">
  <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
  <input type="hidden" name="action" value="delete_bulk">

  <!-- Anomali -->
  <?php if (!empty($anomalies)): ?>
    <div class="card">
      <div class="card-header">
        <div>
          <h2 class="card-title">Data Kosong / Tidak Lengkap (<?= count($anomalies) ?> baris)</h2>
          <div class="card-subtitle">Baris dengan NIK kosong, nama kosong, atau jenis kelamin tidak valid</div>
        </div>
        <button type="submit" class="btn btn-danger btn-xs">Hapus Baris Terpilih</button>
      </div>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th style="width:36px;">Pilih</th>
              <th>NIK</th>
              <th>Nama</th>
              <th class="center">JK</th>
              <th>Tgl Lahir</th>
              <th>Wilayah</th>
              <th class="center">Status</th>
              <th class="center">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($anomalies as $a): ?>
              <tr>
                <td class="center"><input type="checkbox" class="dup-check" name="keys[]" value="<?= h(json_encode(['nik' => $a['nik'], 'rt' => (int)$a['rt']])) ?>"></td>
                <td class="mono"><?= $a['nik'] !== '' ? h($a['nik']) : '<em style="color:#b91c1c">(kosong)</em>' ?></td>
                <td><?= trim($a['nama_lengkap']) !== '' ? h($a['nama_lengkap']) : '<em style="color:#b91c1c">(kosong)</em>' ?></td>
                <td class="center"><span class="badge badge-danger"><?= h($a['jenis_kelamin']) ?></span></td>
                <td><?= h(formatTanggal($a['tanggal_lahir'])) ?></td>
                <td>Dsn <?= h($a['nama_dusun']) ?> / RW <?= h($a['nama_rw']) ?> / RT <?= h($a['nama_rt']) ?></td>
                <td class="center"><span class="badge <?= h(keberadaanBadgeClass($a['keberadaan'])) ?>"><?= h(keberadaanLabel($a['keberadaan'])) ?></span></td>
                <td class="center"><a href="input.php?edit=<?= urlencode($a['nik']) ?>&amp;rt=<?= (int)$a['rt'] ?>" class="btn btn-outline btn-xs">Edit</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <!-- Duplikat Nama + Tgl Lahir -->
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Kelompok Nama &amp; Tanggal Lahir Sama (<?= count($groupedRows) ?> kelompok)</h2>
        <div class="card-subtitle">Tidak otomatis menghapus — bandingkan NIK, wilayah, dan status sebelum memilih baris yang dihapus.</div>
      </div>
      <div style="display:flex;gap:8px;align-items:center;">
        <label style="font-size:12.5px;display:inline-flex;align-items:center;gap:5px;cursor:pointer;">
          <input type="checkbox" id="selectAllDup"> Pilih Semua
        </label>
        <button type="submit" class="btn btn-danger btn-sm">Hapus Baris Terpilih</button>
      </div>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th style="width:36px;">Pilih</th>
            <th>Nama &amp; Tgl Lahir</th>
            <th>NIK</th>
            <th class="center">JK</th>
            <th>Pekerjaan</th>
            <th>Wilayah</th>
            <th class="center">Status</th>
            <th>Terdaftar</th>
            <th class="center">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($groupedRows)): ?>
            <tr><td colspan="9" class="empty-state">Tidak ditemukan data duplikat nama &amp; tanggal lahir.</td></tr>
          <?php else: ?>
            <?php foreach ($groupedRows as $gi => $group): ?>
              <?php foreach ($group['rows'] as $ri => $r): ?>
                <tr style="<?= $gi % 2 === 1 ? 'background:#f8fafc;' : '' ?>">
                  <td class="center">
                    <input type="checkbox" class="dup-check" name="keys[]" value="<?= h(json_encode(['nik' => $r['nik'], 'rt' => (int)$r['rt']])) ?>">
                  </td>
                  <td>
                    <?php if ($ri === 0): ?>
                      <strong><?= h($group['nama']) ?></strong>
                      <div style="font-size:11.5px;color:var(--text-soft);"><?= h(formatTanggal($group['tgl'])) ?> (<?= count($group['rows']) ?> data)</div>
                    <?php else: ?>
                      <span style="color:var(--text-soft);font-size:12px;">&#8627; sama</span>
                    <?php endif; ?>
                  </td>
                  <td class="mono"><?= h($r['nik']) ?></td>
                  <td class="center"><span class="badge <?= $r['jenis_kelamin'] === 'L' ? 'badge-male' : 'badge-female' ?>"><?= h($r['jenis_kelamin']) ?></span></td>
                  <td><?= h($r['nama_pekerjaan']) ?></td>
                  <td class="nowrap">Dsn <?= h($r['nama_dusun']) ?> / RW <?= h($r['nama_rw']) ?> / RT <?= h($r['nama_rt']) ?></td>
                  <td class="center"><span class="badge <?= h(keberadaanBadgeClass($r['keberadaan'])) ?>"><?= h(keberadaanLabel($r['keberadaan'])) ?></span></td>
                  <td class="nowrap"><?= h(formatTanggal($r['tanggal_terdaftar'])) ?></td>
                  <td class="center nowrap">
                    <a href="detail.php?nik=<?= urlencode($r['nik']) ?>&amp;rt=<?= (int)$r['rt'] ?>" class="btn btn-outline btn-xs">Detail</a>
                    <a href="input.php?edit=<?= urlencode($r['nik']) ?>&amp;rt=<?= (int)$r['rt'] ?>" class="btn btn-outline btn-xs">Edit</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</form>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
