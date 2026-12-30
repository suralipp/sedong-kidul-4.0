<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

$pdo = getDB();
$lookups = getLookups();
$desa = getDesaInfo();

$isEdit = isset($_GET['edit']) || isset($_POST['is_edit']);
$origNik = (string)($_POST['orig_nik'] ?? ($_GET['edit'] ?? ''));
$origRt = isset($_POST['orig_rt']) ? (int)$_POST['orig_rt'] : (isset($_GET['rt']) ? (int)$_GET['rt'] : 0);

$activeNav = $isEdit ? 'data' : 'input';
$pageTitle = $isEdit ? 'Edit Data Penduduk' : 'Input Data Penduduk Baru';

$errors = [];
$form = [
    'nik' => '',
    'nkk' => '',
    'nama_lengkap' => '',
    'tempat_lahir' => 'Cirebon',
    'tanggal_lahir' => '',
    'jenis_kelamin' => 'L',
    'dusun' => '',
    'rw' => '',
    'rt' => '',
    'alamat' => '',
    'agama' => '1',
    'status_kawin' => '1',
    'status_tinggal' => '1',
    'pekerjaan' => '1',
    'pendidikan' => '3',
    'golongan_darah' => '13',
    'kewarganegaraan' => '1',
    'hubungan_keluarga' => '4',
    'id_kepala_keluarga' => '',
    'bapak' => '',
    'ibu' => '',
    'no_telpon' => '',
    'akte' => '',
    'cacat' => '0',
    'keberadaan' => '0',
];

