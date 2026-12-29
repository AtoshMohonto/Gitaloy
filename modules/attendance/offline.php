<?php
/**
 * Attendance without internet. sw.js keeps this page on the phone, with the names
 * of the user's students. What is saved here waits in the phone (localStorage)
 * and app.js sends it to sync.php when there is internet again.
 */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/attendance_db.php';

requirePermission('attendance.manage');
const OFFLINE_SCHOOLS = 15; // more names than this would only fill up the phone
$schools = [];
foreach (array_slice(getScopedCenters(), 0, OFFLINE_SCHOOLS) as $center) {
    $students = array_map(fn($s) => ['id' => (int) $s['id'], 'name' => $s['name'], 'info' => implode(' · ', array_filter([$s['student_id'], $s['para']]))], getCenterStudents((int) $center['id']));
    $schools[] = ['id' => (int) $center['id'], 'name' => $center['name'], 'students' => $students, 'hidden' => array_values(schoolHidden((int) $center['id']))];
}
$data = [
    'user' => (int) $_SESSION['user_id'], 'schools' => $schools, 'money' => hasPermission('offerings.manage'),
    'text' => ['saved' => t('Saved on this phone. It will be sent when there is internet.'), 'waiting' => t('Waiting to be sent'), 'remove' => t('Delete'), 'sure' => t('Delete this record?'),
        'pranami' => t('Pranami (Tk)'), 'rice' => t('Rice (kg)'), 'present' => t('present'), 'none' => t('Nothing is waiting. Everything has been sent.'), 'full' => t('This phone could not save it. Please free some space.')],
];

pageStart(t('Attendance without internet'), t('Daily work'), t('This page also opens when there is no internet. What you save is sent by itself later.'), 'max-w-4xl');
?>
<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Waiting to be sent') ?></h2>
    <ul id="queue-list" class="mt-2 divide-y divide-slate-100 text-sm"></ul>
    <button type="button" id="queue-send" class="mt-3 hidden <?= UI_BTN ?>"><i data-lucide="upload" class="h-4 w-4"></i><?= t('Send now') ?></button>
</section>
<?php if (!$schools): ?>
    <p class="<?= UI_CARD ?> text-sm text-slate-600"><?= t('Your account is not linked to a school yet. Please contact your organization.') ?></p>
<?php else: ?>
<form id="offline-form" class="space-y-5">
    <section class="<?= UI_CARD ?>">
        <div class="grid gap-4 sm:grid-cols-3">
            <label class="block text-sm font-medium"><?= t('School') ?><select id="offline-school" class="mt-1 <?= UI_INPUT ?>"><?= options($schools, $schools[0]['id']) ?></select></label>
            <label class="block text-sm font-medium"><?= t('Date *') ?><input type="date" id="offline-date" required class="mt-1 <?= UI_INPUT ?>"></label>
            <label class="block text-sm font-medium"><?= t('Type') ?><select id="offline-type" class="mt-1 <?= UI_INPUT ?>"><option value="Friday"><?= t('Friday') ?></option><option value="Weekly"><?= t('Weekly') ?></option></select></label>
        </div>
    </section>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Students') ?></h2>
        <ul id="offline-students" class="mt-2 divide-y divide-slate-100"></ul>
    </section>
    <section class="<?= UI_CARD ?>">
        <label class="block text-sm font-bold text-slate-900"><?= t('What was taught today') ?><textarea id="offline-notes" rows="2" maxlength="2000" class="mt-2 font-normal <?= UI_INPUT ?>"></textarea></label>
        <?php if (hasPermission('fees.manage')): ?>
            <div id="offline-expenses"><h3 class="mb-2 mt-4 text-sm font-bold text-slate-900"><?= t('Write down what was spent today') ?></h3>
            <div class="space-y-3"><?php for ($i = 0; $i < 3; $i++): ?>
                <div data-expense class="grid grid-cols-2 gap-2 rounded-xl bg-slate-50 p-3 sm:grid-cols-4">
                    <label class="text-sm"><?= t('Amount (Tk)') ?><input type="number" min="0" step="0.01" inputmode="decimal" class="mt-1 <?= UI_INPUT ?>"></label>
                    <label class="text-sm"><?= t('For what') ?><select class="mt-1 <?= UI_INPUT ?>"><?php foreach (expenseCategories() as $category): ?><option value="<?= e($category) ?>"><?= e(t($category)) ?></option><?php endforeach; ?></select></label>
                    <label class="col-span-2 text-sm"><?= t('Details') ?><input type="text" maxlength="255" class="mt-1 <?= UI_INPUT ?>"></label>
                </div>
            <?php endfor; ?></div></div>
        <?php endif; ?>
    </section>
    <div class="save-bar sticky bottom-20 z-10 flex items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-white p-3 shadow-lg lg:bottom-4">
        <p class="text-sm font-semibold text-slate-800"><span id="offline-count" class="text-lg font-extrabold text-emerald-800">0</span> <?= t('present') ?></p>
        <button class="<?= UI_BTN ?>"><?= t('Save on this phone') ?></button>
    </div>
</form>
<?php endif; ?>
<template id="offline-row">
    <li class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2.5">
        <label class="flex min-h-[48px] min-w-0 flex-1 basis-56 cursor-pointer items-center gap-3">
            <input type="checkbox" class="peer sr-only">
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full border-2 border-slate-300 text-lg font-bold text-transparent peer-checked:border-emerald-700 peer-checked:bg-emerald-700 peer-checked:text-white peer-focus-visible:ring-4 peer-focus-visible:ring-emerald-300">✓</span>
            <span class="min-w-0"><span data-name class="block truncate font-semibold text-slate-900"></span><span data-info class="block truncate text-xs text-slate-500"></span></span>
        </label>
        <span data-money class="flex w-full gap-2 pl-[52px] sm:w-auto sm:pl-0">
            <label class="flex-1 text-xs text-slate-600 sm:w-28"><?= t('Pranami (Tk)') ?><input data-pranami type="number" min="0" step="1" inputmode="decimal" class="mt-0.5 <?= UI_INPUT ?>"></label>
            <label class="flex-1 text-xs text-slate-600 sm:w-28"><?= t('Rice (kg)') ?><input data-rice type="number" min="0" step="0.01" inputmode="decimal" class="mt-0.5 <?= UI_INPUT ?>"></label>
        </span>
    </li>
</template>
<script id="offline-data" type="application/json"><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= asset('assets/js/offline.js') ?>" defer></script>
<?php pageEnd(); ?>
