<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

$nik = (string)($_GET['nik'] ?? '');
$rt = isset($_GET['rt']) ? (int)$_GET['rt'] : 0;

$pdo = getDB();
$stmt = $pdo->prepare("
    SELECT
        p.*,
        TRIM(COALESCE(d.nama_dusun, '-')) AS nama_dusun,
        TRIM(COALESCE(rw.nama_rw, '-')) AS nama_rw,
        TRIM(COALESCE(rt.nama_rt, '-')) AS nama_rt,
        TRIM(COALESCE(ag.nama, '-')) AS nama_agama,
        TRIM(COALESCE(pd.nama, '-')) AS nama_pendidikan,
        TRIM(COALESCE(pk.nama, '-')) AS nama_pekerjaan,
        TRIM(COALESCE(sk.nama, '-')) AS nama_status_kawin,
        TRIM(COALESCE(st.nama, '-')) AS nama_status_tinggal,
        TRIM(COALESCE(gd.nama, '-')) AS nama_golongan_darah,
        TRIM(COALESCE(kw.nama, '-')) AS nama_kewarganegaraan,
        TRIM(COALESCE(hk.nama, '-')) AS nama_hubungan,
        TRIM(COALESCE(cc.nama, 'Tidak Cacat')) AS nama_cacat
    FROM oip_penduduk p
    LEFT JOIN oip_dusun d ON d.id_dusun = p.dusun
    LEFT JOIN oip_rw rw ON rw.id_rw = p.rw
    LEFT JOIN oip_rt rt ON rt.id_rt = p.rt
    LEFT JOIN oip_agama ag ON ag.id = p.agama
    LEFT JOIN oip_pendidikan pd ON pd.id = p.pendidikan
    LEFT JOIN oip_pekerjaan pk ON pk.id = p.pekerjaan
    LEFT JOIN oip_status_kawin sk ON sk.id = p.status_kawin
    LEFT JOIN oip_status_tinggal st ON st.id = p.status_tinggal
    LEFT JOIN oip_golongan_darah gd ON gd.id = p.golongan_darah
    LEFT JOIN oip_kewarganegaraan kw ON kw.id = p.kewarganegaraan
    LEFT JOIN oip_hubungan_keluarga hk ON hk.id = p.hubungan_keluarga
    LEFT JOIN oip_cacat cc ON cc.id = p.cacat
    WHERE p.nik = :nik AND p.rt = :rt
    LIMIT 1
");
$stmt->execute([':nik' => $nik, ':rt' => $rt]);
$p = $stmt->fetch();

if (!$p) {
    setFlash('danger', 'Data penduduk tidak ditemukan.');
    header('Location: data.php');
    exit;
}

$family = [];
if (trim((string)$p['nkk']) !== '') {
    $fStmt = $pdo->prepare("
        SELECT
            p.nik, p.rt, p.nama_lengkap, p.jenis_kelamin, p.tanggal_lahir,
            p.hubungan_keluarga, p.keberadaan,
            TRIM(COALESCE(hk.nama, '-')) AS nama_hubungan,
            TRIM(COALESCE(pk.nama, '-')) AS nama_pekerjaan
        FROM oip_penduduk p
        LEFT JOIN oip_hubungan_keluarga hk ON hk.id = p.hubungan_keluarga
        LEFT JOIN oip_pekerjaan pk ON pk.id = p.pekerjaan
        WHERE p.nkk = :nkk
        ORDER BY p.hubungan_keluarga ASC, p.tanggal_lahir ASC
    ");
    $fStmt->execute([':nkk' => $p['nkk']]);
    $family = $fStmt->fetchAll();
}

$umur = hitungUmur($p['tanggal_lahir']);
$activeNav = 'data';
$pageTitle = 'Detail Penduduk';

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title" style="font-size:18px;">
        <?= trim($p['nama_lengkap']) !== '' ? h($p['nama_lengkap']) : '(Tanpa Nama)' ?>
        <?php if ((int)$p['hubungan_keluarga'] === 1): ?>
          <span class="badge badge-kk" style="margin-left:6px;">Kepala Keluarga</span>
        <?php endif; ?>
        <span class="badge <?= h(keberadaanBadgeClass($p['keberadaan'])) ?>" style="margin-left:4px;"><?= h(keberadaanLabel($p['keberadaan'])) ?></span>
      </h2>
      <div class="card-subtitle mono">NIK: <?= $p['nik'] !== '' ? h($p['nik']) : '(kosong)' ?> &bull; NKK: <?= $p['nkk'] !== '' ? h($p['nkk']) : '-' ?></div>
    </div>
    <div class="export-bar no-print">
      <a href="data.php" class="btn btn-outline btn-xs">&larr; Kembali</a>
      <button type="button" onclick="window.print()" class="btn btn-outline btn-xs">Cetak</button>
      <a href="input.php?edit=<?= urlencode($p['nik']) ?>&amp;rt=<?= (int)$p['rt'] ?>" class="btn btn-primary btn-xs">Edit Data</a>
      <button type="button" class="btn btn-danger-outline btn-xs"
        onclick='confirmDelete(<?= json_encode($p["nik"]) ?>, <?= (int)$p["rt"] ?>, <?= json_encode($p["nama_lengkap"]) ?>, "data.php")'>Hapus</button>
    </div>
  </div>
  <div class="card-body">
    <div class="kv-grid">
      <div><div class="kv-label">Jenis Kelamin</div><div class="kv-value"><?= h(jkLabel($p['jenis_kelamin'])) ?></div></div>
      <div><div class="kv-label">Tempat / Tanggal Lahir</div><div class="kv-value"><?= h($p['tempat_lahir'] ?: '-') ?>, <?= h(formatTanggal($p['tanggal_lahir'])) ?></div></div>
      <div><div class="kv-label">Umur Saat Ini</div><div class="kv-value"><?= $umur !== null ? $umur . ' Tahun' : '-' ?></div></div>
      <div><div class="kv-label">Pekerjaan</div><div class="kv-value"><?= h($p['nama_pekerjaan']) ?></div></div>
      <div><div class="kv-label">Pendidikan Terakhir</div><div class="kv-value"><?= h($p['nama_pendidikan']) ?></div></div>
      <div><div class="kv-label">Agama</div><div class="kv-value"><?= h($p['nama_agama']) ?></div></div>
      <div><div class="kv-label">Status Perkawinan</div><div class="kv-value"><?= h($p['nama_status_kawin']) ?></div></div>
      <div><div class="kv-label">Status Tinggal</div><div class="kv-value"><?= h($p['nama_status_tinggal']) ?></div></div>
      <div><div class="kv-label">Hubungan Keluarga</div><div class="kv-value"><?= h($p['nama_hubungan']) ?></div></div>
      <div><div class="kv-label">Golongan Darah</div><div class="kv-value"><?= h($p['nama_golongan_darah']) ?></div></div>
      <div><div class="kv-label">Kewarganegaraan</div><div class="kv-value"><?= h($p['nama_kewarganegaraan']) ?></div></div>
      <div><div class="kv-label">Disabilitas / Cacat</div><div class="kv-value"><?= h($p['nama_cacat']) ?></div></div>
      <div><div class="kv-label">Wilayah</div><div class="kv-value">Dusun <?= h($p['nama_dusun']) ?> / RW <?= h($p['nama_rw']) ?> / RT <?= h($p['nama_rt']) ?></div></div>
      <div><div class="kv-label">Alamat</div><div class="kv-value"><?= h($p['alamat'] ?: '-') ?></div></div>
      <div><div class="kv-label">Nama Ayah / Bapak</div><div class="kv-value"><?= h($p['bapak'] ?: '-') ?></div></div>
      <div><div class="kv-label">Nama Ibu</div><div class="kv-value"><?= h($p['ibu'] ?: '-') ?></div></div>
      <div><div class="kv-label">No. Telepon</div><div class="kv-value"><?= h($p['no_telpon'] ?: '-') ?></div></div>
      <div><div class="kv-label">No. Akta Kelahiran</div><div class="kv-value"><?= h($p['akte'] ?: '-') ?></div></div>
      <div><div class="kv-label">NIK Kepala Keluarga</div><div class="kv-value mono"><?= h($p['id_kepala_keluarga'] ?: '-') ?></div></div>
      <div><div class="kv-label">Terdaftar Pada</div><div class="kv-value"><?= h(formatTanggal($p['tanggal_terdaftar'])) ?> <?= h($p['waktu_terdaftar'] ?? '') ?></div></div>
    </div>
  </div>
</div>

<?php if (!empty($family)): ?>
  <div class="card">
    <div class="card-header">
      <div>
        <h2 class="card-title">Anggota Satu Kartu Keluarga (NKK: <?= h($p['nkk']) ?>)</h2>
        <div class="card-subtitle"><?= count($family) ?> anggota tercatat</div>
      </div>
      <a href="data.php?q=<?= urlencode($p['nkk']) ?>&amp;keberadaan=all" class="btn btn-outline btn-xs">Buka di Sortir Data &rarr;</a>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>NIK</th><th>Nama Lengkap</th><th class="center">JK</th><th>Umur</th><th>Hubungan</th><th>Pekerjaan</th><th class="center">Status</th></tr></thead>
        <tbody>
          <?php foreach ($family as $fm): ?>
            <tr style="<?= $fm['nik'] === $p['nik'] ? 'background:var(--primary-soft);' : '' ?>">
              <td class="mono"><?= h($fm['nik']) ?></td>
              <td><a href="detail.php?nik=<?= urlencode($fm['nik']) ?>&amp;rt=<?= (int)$fm['rt'] ?>"><strong><?= h($fm['nama_lengkap']) ?></strong></a></td>
              <td class="center"><span class="badge <?= $fm['jenis_kelamin'] === 'L' ? 'badge-male' : 'badge-female' ?>"><?= h($fm['jenis_kelamin']) ?></span></td>
              <td><?php $fu = hitungUmur($fm['tanggal_lahir']); echo $fu !== null ? $fu . ' thn' : '-'; ?></td>
              <td><?= (int)$fm['hubungan_keluarga'] === 1 ? '<span class="badge badge-kk">Kepala Keluarga</span>' : h($fm['nama_hubungan']) ?></td>
              <td><?= h($fm['nama_pekerjaan']) ?></td>
              <td class="center"><span class="badge <?= h(keberadaanBadgeClass($fm['keberadaan'])) ?>"><?= h(keberadaanLabel($fm['keberadaan'])) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