if ($isEdit && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $stmt = $pdo->prepare('SELECT * FROM oip_penduduk WHERE nik = :nik AND rt = :rt LIMIT 1');
    $stmt->execute([':nik' => $origNik, ':rt' => $origRt]);
    $existing = $stmt->fetch();
    if (!$existing) {
        setFlash('danger', 'Data penduduk tidak ditemukan.');
        header('Location: data.php');
        exit;
    }
    foreach ($form as $k => $_) {
        if (array_key_exists($k, $existing)) {
            $form[$k] = (string)($existing[$k] ?? '');
        }
    }
    if ($form['tanggal_lahir'] === '0000-00-00') {
        $form['tanggal_lahir'] = '';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf((string)($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    }

    foreach ($form as $k => $_) {
        $form[$k] = trim((string)($_POST[$k] ?? ''));
    }

    if ($form['nik'] === '') {
        $errors[] = 'NIK wajib diisi.';
    } elseif (strlen($form['nik']) > 16) {
        $errors[] = 'NIK maksimal 16 karakter.';
    }
    if ($form['nama_lengkap'] === '') {
        $errors[] = 'Nama lengkap wajib diisi.';
    }
    if (!in_array($form['jenis_kelamin'], ['L', 'P'], true)) {
        $errors[] = 'Pilih jenis kelamin Laki-laki atau Perempuan.';
    }
    if ($form['tanggal_lahir'] === '' || !isValidDate($form['tanggal_lahir'])) {
        $errors[] = 'Tanggal lahir tidak valid (gunakan format YYYY-MM-DD).';
    }
    if (!ctype_digit($form['dusun']) || (int)$form['dusun'] <= 0) {
        $errors[] = 'Pilih Dusun terlebih dahulu.';
    }
    if (!ctype_digit($form['rw']) || (int)$form['rw'] <= 0) {
        $errors[] = 'Pilih RW terlebih dahulu.';
    }
    if (!ctype_digit($form['rt']) || (int)$form['rt'] <= 0) {
        $errors[] = 'Pilih RT terlebih dahulu.';
    }

    $idKk = $form['id_kepala_keluarga'];
    if ($idKk === '' && $form['hubungan_keluarga'] === '1') {
        $idKk = $form['nik'];
    }

    if (empty($errors)) {
        try {
            if ($isEdit) {
                // Check PK collision if nik or rt changed
                if ($form['nik'] !== $origNik || (int)$form['rt'] !== $origRt) {
                    $chk = $pdo->prepare('SELECT COUNT(*) FROM oip_penduduk WHERE nik = :nik AND rt = :rt');
                    $chk->execute([':nik' => $form['nik'], ':rt' => (int)$form['rt']]);
                    if ((int)$chk->fetchColumn() > 0) {
                        $errors[] = 'Kombinasi NIK dan RT tersebut sudah digunakan oleh penduduk lain.';
                    }
                }
                if (empty($errors)) {
                    $sql = "
                        UPDATE oip_penduduk SET
                            nik = :nik,
                            nkk = :nkk,
                            nama_lengkap = :nama_lengkap,
                            tempat_lahir = :tempat_lahir,
                            tanggal_lahir = :tanggal_lahir,
                            jenis_kelamin = :jenis_kelamin,
                            dusun = :dusun,
                            rw = :rw,
                            rt = :rt,
                            alamat = :alamat,
                            agama = :agama,
                            status_kawin = :status_kawin,
                            status_tinggal = :status_tinggal,
                            pekerjaan = :pekerjaan,
                            pendidikan = :pendidikan,
                            golongan_darah = :golongan_darah,
                            kewarganegaraan = :kewarganegaraan,
                            hubungan_keluarga = :hubungan_keluarga,
                            id_kepala_keluarga = :id_kepala_keluarga,
                            bapak = :bapak,
                            ibu = :ibu,
                            no_telpon = :no_telpon,
                            akte = :akte,
                            cacat = :cacat,
                            keberadaan = :keberadaan
                        WHERE nik = :orig_nik AND rt = :orig_rt
                    ";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':nik' => $form['nik'],
                        ':nkk' => $form['nkk'],
                        ':nama_lengkap' => $form['nama_lengkap'],
                        ':tempat_lahir' => $form['tempat_lahir'],
                        ':tanggal_lahir' => $form['tanggal_lahir'],
                        ':jenis_kelamin' => $form['jenis_kelamin'],
                        ':dusun' => (int)$form['dusun'],
                        ':rw' => (int)$form['rw'],
                        ':rt' => (int)$form['rt'],
                        ':alamat' => $form['alamat'],
                        ':agama' => (int)$form['agama'],
                        ':status_kawin' => (int)$form['status_kawin'],
                        ':status_tinggal' => (int)$form['status_tinggal'],
                        ':pekerjaan' => (int)$form['pekerjaan'],
                        ':pendidikan' => (int)$form['pendidikan'],
                        ':golongan_darah' => (int)$form['golongan_darah'],
                        ':kewarganegaraan' => (int)$form['kewarganegaraan'],
                        ':hubungan_keluarga' => (int)$form['hubungan_keluarga'],
                        ':id_kepala_keluarga' => $idKk,
                        ':bapak' => $form['bapak'],
                        ':ibu' => $form['ibu'],
                        ':no_telpon' => $form['no_telpon'],
                        ':akte' => $form['akte'],
                        ':cacat' => (int)$form['cacat'],
                        ':keberadaan' => (int)$form['keberadaan'],
                        ':orig_nik' => $origNik,
                        ':orig_rt' => $origRt,
                    ]);
                    setFlash('success', 'Data penduduk "' . $form['nama_lengkap'] . '" berhasil diperbarui.');
                    header('Location: detail.php?nik=' . urlencode($form['nik']) . '&rt=' . (int)$form['rt']);
                    exit;
                }
            } else {
                // Check duplicate PK or NIK
                $chk = $pdo->prepare('SELECT COUNT(*) FROM oip_penduduk WHERE nik = :nik');
                $chk->execute([':nik' => $form['nik']]);
                if ((int)$chk->fetchColumn() > 0) {
                    $errors[] = 'NIK ' . $form['nik'] . ' sudah terdaftar di database.';
                } else {
                    $sql = "
                        INSERT INTO oip_penduduk (
                            nik, ktp_expired, passport, passport_expired, simtype, sim, jamkesmas,
                            nama_lengkap, tempat_lahir, tanggal_lahir, akte, no_telpon, jenis_kelamin,
                            dusun, rw, rt, alamat, agama, status_kawin, status_tinggal, pekerjaan,
                            pendidikan, golongan_darah, kewarganegaraan, id_struktural, is_kadus,
                            is_ketua_rt, is_ketua_rw, hubungan_keluarga, nkk, id_kepala_keluarga,
                            qdad, bapak, nik_bapak, qmom, ibu, nik_ibu, filename, location,
                            akta_nikah, tanggal_nikah, akta_cerai, tanggal_cerai, desa, keberadaan,
                            cacat, pendidikan_saat_ini, detail_pendidikan, tanggal_terdaftar, waktu_terdaftar
                        ) VALUES (
                            :nik, NULL, '', NULL, '', '', '',
                            :nama_lengkap, :tempat_lahir, :tanggal_lahir, :akte, :no_telpon, :jenis_kelamin,
                            :dusun, :rw, :rt, :alamat, :agama, :status_kawin, :status_tinggal, :pekerjaan,
                            :pendidikan, :golongan_darah, :kewarganegaraan, 0, 0,
                            0, 0, :hubungan_keluarga, :nkk, :id_kepala_keluarga,
                            0, :bapak, '', 0, :ibu, '', 'defaultPenduduk.jpg', 'myLib/img/desa/penduduk/',
                            '', NULL, '', NULL, :desa, :keberadaan,
                            :cacat, 1, '', :tanggal_terdaftar, :waktu_terdaftar
                        )
                    ";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':nik' => $form['nik'],
                        ':nama_lengkap' => $form['nama_lengkap'],
                        ':tempat_lahir' => $form['tempat_lahir'],
                        ':tanggal_lahir' => $form['tanggal_lahir'],
                        ':akte' => $form['akte'],
                        ':no_telpon' => $form['no_telpon'],
                        ':jenis_kelamin' => $form['jenis_kelamin'],
                        ':dusun' => (int)$form['dusun'],
                        ':rw' => (int)$form['rw'],
                        ':rt' => (int)$form['rt'],
                        ':alamat' => $form['alamat'],
                        ':agama' => (int)$form['agama'],
                        ':status_kawin' => (int)$form['status_kawin'],
                        ':status_tinggal' => (int)$form['status_tinggal'],
                        ':pekerjaan' => (int)$form['pekerjaan'],
                        ':pendidikan' => (int)$form['pendidikan'],
                        ':golongan_darah' => (int)$form['golongan_darah'],
                        ':kewarganegaraan' => (int)$form['kewarganegaraan'],
                        ':hubungan_keluarga' => (int)$form['hubungan_keluarga'],
                        ':nkk' => $form['nkk'],
                        ':id_kepala_keluarga' => $idKk,
                        ':bapak' => $form['bapak'],
                        ':ibu' => $form['ibu'],
                        ':desa' => $desa['id_desa'] ?: DEFAULT_DESA_ID,
                        ':keberadaan' => (int)$form['keberadaan'],
                        ':cacat' => (int)$form['cacat'],
                        ':tanggal_terdaftar' => date('Y-m-d'),
                        ':waktu_terdaftar' => date('H:i:s'),
                    ]);
                    setFlash('success', 'Data penduduk "' . $form['nama_lengkap'] . '" berhasil disimpan.');
                    if (!empty($_POST['save_and_new'])) {
                        header('Location: input.php');
                    } else {
                        header('Location: detail.php?nik=' . urlencode($form['nik']) . '&rt=' . (int)$form['rt']);
                    }
                    exit;
                }
            }
        } catch (PDOException $e) {
            $errors[] = 'Gagal menyimpan ke database: ' . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
  <div class="card-header">
    <div>
      <h2 class="card-title"><?= $isEdit ? 'Perbarui Data Penduduk' : 'Formulir Input Data Penduduk' ?></h2>
      <div class="card-subtitle">Data langsung tersimpan ke tabel <code>oip_penduduk</code> pada database <code><?= h(DB_NAME) ?></code>.</div>
    </div>
    <a href="data.php" class="btn btn-outline btn-xs">&larr; Kembali ke Data</a>
  </div>
  <div class="card-body">
    <?php if (!empty($errors)): ?>
      <div class="alert alert-danger" style="flex-direction:column;align-items:flex-start;">
        <strong>Mohon perbaiki kesalahan berikut:</strong>
        <ul style="margin:6px 0 0 18px;padding:0;">
          <?php foreach ($errors as $err): ?>
            <li><?= h($err) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form method="post" action="input.php<?= $isEdit ? '?edit=' . urlencode($origNik) . '&rt=' . $origRt : '' ?>">
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <?php if ($isEdit): ?>
        <input type="hidden" name="is_edit" value="1">
        <input type="hidden" name="orig_nik" value="<?= h($origNik) ?>">
        <input type="hidden" name="orig_rt" value="<?= $origRt ?>">
      <?php endif; ?>

      <div class="section-title">1. Identitas Pribadi</div>
      <div class="form-grid-2">
        <div class="form-group">
          <label class="form-label">NIK <span class="req">*</span></label>
          <input type="text" name="nik" id="inputNik" class="form-control mono" maxlength="16" required value="<?= h($form['nik']) ?>" placeholder="16 digit NIK">
          <span class="form-hint">Contoh: 320909xxxxxxxxxx</span>
        </div>
        <div class="form-group">
          <label class="form-label">No. Kartu Keluarga (NKK)</label>
          <input type="text" name="nkk" class="form-control mono" maxlength="20" value="<?= h($form['nkk']) ?>" placeholder="16 digit No. KK">
        </div>
        <div class="form-group">
          <label class="form-label">Nama Lengkap <span class="req">*</span></label>
          <input type="text" name="nama_lengkap" class="form-control" maxlength="100" required value="<?= h($form['nama_lengkap']) ?>" placeholder="Sesuai KTP / KK">
        </div>
        <div class="form-group">
          <label class="form-label">Jenis Kelamin <span class="req">*</span></label>
          <select name="jenis_kelamin" class="form-control" required>
            <option value="L" <?= $form['jenis_kelamin'] === 'L' ? 'selected' : '' ?>>Laki-laki (L)</option>
            <option value="P" <?= $form['jenis_kelamin'] === 'P' ? 'selected' : '' ?>>Perempuan (P)</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Tempat Lahir</label>
          <input type="text" name="tempat_lahir" class="form-control" maxlength="100" value="<?= h($form['tempat_lahir']) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Tanggal Lahir <span class="req">*</span></label>
          <input type="date" name="tanggal_lahir" class="form-control" required value="<?= h($form['tanggal_lahir']) ?>">
        </div>
      </div>

      <div class="section-title">2. Wilayah &amp; Alamat</div>
      <div class="grid-3">
        <div class="form-group">
          <label class="form-label">Dusun <span class="req">*</span></label>
          <select name="dusun" id="selectDusun" class="form-control" required>
            <option value="">-- Pilih Dusun --</option>
            <?php foreach ($lookups['dusun'] as $d): ?>
              <option value="<?= (int)$d['id'] ?>" <?= $form['dusun'] === (string)$d['id'] ? 'selected' : '' ?>>Dusun <?= h($d['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">RW <span class="req">*</span></label>
          <select name="rw" id="selectRw" class="form-control" data-allow-empty="0" data-selected="<?= h($form['rw']) ?>" required>
            <option value="">-- Pilih RW --</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">RT <span class="req">*</span></label>
          <select name="rt" id="selectRt" class="form-control" data-allow-empty="0" data-selected="<?= h($form['rt']) ?>" required>
            <option value="">-- Pilih RT --</option>
          </select>
        </div>
        <div class="form-group span-full">
          <label class="form-label">Alamat Lengkap / Blok / Jalan</label>
          <textarea name="alamat" class="form-control" placeholder="Contoh: Blok Pahing Jl. Jenderal Sudirman No. 12"><?= h($form['alamat']) ?></textarea>
        </div>
      </div>

      <div class="section-title">3. Pekerjaan, Pendidikan &amp; Status</div>
      <div class="grid-3">
        <div class="form-group">
          <label class="form-label">Pekerjaan</label>
          <select name="pekerjaan" class="form-control">
            <?php foreach ($lookups['pekerjaan'] as $pk): ?>
              <option value="<?= (int)$pk['id'] ?>" <?= $form['pekerjaan'] === (string)$pk['id'] ? 'selected' : '' ?>><?= h($pk['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Pendidikan Terakhir</label>
          <select name="pendidikan" class="form-control">
            <?php foreach ($lookups['pendidikan'] as $pd): ?>
              <option value="<?= (int)$pd['id'] ?>" <?= $form['pendidikan'] === (string)$pd['id'] ? 'selected' : '' ?>><?= h($pd['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Agama</label>
          <select name="agama" class="form-control">
            <?php foreach ($lookups['agama'] as $ag): ?>
              <option value="<?= (int)$ag['id'] ?>" <?= $form['agama'] === (string)$ag['id'] ? 'selected' : '' ?>><?= h($ag['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Status Perkawinan</label>
          <select name="status_kawin" class="form-control">
            <?php foreach ($lookups['status_kawin'] as $sk): ?>
              <option value="<?= (int)$sk['id'] ?>" <?= $form['status_kawin'] === (string)$sk['id'] ? 'selected' : '' ?>><?= h($sk['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Status Tinggal</label>
          <select name="status_tinggal" class="form-control">
            <?php foreach ($lookups['status_tinggal'] as $st): ?>
              <option value="<?= (int)$st['id'] ?>" <?= $form['status_tinggal'] === (string)$st['id'] ? 'selected' : '' ?>><?= h($st['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Status Keberadaan</label>
          <select name="keberadaan" class="form-control">
            <option value="0" <?= $form['keberadaan'] === '0' ? 'selected' : '' ?>>Aktif / Hidup</option>
            <option value="1" <?= $form['keberadaan'] === '1' ? 'selected' : '' ?>>Meninggal</option>
            <option value="2" <?= $form['keberadaan'] === '2' ? 'selected' : '' ?>>Pindah</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Golongan Darah</label>
          <select name="golongan_darah" class="form-control">
            <?php foreach ($lookups['golongan_darah'] as $gd): ?>
              <option value="<?= (int)$gd['id'] ?>" <?= $form['golongan_darah'] === (string)$gd['id'] ? 'selected' : '' ?>><?= h($gd['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Kewarganegaraan</label>
          <select name="kewarganegaraan" class="form-control">
            <?php foreach ($lookups['kewarganegaraan'] as $kw): ?>
              <option value="<?= (int)$kw['id'] ?>" <?= $form['kewarganegaraan'] === (string)$kw['id'] ? 'selected' : '' ?>><?= h($kw['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Disabilitas / Cacat</label>
          <select name="cacat" class="form-control">
            <?php foreach ($lookups['cacat'] as $cc): ?>
              <option value="<?= (int)$cc['id'] ?>" <?= $form['cacat'] === (string)$cc['id'] ? 'selected' : '' ?>><?= h($cc['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="section-title">4. Hubungan Keluarga, Orang Tua &amp; Kontak</div>
      <div class="form-grid-2">
        <div class="form-group">
          <label class="form-label">Hubungan Dalam Keluarga</label>
          <select name="hubungan_keluarga" id="inputHubungan" class="form-control">
            <?php foreach ($lookups['hubungan_keluarga'] as $hk): ?>
              <option value="<?= (int)$hk['id'] ?>" <?= $form['hubungan_keluarga'] === (string)$hk['id'] ? 'selected' : '' ?>><?= h($hk['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">NIK Kepala Keluarga</label>
          <input type="text" name="id_kepala_keluarga" id="inputIdKk" class="form-control mono" maxlength="16" value="<?= h($form['id_kepala_keluarga']) ?>" placeholder="Otomatis terisi jika Kepala Keluarga">
        </div>
        <div class="form-group">
          <label class="form-label">Nama Ayah / Bapak</label>
          <input type="text" name="bapak" class="form-control" maxlength="100" value="<?= h($form['bapak']) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Nama Ibu</label>
          <input type="text" name="ibu" class="form-control" maxlength="100" value="<?= h($form['ibu']) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">No. Telepon / HP</label>
          <input type="text" name="no_telpon" class="form-control" maxlength="100" value="<?= h($form['no_telpon']) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">No. Akta Kelahiran</label>
          <input type="text" name="akte" class="form-control" maxlength="30" value="<?= h($form['akte']) ?>">
        </div>
      </div>

      <div class="actions-row" style="margin-top:22px;padding-top:16px;border-top:1px solid var(--border);">
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Data Penduduk' ?></button>
        <?php if (!$isEdit): ?>
          <button type="submit" name="save_and_new" value="1" class="btn btn-outline">Simpan &amp; Tambah Lagi</button>
        <?php endif; ?>
        <a href="data.php" class="btn btn-outline">Batal</a>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  initWilayahCascade(<?= json_encode(['rw' => $lookups['rw'], 'rt' => $lookups['rt']], JSON_UNESCAPED_UNICODE) ?>);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
