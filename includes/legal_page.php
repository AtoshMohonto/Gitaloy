<?php
/** Shared layout of the privacy and terms pages: $pageTitle, $canonical, $metaDescription, $updated, $sections [[heading, text], ...]. */
$publicPage = true;
require __DIR__ . '/header.php';
?>
<main class="public flex-1 bg-white">
    <article class="mx-auto max-w-3xl px-4 py-10 sm:px-6 lg:py-16">
        <h1 class="text-3xl font-extrabold text-emerald-950"><?= htmlspecialchars($pageTitle) ?></h1>
        <p class="mt-2 text-sm text-slate-600"><?= t('Last changed: %s', dateText($updated)) ?></p>
        <?php foreach ($sections as [$heading, $text]): ?>
            <section class="mt-8"><h2 class="!text-xl"><?= htmlspecialchars($heading) ?></h2><p class="mt-2 whitespace-pre-line leading-relaxed text-slate-700"><?= htmlspecialchars($text) ?></p></section>
        <?php endforeach; ?>
        <?php if (setting('contact_email') . setting('contact_phone') !== ''): ?>
            <section class="mt-8"><h2 class="!text-xl"><?= t('Contact') ?></h2><p class="mt-2 text-slate-700"><?= htmlspecialchars(implode(' · ', array_filter([setting('contact_phone'), setting('contact_email')]))) ?></p></section>
        <?php endif; ?>
    </article>
</main>
<?php require __DIR__ . '/footer.php'; ?>
