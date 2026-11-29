<?php
$nav = [
    'dashboard.php'    => ['Overview',      'bi-speedometer2'],
    'users.php'        => ['Users',         'bi-people'],
    'categories.php'   => ['Categories',    'bi-tags'],
    'analytics.php'    => ['Analytics',     'bi-graph-up'],
    'ml_monitoring.php'=> ['ML monitoring', 'bi-cpu'],
    'report.php'       => ['Usage report',  'bi-file-earmark-bar-graph'],
    'logs.php'         => ['Activity logs', 'bi-clock-history'],
    'settings.php'     => ['Settings',      'bi-gear'],
    'profile.php'      => ['Profile',       'bi-person-circle'],
];
$current = basename($_SERVER['SCRIPT_NAME']);
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?> | SpendWise Admin</title>
<link rel="icon" href="../assets/img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="../assets/vendor/poppins/poppins.css">
<link rel="stylesheet" href="../assets/vendor/noto-sans-bengali/noto-sans-bengali.css">
<link rel="stylesheet" href="../assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
<link rel="stylesheet" href="<?= e(asset_url('css/admin.css')) ?>">
</head><body>
<aside>
  <a class="brand" href="../index.php">
    <span class="brand-logo"><i class="bi bi-wallet2"></i></span>
    <span class="brand-name">Spend<span>Wise</span></span>
    <small>ADMIN</small>
  </a>
  <nav aria-label="Administration">
    <?php foreach ($nav as $url => [$label, $icon]): ?>
      <a class="<?= $current === $url ? 'active' : '' ?>" href="<?= e($url) ?>"<?= $current === $url ? ' aria-current="page"' : '' ?>><i class="bi <?= e($icon) ?>"></i><?= e($label) ?></a>
    <?php endforeach; ?>
    <?= logout_form('admin-logout', '<i class="bi bi-box-arrow-right"></i>Logout') ?>
  </nav>
</aside>
<main>
  <header>
    <div><small>ADMINISTRATION / <?= e($title) ?></small><h1><?= e($title) ?></h1></div>
    <span class="who"><i class="bi bi-person-circle"></i> <?= e($_SESSION['name']) ?></span>
  </header>
  <?php show_flash(); ?>
