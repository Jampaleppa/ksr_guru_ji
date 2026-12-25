<?php
// marketplace/header.php
// Shared page shell header. Each page sets $pageTitle then requires this,
// outputs body content, then requires footer.php.
declare(strict_types=1);

require_once __DIR__ . '/init.php';

$pageTitle = $pageTitle ?? 'KSR GURU JI';
$active = basename($_SERVER['SCRIPT_NAME'] ?? '');
$user = getCurrentUser();
$cartCount = 0;
if ($user) {
    $db = marketplace_conn();
    $stmt = $db->prepare("SELECT SUM(quantity) FROM cart_items ci JOIN carts c ON ci.cart_id = c.id WHERE c.user_id = ?");
    $stmt->execute([$user['id']]);
    $cartCount = (int)($stmt->fetchColumn() ?: 0);
}
?>
<!DOCTYPE html>
<html lang="en-IN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($pageTitle) ?> | KSR GURU JI Marketplace</title>
<meta name="description" content="KSR GURU JI marketplace — groceries, dairy, staples and daily essentials from Gajendragad, Karnataka.">
<link rel="stylesheet" href="<?= MKT_BASE_URL ?>/assets/css/style.css">
<link rel="icon" href="<?= MKT_BASE_URL ?>/assets/images/logo-ksr-guru-ji.jpeg">
<meta name="theme-color" content="#1b7a3c">
</head>
<body class="page-<?= basename($_SERVER['SCRIPT_NAME'] ?? '', '.php') ?>">

<!-- Header -->
<header class="header">
  <div class="header-inner">
    <a href="<?= MKT_BASE_URL ?>/index.php" class="brand">
      <img src="<?= MKT_LOGO_PATH ?>" alt="KSR GURU JI logo" class="brand-img">
      <div>
        <div><?= MKT_BRAND_NAME ?></div>
        <div class="brand-tag"><?= htmlspecialchars(MKT_BRAND_TAGLINE) ?></div>
      </div>
    </a>

    <div class="search-wrap">
      <span class="search-icon">&#128269;</span>
      <input type="search" placeholder="Search products, brands, categories…" id="siteSearch">
    </div>

    <div class="header-actions">
      <a href="<?= MKT_BASE_URL ?>/cart.php" class="icon-btn" title="Cart">
        &#128722;
        <?php if ($cartCount > 0): ?>
          <span class="cart-badge"><?= $cartCount ?></span>
        <?php endif; ?>
      </a>
      <?php if ($user): ?>
        <a href="<?= MKT_BASE_URL ?>/account.php" class="icon-btn" title="My Account">&#128100;</a>
        <a href="<?= MKT_BASE_URL ?>/auth/logout.php" class="icon-btn" title="Sign out">&#128273;</a>
      <?php else: ?>
        <a href="<?= MKT_BASE_URL ?>/auth/login.php" class="icon-btn" title="Sign in">&#128274;</a>
      <?php endif; ?>
    </div>

    <button class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Open menu">&#9776;</button>
  </div>
</header>

<!-- Navigation -->
<nav class="nav">
  <div class="nav-list">
    <a href="<?= MKT_BASE_URL ?>/index.php" class="nav-item<?= $active === 'index.php' ? ' active' : '' ?>">Home</a>
    <a href="<?= MKT_BASE_URL ?>/pricing.php" class="nav-item<?= $active === 'pricing.php' ? ' active' : '' ?>">Pricing</a>
    <a href="<?= MKT_BASE_URL ?>/shops.php" class="nav-item<?= $active === 'shops.php' ? ' active' : '' ?>">Shops</a>
    <a href="<?= MKT_BASE_URL ?>/compare.php" class="nav-item<?= $active === 'compare.php' ? ' active' : '' ?>">Compare</a>
    <a href="<?= MKT_BASE_URL ?>/b2b.php" class="nav-item<?= $active === 'b2b.php' ? ' active' : '' ?>">B2B Wholesale</a>
    <?php if ($user): ?>
      <a href="<?= MKT_BASE_URL ?>/seller/dashboard.php" class="nav-item<?= strpos($active, 'seller/') === 0 ? ' active' : '' ?>">Seller Dashboard</a>
      <a href="<?= MKT_BASE_URL ?>/admin/dashboard.php" class="nav-item<?= strpos($active, 'admin/') === 0 ? ' active' : '' ?>">Admin Dashboard</a>
    <?php endif; ?>
    <a href="<?= MKT_BASE_URL ?>/contact.php" class="nav-item<?= $active === 'contact.php' ? ' active' : '' ?>">Contact</a>
  </div>
</nav>

<main class="main">
  <?php if (!empty($flash)): ?>
    <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>"><?= htmlspecialchars($flash['message']) ?></div>
  <?php endif; ?>
