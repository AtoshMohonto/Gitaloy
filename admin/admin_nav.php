<?php
/** Tabs of the setup pages. */
$tabs = [
    ['index.php', 'settings', 'Overview'],
    ['map.php', 'map', 'Map of Bangladesh'],
    ['geography.php', 'map-pin', 'Geography'],
    ['lists.php?type=classes', 'book-open', 'Classes'],
    ['lists.php?type=subjects', 'music', 'Subjects'],
    ['years.php', 'calendar', 'Years'],
    ['lists.php?type=fee_heads', 'wallet', 'Fee heads'],
    ['lists.php?type=items', 'package', 'Items'],
    ['activity.php', 'clock', 'Activity'],
];
$openTab = basename($_SERVER['SCRIPT_NAME'] ?? '');
if ($openTab === 'lists.php') {
    $openTab .= '?type=' . $type;
}
?>
<nav class="no-print -mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" aria-label="<?= t('Setup') ?>">
    <?php foreach ($tabs as [$file, $icon, $label]): ?>
        <?php $active = $openTab === $file; ?>
        <a href="<?= appBaseUrl() ?>/admin/<?= $file ?>" <?= $active ? 'aria-current="page"' : '' ?>
           class="inline-flex min-h-[44px] shrink-0 items-center gap-1.5 rounded-lg px-3.5 text-sm font-semibold transition <?= $active ? 'bg-emerald-800 text-white' : 'border border-emerald-200 bg-white text-slate-700 hover:bg-emerald-50' ?>">
            <i data-lucide="<?= $icon ?>" class="h-4 w-4"></i><?= t($label) ?>
        </a>
    <?php endforeach; ?>
</nav>
