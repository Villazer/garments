<?php
/**
 * Public site header. Set these BEFORE including it:
 *   $page_title  (string)  page name, shown in the browser tab
 *   $active_nav  (string)  key from public_nav_items(), e.g. 'catalog'
 * Optional: $body_class, $meta_description, $page_css (array of asset paths).
 */
require_once __DIR__ . '/reserve_lib.php';   // for res_count(): pieces in the basket

$page_title       = $page_title ?? '';
$active_nav       = $active_nav ?? ($nav_active ?? '');   // catalog pages set $nav_active
$body_class       = $body_class ?? '';
$meta_description = $meta_description ?? 'Check uniform and toga stock and prices, then reserve in advance.';
$page_css         = $page_css ?? [];
$full_title       = ($page_title !== '' ? $page_title . ' | ' : '') . config('app_name', 'Garment Shop');
$basket_count     = res_count();
$basket_here      = in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['reserve.php', 'checkout.php'], true);
$basket_label     = 'Basket, ' . $basket_count . ($basket_count === 1 ? ' item' : ' items');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($full_title) ?></title>
    <meta name="description" content="<?= e($meta_description) ?>">
    <script>document.documentElement.className += ' js';</script>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/basket.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/print.css')) ?>" media="print">
    <?php foreach ($page_css as $css): ?>
    <link rel="stylesheet" href="<?= e(asset($css)) ?>">
    <?php endforeach; ?>
</head>
<body class="<?= e($body_class) ?>">
<a class="skip-link" href="#main">Skip to content</a>

<header class="site-header">
    <div class="container site-header__bar">
        <a class="logo" href="<?= e(url('')) ?>">
            <span class="logo__mark" aria-hidden="true">WG</span>
            <span class="logo__text">
                <span class="logo__name"><?= e(config('app_name')) ?></span>
                <span class="logo__sub"><?= e(config('shop.school', '')) ?></span>
            </span>
        </a>
        <a class="basket-link<?= $basket_here ? ' is-active' : '' ?>" href="<?= e(url('reserve.php')) ?>"
           aria-label="<?= e($basket_label) ?>" title="<?= e($basket_label) ?>"<?= $basket_here ? ' aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true" focusable="false">
                <path d="M3 9h18l-2 11H5L3 9zm4 0 4-6m6 6-4-6M9 13v3m6-3v3" fill="none" stroke="currentColor"
                      stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <?php if ($basket_count > 0): ?>
            <span class="basket-link__count" aria-hidden="true"><?= $basket_count > 99 ? '99+' : (int) $basket_count ?></span>
            <?php endif; ?>
        </a>
        <button type="button" class="nav-toggle" aria-expanded="false" aria-controls="site-nav">
            <span class="nav-toggle__label">Menu</span>
        </button>
        <nav class="site-nav" id="site-nav" aria-label="Main">
            <ul class="site-nav__list">
                <?php foreach (public_nav_items() as $key => [$label, $path]): ?>
                <li><a href="<?= e(url($path)) ?>"<?= $key === $active_nav && !$basket_here ? ' class="is-active" aria-current="page"' : '' ?>><?= e($label) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </nav>
    </div>
</header>

<main id="main" class="site-main">
<?php if (!empty($_SESSION['flash'])): ?>
    <div class="container flash-area"><?php flash_show(); ?></div>
<?php endif; ?>
