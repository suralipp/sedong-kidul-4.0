<?php
declare(strict_types=1);

$desa = getDesaInfo();
$activeNav = $activeNav ?? 'dashboard';
$pageTitle = $pageTitle ?? APP_TITLE;
$flash = getFlash();

$navItems = [
    ['id' => 'dashboard', 'href' => 'index.php', 'label' => 'Dashboard', 'icon' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>'],
    ['id' => 'data', 'href' => 'data.php', 'label' => 'Sortir & Data', 'icon' => '<path d="M3 6h18M6 12h12M10 18h4"/>'],
    ['id' => 'rekap_umur', 'href' => 'rekap.php?tab=umur', 'label' => 'Custom Umur (L/P)', 'icon' => '<path d="M4 20V10m6 10V4m6 16v-7m4 7H2"/>'],
    ['id' => 'rekap_pekerjaan', 'href' => 'rekap.php?tab=pekerjaan', 'label' => 'Rekap Pekerjaan', 'icon' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>'],
    ['id' => 'rekap_kk', 'href' => 'rekap.php?tab=kk', 'label' => 'Kepala Keluarga', 'icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>'],
    ['id' => 'input', 'href' => 'input.php', 'label' => 'Input Data Baru', 'icon' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>'],
    ['id' => 'duplikat', 'href' => 'duplikat.php', 'label' => 'Cek Data Duplikat', 'icon' => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M4 16V6a2 2 0 0 1 2-2h10"/>'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($pageTitle) ?> — Desa <?= h($desa['nama_desa']) ?></title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <div class="brand-mark">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6"/></svg>
      </div>
      <div>
        <div class="brand-title">SIDESU</div>
        <div class="brand-sub">Desa <?= h($desa['nama_desa']) ?></div>
      </div>
    </div>

    <nav class="nav">
      <div class="nav-label">Menu Utama</div>
      <?php foreach ($navItems as $item): ?>
        <a href="<?= h($item['href']) ?>" class="nav-link <?= $activeNav === $item['id'] ? 'active' : '' ?>">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $item['icon'] ?></svg>
          <span><?= h($item['label']) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
      <div class="db-pill">
        <span class="dot"></span>
        <span>DB: <strong><?= h(DB_NAME) ?></strong></span>
      </div>
      <div class="sidebar-meta">
        Kec. <?= h($desa['kecamatan']) ?>, <?= h($desa['kabupaten']) ?><br>
        <?= h($desa['propinsi']) ?>
      </div>
    </div>
  </aside>

  <div class="sidebar-overlay" id="sidebarOverlay"></div>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button type="button" class="icon-btn mobile-only" id="menuToggle" aria-label="Buka menu">
          <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <div>
          <h1 class="page-heading"><?= h($pageTitle) ?></h1>
          <div class="page-subheading">Pemerintah Desa <?= h($desa['nama_desa']) ?> &bull; Kec. <?= h($desa['kecamatan']) ?>, <?= h($desa['kabupaten']) ?></div>
        </div>
      </div>
      <div class="topbar-actions">
        <span class="admin-label">Admin: <?= h((string)($_SESSION['admin_username'] ?? '')) ?></span>
        <form method="post" action="logout.php">
          <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
          <button type="submit" class="btn btn-outline btn-sm">Keluar</button>
        </form>
        <a href="input.php" class="btn btn-primary btn-sm">
          <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 5v14M5 12h14"/></svg>
          <span>Input Penduduk</span>
        </a>
      </div>
    </header>

    <main class="content">
      <?php if ($flash): ?>
        <div class="alert alert-<?= h($flash['type']) ?>" role="alert">
          <span><?= h($flash['message']) ?></span>
          <button type="button" class="alert-close" onclick="this.parentElement.remove()">&times;</button>
        </div>
      <?php endif; ?>
