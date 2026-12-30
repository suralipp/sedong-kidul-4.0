<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/database.php';

$publicPages = ['login.php', 'logout.php'];
$currentPage = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
if (!in_array($currentPage, $publicPages, true) && empty($_SESSION['admin_user_id'])) {
    header('Location: login.php');
    exit;
}

function h(?string $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function num(int|float|string|null $value): string
{
    return number_format((float)($value ?? 0), 0, ',', '.');
}

function pct(int|float $part, int|float $total): string
{
    if ($total <= 0) {
        return '0,0%';
    }
    return number_format(($part / $total) * 100, 1, ',', '.') . '%';
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(string $token): bool
{
    return !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function isValidDate(?string $date): bool
{
    if ($date === null || $date === '' || $date === '0000-00-00') {
        return false;
    }
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
        return false;
    }
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) && (int)$m[1] >= 1900;
}

function formatTanggal(?string $date): string
{
    if (!isValidDate($date)) {
        return '-';
    }
    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    [$y, $m, $d] = explode('-', $date);
    return (int)$d . ' ' . ($bulan[(int)$m] ?? $m) . ' ' . $y;
}

function hitungUmur(?string $tglLahir, ?string $refDate = null): ?int
{
    if (!isValidDate($tglLahir)) {
        return null;
    }
    $ref = ($refDate && isValidDate($refDate)) ? $refDate : date('Y-m-d');
    try {
        $birth = new DateTimeImmutable($tglLahir);
        $now = new DateTimeImmutable($ref);
        if ($birth > $now) {
            return null;
        }
        return $birth->diff($now)->y;
    } catch (Throwable) {
        return null;
    }
}

function keberadaanLabel(int|string|null $val): string
{
    return match ((int)($val ?? 0)) {
        0 => 'Aktif / Hidup',
        1 => 'Meninggal',
        2 => 'Pindah',
        3 => 'Migrasi',
        default => 'Lainnya',
    };
}

function keberadaanBadgeClass(int|string|null $val): string
{
    return match ((int)($val ?? 0)) {
        0 => 'badge-success',
        1 => 'badge-danger',
        2 => 'badge-warning',
        default => 'badge-neutral',
    };
}

function jkLabel(?string $jk): string
{
    return match (strtoupper(trim((string)$jk))) {
        'L' => 'Laki-laki',
        'P' => 'Perempuan',
        default => 'Tidak Valid',
    };
}

function getDesaInfo(): array
{
    static $desa = null;
    if ($desa !== null) {
        return $desa;
    }
    $pdo = getDB();
    $row = $pdo->query('SELECT * FROM oip_desa LIMIT 1')->fetch();
    $desa = $row ?: [
        'id_desa' => DEFAULT_DESA_ID,
        'nama_desa' => 'Sedongkidul',
        'kecamatan' => 'Sedong',
        'kabupaten' => 'Kab. Cirebon',
        'propinsi' => 'Jawa Barat',
        'alamat' => 'Jl. Jenderal Sudirman No. 56',
        'kode_pos' => '45189',
        'telepon1' => '',
        'email' => '',
    ];
    return $desa;
}

function getLookups(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $pdo = getDB();
    $cache = [
        'pekerjaan' => $pdo->query('SELECT id, TRIM(nama) AS nama FROM oip_pekerjaan ORDER BY id')->fetchAll(),
        'agama' => $pdo->query('SELECT id, TRIM(nama) AS nama FROM oip_agama ORDER BY id')->fetchAll(),
        'pendidikan' => $pdo->query('SELECT id, TRIM(nama) AS nama FROM oip_pendidikan ORDER BY id')->fetchAll(),
        'status_kawin' => $pdo->query('SELECT id, TRIM(nama) AS nama, label FROM oip_status_kawin ORDER BY id')->fetchAll(),
        'status_tinggal' => $pdo->query('SELECT id, TRIM(nama) AS nama FROM oip_status_tinggal ORDER BY id')->fetchAll(),
        'golongan_darah' => $pdo->query('SELECT id, TRIM(nama) AS nama FROM oip_golongan_darah ORDER BY id')->fetchAll(),
        'kewarganegaraan' => $pdo->query('SELECT id, TRIM(nama) AS nama FROM oip_kewarganegaraan ORDER BY id')->fetchAll(),
        'hubungan_keluarga' => $pdo->query('SELECT id, TRIM(nama) AS nama, shdk FROM oip_hubungan_keluarga ORDER BY id')->fetchAll(),
        'cacat' => $pdo->query('SELECT id, TRIM(nama) AS nama FROM oip_cacat ORDER BY id')->fetchAll(),
        'dusun' => $pdo->query('SELECT id_dusun AS id, TRIM(nama_dusun) AS nama FROM oip_dusun ORDER BY id_dusun')->fetchAll(),
        'rw' => $pdo->query('SELECT id_rw AS id, TRIM(nama_rw) AS nama, id_dusun FROM oip_rw ORDER BY id_dusun, nama_rw')->fetchAll(),
        'rt' => $pdo->query('SELECT id_rt AS id, TRIM(nama_rt) AS nama, id_rw FROM oip_rt ORDER BY id_rw, nama_rt')->fetchAll(),
        'kelompok_umur' => $pdo->query('SELECT id, TRIM(kelompok) AS kelompok, awal, akhir, TRIM(keterangan) AS keterangan FROM oip_kelompok_umur ORDER BY awal')->fetchAll(),
    ];
    return $cache;
}

function mapLookupById(array $rows): array
{
    $map = [];
    foreach ($rows as $row) {
        $map[(int)$row['id']] = $row['nama'];
    }
    return $map;
}

function parseFilters(array $src): array
{
    $keberadaanRaw = $src['keberadaan'] ?? '0';
    $keberadaan = ($keberadaanRaw === 'all') ? 'all' : (string)max(0, min(3, (int)$keberadaanRaw));

    $jkRaw = strtoupper(trim((string)($src['jk'] ?? '')));
    $jk = in_array($jkRaw, ['L', 'P'], true) ? $jkRaw : '';

    $umurMinRaw = trim((string)($src['umur_min'] ?? ''));
    $umurMaxRaw = trim((string)($src['umur_max'] ?? ''));
    $umurMin = ($umurMinRaw !== '' && is_numeric($umurMinRaw)) ? max(0, min(150, (int)$umurMinRaw)) : null;
    $umurMax = ($umurMaxRaw !== '' && is_numeric($umurMaxRaw)) ? max(0, min(150, (int)$umurMaxRaw)) : null;
    if ($umurMin !== null && $umurMax !== null && $umurMin > $umurMax) {
        [$umurMin, $umurMax] = [$umurMax, $umurMin];
    }

    $refDateRaw = trim((string)($src['ref_date'] ?? ''));
    $refDate = isValidDate($refDateRaw) ? $refDateRaw : date('Y-m-d');

    $sortOptions = ['nama', 'umur', 'nik', 'nkk', 'pekerjaan', 'wilayah', 'terdaftar'];
    $sortRaw = (string)($src['sort'] ?? 'nama');
    $sort = in_array($sortRaw, $sortOptions, true) ? $sortRaw : 'nama';
    $dir = strtolower((string)($src['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';

    $perPage = (int)($src['per_page'] ?? 50);
    if (!in_array($perPage, [25, 50, 100, 250], true)) {
        $perPage = 50;
    }

    return [
        'q' => trim((string)($src['q'] ?? '')),
        'jk' => $jk,
        'umur_min' => $umurMin,
        'umur_max' => $umurMax,
        'ref_date' => $refDate,
        'pekerjaan' => trim((string)($src['pekerjaan'] ?? '')),
        'hubungan' => trim((string)($src['hubungan'] ?? '')),
        'only_kk' => !empty($src['only_kk']) ? '1' : '',
        'dusun' => trim((string)($src['dusun'] ?? '')),
        'rw' => trim((string)($src['rw'] ?? '')),
        'rt' => trim((string)($src['rt'] ?? '')),
        'agama' => trim((string)($src['agama'] ?? '')),
        'pendidikan' => trim((string)($src['pendidikan'] ?? '')),
        'status_kawin' => trim((string)($src['status_kawin'] ?? '')),
        'status_tinggal' => trim((string)($src['status_tinggal'] ?? '')),
        'keberadaan' => $keberadaan,
        'sort' => $sort,
        'dir' => $dir,
        'per_page' => $perPage,
        'page' => max(1, (int)($src['page'] ?? 1)),
    ];
}

function buildFilterWhere(array $f, string $alias = 'p'): array
{
    $where = [];
    $params = [];

    if ($f['keberadaan'] !== 'all') {
        $where[] = "$alias.keberadaan = :f_keberadaan";
        $params[':f_keberadaan'] = (int)$f['keberadaan'];
    }

    if ($f['jk'] !== '') {
        $where[] = "$alias.jenis_kelamin = :f_jk";
        $params[':f_jk'] = $f['jk'];
    }

    if ($f['q'] !== '') {
        $where[] = "($alias.nik LIKE :f_q1 OR $alias.nkk LIKE :f_q2 OR $alias.nama_lengkap LIKE :f_q3 OR $alias.alamat LIKE :f_q4 OR $alias.bapak LIKE :f_q5 OR $alias.ibu LIKE :f_q6)";
        $like = '%' . $f['q'] . '%';
        $params[':f_q1'] = $like;
        $params[':f_q2'] = $like;
        $params[':f_q3'] = $like;
        $params[':f_q4'] = $like;
        $params[':f_q5'] = $like;
        $params[':f_q6'] = $like;
    }

    $validDateExpr = "($alias.tanggal_lahir IS NOT NULL AND $alias.tanggal_lahir > '1900-01-01' AND $alias.tanggal_lahir <= :f_ref_valid)";

    if ($f['umur_min'] !== null || $f['umur_max'] !== null) {
        $where[] = $validDateExpr;
        $params[':f_ref_valid'] = $f['ref_date'];
        if ($f['umur_min'] !== null) {
            $where[] = "TIMESTAMPDIFF(YEAR, $alias.tanggal_lahir, :f_ref_age_min) >= :f_umur_min";
            $params[':f_ref_age_min'] = $f['ref_date'];
            $params[':f_umur_min'] = $f['umur_min'];
        }
        if ($f['umur_max'] !== null) {
            $where[] = "TIMESTAMPDIFF(YEAR, $alias.tanggal_lahir, :f_ref_age_max) <= :f_umur_max";
            $params[':f_ref_age_max'] = $f['ref_date'];
            $params[':f_umur_max'] = $f['umur_max'];
        }
    }

    if ($f['pekerjaan'] !== '' && ctype_digit($f['pekerjaan'])) {
        $where[] = "$alias.pekerjaan = :f_pekerjaan";
        $params[':f_pekerjaan'] = (int)$f['pekerjaan'];
    }

    if ($f['only_kk'] === '1') {
        $where[] = "$alias.hubungan_keluarga = 1";
    } elseif ($f['hubungan'] !== '' && ctype_digit($f['hubungan'])) {
        $where[] = "$alias.hubungan_keluarga = :f_hubungan";
        $params[':f_hubungan'] = (int)$f['hubungan'];
    }

    if ($f['dusun'] !== '' && ctype_digit($f['dusun'])) {
        $where[] = "$alias.dusun = :f_dusun";
        $params[':f_dusun'] = (int)$f['dusun'];
    }
    if ($f['rw'] !== '' && ctype_digit($f['rw'])) {
        $where[] = "$alias.rw = :f_rw";
        $params[':f_rw'] = (int)$f['rw'];
    }
    if ($f['rt'] !== '' && ctype_digit($f['rt'])) {
        $where[] = "$alias.rt = :f_rt";
        $params[':f_rt'] = (int)$f['rt'];
    }
    if ($f['agama'] !== '' && ctype_digit($f['agama'])) {
        $where[] = "$alias.agama = :f_agama";
        $params[':f_agama'] = (int)$f['agama'];
    }
    if ($f['pendidikan'] !== '' && ctype_digit($f['pendidikan'])) {
        $where[] = "$alias.pendidikan = :f_pendidikan";
        $params[':f_pendidikan'] = (int)$f['pendidikan'];
    }
    if ($f['status_kawin'] !== '' && ctype_digit($f['status_kawin'])) {
        $where[] = "$alias.status_kawin = :f_status_kawin";
        $params[':f_status_kawin'] = (int)$f['status_kawin'];
    }
    if ($f['status_tinggal'] !== '' && ctype_digit($f['status_tinggal'])) {
        $where[] = "$alias.status_tinggal = :f_status_tinggal";
        $params[':f_status_tinggal'] = (int)$f['status_tinggal'];
    }

    $sql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
    return ['sql' => $sql, 'params' => $params];
}

function buildOrderBy(array $f): string
{
    $dir = strtoupper($f['dir']) === 'DESC' ? 'DESC' : 'ASC';
    return match ($f['sort']) {
        'umur' => "CASE WHEN p.tanggal_lahir > '1900-01-01' THEN 0 ELSE 1 END ASC, p.tanggal_lahir " . ($dir === 'ASC' ? 'DESC' : 'ASC') . ", p.nama_lengkap ASC",
        'nik' => "p.nik $dir, p.nama_lengkap ASC",
        'nkk' => "p.nkk $dir, p.hubungan_keluarga ASC, p.nama_lengkap ASC",
        'pekerjaan' => "TRIM(COALESCE(pk.nama, '')) $dir, p.nama_lengkap ASC",
        'wilayah' => "p.dusun $dir, rw.nama_rw $dir, rt.nama_rt $dir, p.nama_lengkap ASC",
        'terdaftar' => "p.tanggal_terdaftar $dir, p.waktu_terdaftar $dir",
        default => "CASE WHEN TRIM(p.nama_lengkap) = '' THEN 1 ELSE 0 END ASC, p.nama_lengkap $dir, p.nik ASC",
    };
}

function describeActiveFilters(array $f): array
{
    $lookups = getLookups();
    $items = [];

    if ($f['keberadaan'] !== 'all') {
        $items[] = 'Status: ' . keberadaanLabel($f['keberadaan']);
    } else {
        $items[] = 'Status: Semua Keberadaan';
    }
    if ($f['q'] !== '') {
        $items[] = 'Cari: "' . $f['q'] . '"';
    }
    if ($f['jk'] !== '') {
        $items[] = 'JK: ' . jkLabel($f['jk']);
    }
    if ($f['umur_min'] !== null || $f['umur_max'] !== null) {
        $min = $f['umur_min'] !== null ? (string)$f['umur_min'] : '0';
        $max = $f['umur_max'] !== null ? (string)$f['umur_max'] : '150+';
        $items[] = "Umur: {$min}–{$max} thn (per " . formatTanggal($f['ref_date']) . ')';
    }
    if ($f['pekerjaan'] !== '' && ctype_digit($f['pekerjaan'])) {
        $map = mapLookupById($lookups['pekerjaan']);
        $items[] = 'Pekerjaan: ' . ($map[(int)$f['pekerjaan']] ?? $f['pekerjaan']);
    }
    if ($f['only_kk'] === '1') {
        $items[] = 'Hanya Kepala Keluarga';
    } elseif ($f['hubungan'] !== '' && ctype_digit($f['hubungan'])) {
        $map = mapLookupById($lookups['hubungan_keluarga']);
        $items[] = 'Hubungan: ' . ($map[(int)$f['hubungan']] ?? $f['hubungan']);
    }
    if ($f['dusun'] !== '' && ctype_digit($f['dusun'])) {
        $map = mapLookupById($lookups['dusun']);
        $items[] = 'Dusun: ' . ($map[(int)$f['dusun']] ?? $f['dusun']);
    }
    if ($f['rw'] !== '' && ctype_digit($f['rw'])) {
        $map = mapLookupById($lookups['rw']);
        $items[] = 'RW: ' . ($map[(int)$f['rw']] ?? $f['rw']);
    }
    if ($f['rt'] !== '' && ctype_digit($f['rt'])) {
        $map = mapLookupById($lookups['rt']);
        $items[] = 'RT: ' . ($map[(int)$f['rt']] ?? $f['rt']);
    }
    if ($f['agama'] !== '' && ctype_digit($f['agama'])) {
        $map = mapLookupById($lookups['agama']);
        $items[] = 'Agama: ' . ($map[(int)$f['agama']] ?? $f['agama']);
    }
    if ($f['pendidikan'] !== '' && ctype_digit($f['pendidikan'])) {
        $map = mapLookupById($lookups['pendidikan']);
        $items[] = 'Pendidikan: ' . ($map[(int)$f['pendidikan']] ?? $f['pendidikan']);
    }
    if ($f['status_kawin'] !== '' && ctype_digit($f['status_kawin'])) {
        $map = mapLookupById($lookups['status_kawin']);
        $items[] = 'Status Kawin: ' . ($map[(int)$f['status_kawin']] ?? $f['status_kawin']);
    }
    if ($f['status_tinggal'] !== '' && ctype_digit($f['status_tinggal'])) {
        $map = mapLookupById($lookups['status_tinggal']);
        $items[] = 'Status Tinggal: ' . ($map[(int)$f['status_tinggal']] ?? $f['status_tinggal']);
    }

    return $items;
}

function getSummaryStats(array $f): array
{
    $pdo = getDB();
    $w = buildFilterWhere($f, 'p');
    $sql = "
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN p.jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS laki_laki,
            SUM(CASE WHEN p.jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS perempuan,
            SUM(CASE WHEN p.jenis_kelamin NOT IN ('L','P') THEN 1 ELSE 0 END) AS jk_lain,
            SUM(CASE WHEN p.hubungan_keluarga = 1 THEN 1 ELSE 0 END) AS kk_total,
            SUM(CASE WHEN p.hubungan_keluarga = 1 AND p.jenis_kelamin = 'L' THEN 1 ELSE 0 END) AS kk_laki,
            SUM(CASE WHEN p.hubungan_keluarga = 1 AND p.jenis_kelamin = 'P' THEN 1 ELSE 0 END) AS kk_perempuan,
            SUM(CASE WHEN p.tanggal_lahir IS NULL OR p.tanggal_lahir <= '1900-01-01' OR p.tanggal_lahir > :s_ref_invalid THEN 1 ELSE 0 END) AS tgl_tidak_valid
        FROM oip_penduduk p
        {$w['sql']}
    ";
    $stmt = $pdo->prepare($sql);
    $params = $w['params'];
    $params[':s_ref_invalid'] = $f['ref_date'];
    $stmt->execute($params);
    $row = $stmt->fetch() ?: [];
    return [
        'total' => (int)($row['total'] ?? 0),
        'laki_laki' => (int)($row['laki_laki'] ?? 0),
        'perempuan' => (int)($row['perempuan'] ?? 0),
        'jk_lain' => (int)($row['jk_lain'] ?? 0),
        'kk_total' => (int)($row['kk_total'] ?? 0),
        'kk_laki' => (int)($row['kk_laki'] ?? 0),
        'kk_perempuan' => (int)($row['kk_perempuan'] ?? 0),
        'tgl_tidak_valid' => (int)($row['tgl_tidak_valid'] ?? 0),
    ];
}

function getFilteredPenduduk(array $f, ?int $limit = null, int $offset = 0): array
{
    $pdo = getDB();
    $w = buildFilterWhere($f, 'p');
    $order = buildOrderBy($f);

    $sql = "
        SELECT
            p.nik, p.nkk, p.nama_lengkap, p.tempat_lahir, p.tanggal_lahir,
            CASE
                WHEN p.tanggal_lahir IS NOT NULL AND p.tanggal_lahir > '1900-01-01' AND p.tanggal_lahir <= :sel_ref_date
                THEN TIMESTAMPDIFF(YEAR, p.tanggal_lahir, :sel_ref_date2)
                ELSE NULL
            END AS umur,
            p.jenis_kelamin, p.alamat, p.dusun, p.rw, p.rt,
            TRIM(COALESCE(d.nama_dusun, '-')) AS nama_dusun,
            TRIM(COALESCE(rw.nama_rw, '-')) AS nama_rw,
            TRIM(COALESCE(rt.nama_rt, '-')) AS nama_rt,
            p.agama, TRIM(COALESCE(ag.nama, '-')) AS nama_agama,
            p.pendidikan, TRIM(COALESCE(pd.nama, '-')) AS nama_pendidikan,
            p.pekerjaan, TRIM(COALESCE(pk.nama, '-')) AS nama_pekerjaan,
            p.status_kawin, TRIM(COALESCE(sk.nama, '-')) AS nama_status_kawin,
            p.status_tinggal, TRIM(COALESCE(st.nama, '-')) AS nama_status_tinggal,
            p.golongan_darah, TRIM(COALESCE(gd.nama, '-')) AS nama_golongan_darah,
            p.kewarganegaraan, TRIM(COALESCE(kw.nama, '-')) AS nama_kewarganegaraan,
            p.hubungan_keluarga, TRIM(COALESCE(hk.nama, '-')) AS nama_hubungan,
            p.bapak, p.ibu, p.no_telpon, p.keberadaan, p.tanggal_terdaftar, p.waktu_terdaftar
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
        {$w['sql']}
        ORDER BY $order
    ";

    if ($limit !== null) {
        $sql .= ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);
    }

    $params = $w['params'];
    $params[':sel_ref_date'] = $f['ref_date'];
    $params[':sel_ref_date2'] = $f['ref_date'];

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function queryString(array $base, array $overrides = []): string
{
    $merged = array_merge($base, $overrides);
    $filtered = [];
    foreach ($merged as $k => $v) {
        if ($v === '' || $v === null) {
            continue;
        }
        $filtered[$k] = $v;
    }
    return http_build_query($filtered);
}
