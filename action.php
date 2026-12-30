<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: data.php');
    exit;
}

if (!verifyCsrf((string)($_POST['csrf_token'] ?? ''))) {
    setFlash('danger', 'Token keamanan tidak valid. Silakan coba lagi.');
    header('Location: data.php');
    exit;
}

$action = (string)($_POST['action'] ?? '');
$return = (string)($_POST['return'] ?? 'data.php');
// Prevent open redirects
if (str_contains($return, '://') || str_starts_with($return, '//')) {
    $return = 'data.php';
}

$pdo = getDB();

if ($action === 'delete_one') {
    $nik = (string)($_POST['nik'] ?? '');
    $rt = (int)($_POST['rt'] ?? 0);
    $stmt = $pdo->prepare('DELETE FROM oip_penduduk WHERE nik = :nik AND rt = :rt LIMIT 1');
    $stmt->execute([':nik' => $nik, ':rt' => $rt]);
    if ($stmt->rowCount() > 0) {
        setFlash('success', 'Data penduduk berhasil dihapus.');
    } else {
        setFlash('warning', 'Data tidak ditemukan atau sudah terhapus.');
    }
    header('Location: ' . $return);
    exit;
}

if ($action === 'delete_bulk') {
    $keys = $_POST['keys'] ?? [];
    if (!is_array($keys) || empty($keys)) {
        setFlash('warning', 'Tidak ada baris yang dipilih untuk dihapus.');
        header('Location: duplikat.php');
        exit;
    }

    $deleted = 0;
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('DELETE FROM oip_penduduk WHERE nik = :nik AND rt = :rt LIMIT 1');
        foreach ($keys as $rawKey) {
            $decoded = json_decode((string)$rawKey, true);
            if (!is_array($decoded) || !array_key_exists('nik', $decoded) || !array_key_exists('rt', $decoded)) {
                continue;
            }
            $stmt->execute([':nik' => (string)$decoded['nik'], ':rt' => (int)$decoded['rt']]);
            $deleted += $stmt->rowCount();
        }
        $pdo->commit();
        setFlash('success', "Berhasil menghapus {$deleted} data penduduk yang dipilih.");
    } catch (Throwable $e) {
        $pdo->rollBack();
        setFlash('danger', 'Gagal menghapus data: ' . $e->getMessage());
    }
    header('Location: duplikat.php');
    exit;
}

header('Location: data.php');
exit;
