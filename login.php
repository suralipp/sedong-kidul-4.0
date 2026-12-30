<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

$pdo = getDB();
$pdo->exec("
    CREATE TABLE IF NOT EXISTS app_users (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        role VARCHAR(20) NOT NULL DEFAULT 'admin',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$adminExists = (bool)$pdo->query("SELECT 1 FROM app_users WHERE role = 'admin' LIMIT 1")->fetchColumn();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf((string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } elseif (!$adminExists) {
        $password = (string)($_POST['password'] ?? '');
        $passwordConfirm = (string)($_POST['password_confirm'] ?? '');
        if (strlen($password) < 12) {
            $error = 'Kata sandi admin harus terdiri dari minimal 12 karakter.';
        } elseif ($password !== $passwordConfirm) {
            $error = 'Konfirmasi kata sandi tidak cocok.';
        } else {
            $stmt = $pdo->prepare("INSERT INTO app_users (username, password_hash, role) VALUES ('admin', :password_hash, 'admin')");
            $stmt->execute([':password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['admin_user_id'] = (int)$pdo->lastInsertId();
            $_SESSION['admin_username'] = 'admin';
            header('Location: index.php');
            exit;
        }
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $stmt = $pdo->prepare("SELECT id, username, password_hash FROM app_users WHERE username = :username AND role = 'admin' LIMIT 1");
        $stmt->execute([':username' => $username]);
        $admin = $stmt->fetch();
        if (!$admin || !password_verify($password, $admin['password_hash'])) {
            $error = 'Nama pengguna atau kata sandi salah.';
        } else {
            session_regenerate_id(true);
            $_SESSION['admin_user_id'] = (int)$admin['id'];
            $_SESSION['admin_username'] = (string)$admin['username'];
            header('Location: index.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $adminExists ? 'Login Admin' : 'Buat Admin' ?> — <?= h(APP_TITLE) ?></title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-page">
  <main class="auth-panel">
    <div class="auth-brand">SIDESU</div>
    <h1><?= $adminExists ? 'Login Admin' : 'Buat Admin Pertama' ?></h1>
    <p class="auth-description">
      <?= $adminExists
          ? 'Masuk untuk mengakses data kependudukan.'
          : 'Tentukan kata sandi untuk akun admin. Setup ini hanya tersedia sebelum admin pertama dibuat.' ?>
    </p>
    <?php if ($error !== ''): ?>
      <div class="alert alert-danger" role="alert"><?= h($error) ?></div>
    <?php endif; ?>
    <form method="post" action="login.php">
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <?php if ($adminExists): ?>
        <div class="form-group">
          <label class="form-label" for="username">Nama pengguna</label>
          <input class="form-control" id="username" name="username" autocomplete="username" required autofocus>
        </div>
      <?php else: ?>
        <div class="form-group">
          <label class="form-label" for="username">Nama pengguna</label>
          <input class="form-control" id="username" value="admin" disabled>
          <input type="hidden" name="username" value="admin">
        </div>
      <?php endif; ?>
      <div class="form-group">
        <label class="form-label" for="password">Kata sandi<?= $adminExists ? '' : ' (minimal 12 karakter)' ?></label>
        <input class="form-control" id="password" type="password" name="password" autocomplete="<?= $adminExists ? 'current-password' : 'new-password' ?>" required>
      </div>
      <?php if (!$adminExists): ?>
        <div class="form-group">
          <label class="form-label" for="password_confirm">Ulangi kata sandi</label>
          <input class="form-control" id="password_confirm" type="password" name="password_confirm" autocomplete="new-password" required>
        </div>
      <?php endif; ?>
      <button class="btn btn-primary auth-submit" type="submit"><?= $adminExists ? 'Masuk' : 'Buat Akun Admin' ?></button>
    </form>
  </main>
</body>
</html>
