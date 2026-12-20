<?php
require_once __DIR__ . '/../config.php';
$page_title = $page_title ?? 'SOMALI NATIONAL BLOOD';
$lang = lang();
$user = me($pdo);
$pendingQuestionsCount = 0;
if ($user && is_admin_or_owner()) {
    try {
        $pendingQuestionsCount = (int)$pdo->query("SELECT COUNT(*) FROM user_questions WHERE status='pending'")->fetchColumn();
    } catch (PDOException $e) {
        $pendingQuestionsCount = 0;
    }
}
$scriptBase = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
$privateScripts = ['dashboard.php', 'admin_users.php', 'profile.php', 'login.php', 'forgot_password.php', 'reset_password.php', 'create_request.php'];
$isPrivatePage = in_array($scriptBase, $privateScripts, true);
$baseUrl = function_exists('app_base_url') ? app_base_url() : '';
$canonicalPath = ($scriptBase === 'index.php') ? '/' : '/' . $scriptBase;
$canonicalUrl = $baseUrl !== '' ? ($baseUrl . $canonicalPath) : '';
$metaDesc = $page_description ?? t(
    'Somali National Blood Donation System connecting volunteer blood donors, patients, and hospital blood banks across Somalia.',
    'Nidaamka Deeqda Dhiigga Qaranka Soomaaliyeed oo isku xira dhiig-bixiyeyaasha, bukaannada, iyo bangiyada dhiigga isbitaalada.'
);
?>
<!doctype html>
<html lang="<?= h($lang) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= h($page_title) ?> · SOMALI NATIONAL BLOOD</title>
  <meta name="description" content="<?= h($metaDesc) ?>">
  <meta name="robots" content="<?= $isPrivatePage ? 'noindex, nofollow' : 'index, follow' ?>">
  <?php if (!$isPrivatePage && $canonicalUrl !== ''): ?>
    <link rel="canonical" href="<?= h($canonicalUrl) ?>">
    <meta property="og:url" content="<?= h($canonicalUrl) ?>">
  <?php endif; ?>
  <?php if (!$isPrivatePage): ?>
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= h($page_title) ?> · Somali National Blood Donation System">
    <meta property="og:description" content="<?= h($metaDesc) ?>">
    <meta property="og:image" content="<?= h(($baseUrl !== '' ? $baseUrl . '/' : '') . 'assets/logo.png') ?>">
    <meta name="twitter:card" content="summary_large_image">
  <?php endif; ?>
  <link rel="icon" type="image/png" href="assets/logo.png">
  <link rel="shortcut icon" type="image/png" href="assets/logo.png">
  <link rel="apple-touch-icon" href="assets/logo.png">
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="topbar">
  <a class="brand" href="index.php">
    <img class="brand-logo" src="assets/logo.png" alt="SOMALI NATIONAL BLOOD Logo">
    <span>SOMALI NATIONAL<span class="red"> BLOOD</span>
      <small><?= h(t('DONATION & CONNECTION SYSTEM', 'NIDAAMKA DEEQDA & ISKU-XIRKA DHIIGGA')) ?></small>
    </span>
  </a>
  <button class="nav-toggle" type="button" aria-label="Menu" onclick="document.querySelector('.navlinks').classList.toggle('open')">☰</button>
  <nav class="navlinks">
    <a href="index.php"><?= h(t('Home', 'Hoyga')) ?></a>
    <a href="find_donors.php"><?= h(t('Find donors', 'Raadi dhiig-bixiye')) ?></a>
    <a href="hospital_blood.php"><?= h(t('Hospital blood banks', 'Bangiyada dhiigga')) ?></a>
    <a href="questions.php">
      <?= h(t('Questions & Q&A', 'Su\'aalo & Jawaabo')) ?>
      <?php if ($pendingQuestionsCount > 0): ?>
        <span class="badge"><?= $pendingQuestionsCount ?></span>
      <?php endif; ?>
    </a>
    <?php if (!$user): ?>
      <a href="hospital_register.php"><?= h(t('Register Hospital', 'Diiwaangeli Isbitaal')) ?></a>
      <a href="register.php"><?= h(t('Register', 'Isdiiwaangeli')) ?></a>
      <a class="nav-cta" href="login.php"><?= h(t('Sign in', 'Gal')) ?></a>
    <?php else: ?>
      <a href="dashboard.php"><?= h(t('Dashboard', 'Boggaaga')) ?></a>
      <?php if (is_admin_or_owner()): ?>
        <a href="admin_users.php"><?= h(t('People & Register', 'Dadka & Diiwaangelin')) ?></a>
      <?php else: ?>
        <a href="profile.php"><?= h(t('Profile', 'Xogtaada')) ?></a>
      <?php endif; ?>
      <span class="muted"><?= h($user['full_name']) ?></span>
      <a href="logout.php"><?= h(t('Log out', 'Ka bax')) ?></a>
    <?php endif; ?>
    <form action="language.php" method="post" style="margin:0">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
      <button class="lang-btn" name="lang" value="<?= $lang === 'en' ? 'so' : 'en' ?>" title="<?= h(t('Switch to Somali', 'U beddel Ingiriisi')) ?>">
        <?= $lang === 'en' ? 'SO' : 'EN' ?>
      </button>
    </form>
  </nav>
</header>
<main class="main">
  <?php if ($m = flash('success')): ?>
    <div class="alert success"><?= h($m) ?></div>
  <?php endif; ?>
  <?php if ($m = flash('error')): ?>
    <div class="alert"><?= h($m) ?></div>
  <?php endif; ?>
