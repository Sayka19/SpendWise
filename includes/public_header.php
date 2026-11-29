<?php
require_once __DIR__ . '/auth_check.php';

$current_page = basename($_SERVER['SCRIPT_NAME']);
$page_title   = $page_title ?? 'SpendWise';
$logged_in    = isset($_SESSION['user_id']);
$reg_open     = registration_open($pdo);
$is_admin     = $logged_in && ($_SESSION['role'] ?? '') === 'admin';
$dash_url     = BASE_URL . ($is_admin ? '/admin/dashboard.php' : '/user/dashboard.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="SpendWise is an AI-powered personal finance manager. Track income and expenses, set budgets and savings goals in BDT.">
  <title><?= e($page_title) ?></title>
  <link rel="icon" href="<?= BASE_URL ?>/assets/img/favicon.svg" type="image/svg+xml">
  <link href="<?= BASE_URL ?>/assets/vendor/poppins/poppins.css" rel="stylesheet">
  <link href="<?= BASE_URL ?>/assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
  <link href="<?= BASE_URL ?>/assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= asset_url('css/style.css') ?>" rel="stylesheet">
  <link href="<?= BASE_URL ?>/assets/vendor/noto-sans-bengali/noto-sans-bengali.css" rel="stylesheet">
  <link href="<?= asset_url('css/theme.css') ?>" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100 public-site">

<nav class="navbar navbar-expand-lg navbar-dark public-nav sticky-top">
  <div class="container">
    <a class="navbar-brand brand-link" href="<?= BASE_URL ?>/index.php">
      <span class="brand-logo"><i class="bi bi-wallet2"></i></span>
      <span class="brand-text">Spend<span class="brand-accent">Wise</span></span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#publicNav" aria-label="Toggle menu">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="publicNav">
      <ul class="navbar-nav me-auto ms-lg-4">
        <li class="nav-item"><a class="nav-link <?= $current_page === 'index.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>/index.php">Home</a></li>
        <li class="nav-item"><a class="nav-link <?= $current_page === 'features.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>/features.php">Features</a></li>
        <li class="nav-item"><a class="nav-link <?= $current_page === 'about.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>/about.php">About</a></li>
      </ul>
      <div class="d-flex gap-2 mt-3 mt-lg-0">
        <?php if ($logged_in): ?>
          <a href="<?= $dash_url ?>" class="btn btn-accent btn-sm px-3">Go to Dashboard</a>
          <?= logout_form('btn btn-outline-light btn-sm px-3', 'Logout') ?>
        <?php else: ?>
          <a href="<?= BASE_URL ?>/auth/login.php" class="btn btn-outline-light btn-sm px-3">Login</a>
          <?php if ($reg_open): ?><a href="<?= BASE_URL ?>/auth/register.php" class="btn btn-accent btn-sm px-3">Register</a><?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>

<main class="flex-grow-1">