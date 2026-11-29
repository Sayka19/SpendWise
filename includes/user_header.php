<?php
require_once __DIR__ . '/auth_check.php';
require_user();

$current_page = basename($_SERVER['SCRIPT_NAME']);
$page_title   = $page_title ?? 'SpendWise';

// Unread notification count for the bell
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$_SESSION['user_id']]);
$unread = (int)$stmt->fetchColumn();

$menu = [
    ['dashboard.php', 'bi-speedometer2', 'Dashboard'],
    ['income.php',    'bi-cash-coin',    'Income'],
    ['expenses.php',  'bi-receipt',      'Expenses'],
    ['budgets.php',   'bi-pie-chart',    'Budgets'],
    ['goals.php',     'bi-bullseye',     'Savings Goals'],
    ['categories.php','bi-tags',         'My Categories'],
    ['reports.php',   'bi-file-earmark-bar-graph', 'Reports'],
    ['insights.php',  'bi-stars',        'AI Insights'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($page_title) ?> | SpendWise</title>
  <link rel="icon" href="<?= BASE_URL ?>/assets/img/favicon.svg" type="image/svg+xml">
  <link href="<?= BASE_URL ?>/assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
  <link href="<?= BASE_URL ?>/assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
  <link href="<?= BASE_URL ?>/assets/vendor/poppins/poppins.css" rel="stylesheet">
  <link href="<?= BASE_URL ?>/assets/vendor/noto-sans-bengali/noto-sans-bengali.css" rel="stylesheet">
  <link href="<?= asset_url('css/user.css') ?>" rel="stylesheet">
  <link href="<?= asset_url('css/theme.css') ?>" rel="stylesheet">
</head>
<body class="user-site">

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<aside class="sidebar" id="sidebar">
  <a class="brand" href="<?= BASE_URL ?>/user/dashboard.php"><i class="bi bi-wallet2 me-2"></i>SpendWise</a>

  <div class="menu-label">Menu</div>
  <nav class="nav flex-column">
    <?php foreach ($menu as $item): ?>
      <a class="nav-link <?= $current_page === $item[0] ? 'active' : '' ?>"
         href="<?= BASE_URL ?>/user/<?= $item[0] ?>">
        <i class="bi <?= $item[1] ?>"></i><?= $item[2] ?>
      </a>
    <?php endforeach; ?>
  </nav>

  <div class="menu-label">Account</div>
  <nav class="nav flex-column">
    <a class="nav-link <?= $current_page === 'profile.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>/user/profile.php">
      <i class="bi bi-person-circle"></i>My Profile
    </a>
    <?= logout_form('nav-link w-100 border-0 bg-transparent text-start', '<i class="bi bi-box-arrow-right"></i>Logout') ?>
  </nav>
</aside>

<div class="main-content">
  <header class="topbar d-flex align-items-center justify-content-between">
    <div class="d-flex align-items-center">
      <button class="btn btn-light d-lg-none me-2" id="sidebarToggle" type="button" aria-label="Open menu">
        <i class="bi bi-list fs-5"></i>
      </button>
      <h5 class="mb-0"><?= e($page_title) ?></h5>
    </div>

    <div class="d-flex align-items-center gap-3">
      <a href="<?= BASE_URL ?>/user/notifications.php" class="text-dark position-relative" title="Notifications">
        <i class="bi bi-bell fs-5"></i>
        <?php if ($unread > 0): ?>
          <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
            <?= $unread > 9 ? '9+' : $unread ?>
          </span>
        <?php endif; ?>
      </a>

      <div class="dropdown">
        <a class="text-dark text-decoration-none dropdown-toggle" href="#" data-bs-toggle="dropdown">
          <i class="bi bi-person-circle me-1"></i><?= e($_SESSION['name']) ?>
        </a>
        <ul class="dropdown-menu dropdown-menu-end">
          <li><a class="dropdown-item" href="<?= BASE_URL ?>/user/profile.php">My Profile</a></li>
          <li><hr class="dropdown-divider"></li>
          <li><?= logout_form('dropdown-item', 'Logout') ?></li>
        </ul>
      </div>
    </div>
  </header>

  <main class="page-body">
    <?php show_flash(); ?>