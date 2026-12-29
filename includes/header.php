<?php
/**
 * Top of every page. A public page sets $publicPage = true and may set
 * $metaDescription, $canonical (path) and $jsonLd (array). Other pages stay
 * out of search engines.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';
$base = appBaseUrl();
$signedIn = !empty($_SESSION['user_id']);
$siteLogo = setting('site_logo');
$siteFavicon = setting('site_favicon');
$pageTitle = isset($pageTitle) ? t($pageTitle) : appName();
$fullTitle = str_contains($pageTitle, appName()) ? $pageTitle : $pageTitle . ' | ' . appName();
$public = !empty($publicPage);
$organizationName = $signedIn && !$public && !isAdmin() ? currentOrganizationName() : '';
?><!DOCTYPE html>
<html lang="<?= lang() ?>"<?= isDark() ? ' class="dark"' : '' ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($fullTitle) ?></title>
    <?php if ($public): ?>
        <?php $pageUrl = siteUrl($canonical ?? '/'); ?>
        <meta name="description" content="<?= htmlspecialchars($metaDescription ?? '') ?>">
        <link rel="canonical" href="<?= htmlspecialchars($pageUrl . (lang() === 'en' ? '?lang=en' : '')) ?>">
        <link rel="alternate" hreflang="bn" href="<?= htmlspecialchars($pageUrl) ?>">
        <link rel="alternate" hreflang="en" href="<?= htmlspecialchars($pageUrl) ?>?lang=en">
        <link rel="alternate" hreflang="x-default" href="<?= htmlspecialchars($pageUrl) ?>">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="<?= htmlspecialchars(appName()) ?>">
        <meta property="og:title" content="<?= htmlspecialchars($fullTitle) ?>">
        <meta property="og:description" content="<?= htmlspecialchars($metaDescription ?? '') ?>">
        <meta property="og:url" content="<?= htmlspecialchars($pageUrl) ?>">
        <meta property="og:locale" content="<?= tr('bn_BD', 'en_US') ?>">
        <meta property="og:image" content="<?= htmlspecialchars(siteUrl('/assets/img/og.png')) ?>">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta name="twitter:card" content="summary_large_image">
        <?php if (!empty($jsonLd)): ?>
            <script type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
        <?php endif; ?>
    <?php else: ?>
        <meta name="robots" content="noindex, nofollow">
    <?php endif; ?>
    <meta name="theme-color" content="<?= isDark() ? '#0b1713' : '#064e3b' ?>">
    <link rel="icon" href="<?= $siteFavicon !== '' ? $base . '/' . htmlspecialchars($siteFavicon) : asset('assets/img/logo.svg') ?>">
    <link rel="apple-touch-icon" href="<?= asset('assets/img/icon-192.png') ?>">
    <link rel="manifest" href="<?= $base ?>/manifest.json" crossorigin="use-credentials">
    <?php if (lang() === 'bn'): ?>
        <link rel="preload" href="<?= $base ?>/assets/fonts/hind-siliguri-bengali-400-normal.woff2" as="font" type="font/woff2" crossorigin>
    <?php endif; ?>
    <link rel="stylesheet" href="<?= asset('assets/css/app.css') ?>">
</head>
<body class="min-h-screen bg-emerald-50/40 text-slate-800 antialiased <?= $signedIn && !$public ? 'has-bottom-nav' : '' ?>">
    <a href="#content" class="skip-link"><?= t('Skip to content') ?></a>
    <div class="flex min-h-screen flex-col">
        <header class="no-print sticky top-0 z-30 border-b border-emerald-100 bg-white">
            <div class="flex h-16 items-center gap-2 px-4 sm:gap-3 sm:px-6 lg:px-8 <?= $public ? 'mx-auto max-w-6xl' : '' ?>">
                <?php if ($signedIn && !$public): ?>
                    <button id="sidebar-toggle" type="button" class="hidden h-11 w-11 shrink-0 items-center justify-center rounded-lg text-slate-700 transition hover:bg-emerald-50 lg:inline-flex" aria-label="<?= t('Toggle sidebar') ?>" aria-controls="app-sidebar">
                        <i data-lucide="panel-left" class="h-5 w-5"></i>
                    </button>
                <?php endif; ?>
                <a href="<?= $base ?>/<?= $signedIn && !$public ? 'modules/dashboard/index.php' : '' ?>" class="flex min-w-0 items-center gap-2.5">
                    <img src="<?= $siteLogo !== '' ? $base . '/' . htmlspecialchars($siteLogo) : asset('assets/img/logo.svg') ?>" alt="" width="40" height="40" class="h-10 w-10 shrink-0 rounded-xl object-cover">
                    <span class="min-w-0"><span class="block truncate text-lg font-extrabold leading-tight text-emerald-950"><?= htmlspecialchars(appName()) ?></span><?php if ($organizationName !== ''): ?><span class="block truncate text-xs font-semibold text-slate-600"><?= htmlspecialchars($organizationName) ?></span><?php endif; ?></span>
                </a>
                <?php $findStudents = $signedIn && !$public && !isStudent() && hasPermission('students.view'); ?>
                <?php if ($findStudents): ?>
                    <form method="get" action="<?= $base ?>/modules/students/index.php" role="search" class="mx-auto hidden w-full max-w-xs md:block"><input type="search" name="q" required placeholder="<?= t('Student ID, name or phone') ?>" aria-label="<?= t('Find a student') ?>" class="h-11 w-full rounded-xl border border-emerald-200 bg-white px-4 text-sm"></form>
                <?php endif; ?>
                <div class="ml-auto flex shrink-0 items-center gap-1 sm:gap-2">
                    <?php if ($findStudents): ?><a href="<?= $base ?>/modules/students/index.php#find" class="grid h-11 w-11 place-items-center rounded-lg text-emerald-900 transition hover:bg-emerald-50 md:hidden" aria-label="<?= t('Find a student') ?>"><i data-lucide="search" class="h-5 w-5"></i></a><?php endif; ?>
                    <a href="<?= langSwitchUrl() ?>" rel="nofollow" class="inline-flex min-h-[44px] items-center rounded-lg px-3 text-sm font-semibold text-emerald-900 transition hover:bg-emerald-50" lang="<?= tr('en', 'bn') ?>"><?= tr('English', 'বাংলা') ?></a>
                    <button type="button" id="theme-switch" class="grid h-11 w-11 place-items-center rounded-lg text-emerald-900 transition hover:bg-emerald-50" aria-label="<?= t('Dark or light mode') ?>" title="<?= t('Dark or light mode') ?>" aria-pressed="<?= isDark() ? 'true' : 'false' ?>"><span class="dark:hidden"><i data-lucide="moon" class="h-5 w-5"></i></span><span class="hidden dark:block"><i data-lucide="sun" class="h-5 w-5"></i></span></button>
                    <?php if ($signedIn && !$public): ?>
                        <a href="<?= $base ?>/modules/account/index.php" class="inline-flex min-h-[44px] items-center gap-2 rounded-lg px-2 text-sm font-semibold text-slate-800 transition hover:bg-emerald-50 sm:px-3">
                            <span class="grid h-8 w-8 place-items-center rounded-full bg-emerald-100 text-emerald-900"><?= htmlspecialchars(initial($_SESSION['name'] ?? '')) ?></span>
                            <span class="hidden max-w-[10rem] truncate sm:inline"><?= htmlspecialchars($_SESSION['name'] ?? '') ?></span>
                        </a>
                    <?php elseif ($signedIn): ?>
                        <a href="<?= $base ?>/modules/dashboard/index.php" class="inline-flex min-h-[44px] items-center rounded-lg bg-emerald-800 px-4 text-sm font-semibold text-white transition hover:bg-emerald-900"><?= t('Dashboard') ?></a>
                    <?php else: ?>
                        <a href="<?= $base ?>/modules/auth/login.php" class="inline-flex min-h-[44px] items-center rounded-lg bg-emerald-800 px-4 text-sm font-semibold text-white transition hover:bg-emerald-900"><?= t('Sign in') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </header>
        <div id="sidebar-backdrop" class="fixed inset-0 z-40 hidden bg-emerald-950/60 lg:hidden"></div>
        <div id="content" class="contents"></div>
