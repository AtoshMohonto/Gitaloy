<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/ui.php';

http_response_code(404);
$pageTitle = 'Page not found';
require __DIR__ . '/includes/header.php';
?>
<main class="flex flex-1 items-center justify-center px-4 py-20 text-center">
    <div>
        <h1 class="text-2xl font-extrabold text-emerald-950"><?= t('Page not found') ?></h1>
        <p class="mt-2 text-slate-600"><?= t('The address is wrong, or the page has been removed.') ?></p>
        <a href="<?= appBaseUrl() ?>/" class="mt-6 <?= UI_BTN ?>"><?= t('Go to the home page') ?></a>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
