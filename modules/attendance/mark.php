<?php
/** One class: who came, what they offered, what was taught. Built for a phone. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/attendance_db.php';
require_once __DIR__ . '/../finance/finance_db.php';
require_once __DIR__ . '/../offerings/offering_db.php';

requirePermission('attendance.view');
requirePostPermission('attendance.manage');
$canWrite = hasPermission('attendance.manage');
$canOffer = $canWrite && hasPermission('offerings.manage');

$sessionId = (int) ($_GET['id'] ?? 0);
$session = getSessionById($sessionId);
if (!$session) {
    header('Location: ' . appBaseUrl() . '/modules/attendance/index.php');
    exit;
}
$students = getCenterStudents((int) $session['center_id']);
$uses = fn(string $option): bool => schoolUses($option, (int) $session['center_id']);

[$success, $error] = handlePost(function () use ($session, $sessionId, $students, $canOffer): string {
    $present = (array) ($_POST['present'] ?? []);
    $statuses = [];
    foreach ($students as $student) {
        $statuses[(int) $student['id']] = isset($present[$student['id']]) ? 'Present' : 'Absent';
    }
    saveAttendance($sessionId, $statuses);

    if ($canOffer) {
        foreach ($students as $student) {
            $id = (int) $student['id'];
            foreach (['pranami' => 'Pranami', 'rice' => 'Rice'] as $field => $kind) {
                $value = $_POST[$field][$id] ?? null; // null: the school does not use this box, so nothing is touched
                if (is_string($value) && ($value === '' || (is_numeric($value) && $value >= 0 && $value <= 999999))) {
                    saveClassOffering($session, $id, $kind, round((float) $value, 2));
                }
            }
        }
    }
    getDbConnection()->prepare('UPDATE sessions SET notes = ? WHERE id = ?')->execute([postText('notes', 2000) ?: null, $sessionId]);

    if (isset($_POST['food'])) { // the box is there only when the school gives prasad or food
        getDbConnection()->prepare('UPDATE sessions SET food = ? WHERE id = ?')->execute([postText('food', 255) ?: null, $sessionId]);
    }

    if (hasPermission('fees.manage')) {
        $account = ['id' => (int) $session['center_id'], 'isSchool' => true];
        saveExpenseRows($account, $session['session_date'], postText('save_key', 60), postedExpenseRows());
    }
    logActivity('Saved attendance for class on ' . $session['session_date'], 'attendance');
    return 'Attendance saved.';
});
if ($success !== null) {
    $session = getSessionById($sessionId);
}

$attendance = getAttendanceForSession($sessionId);
$offerings = getClassOfferings($sessionId);
$spentToday = hasPermission('fees.view') ? getAccountExpenses(['id' => (int) $session['center_id'], 'column' => 'center_id'], $session['session_date'], $session['session_date']) : [];
$byPara = [];
foreach ($students as $student) {
    $para = $student['para'] ?: t('Para not written');
    $byPara[$para] ??= ['total' => 0, 'present' => 0];
    $byPara[$para]['total']++;
    $byPara[$para]['present'] += ($attendance[(int) $student['id']] ?? '') === 'Present' ? 1 : 0;
}
uasort($byPara, fn($a, $b) => $b['present'] <=> $a['present']);
$presentCount = array_sum(array_column($byPara, 'present'));

pageStart(dayText($session['session_date']), $session['center_name'] ?? '', t('Tap a name when the child is present. Everyone else is saved as absent.'), 'max-w-4xl');
alerts($success, $error);
?>
<div class="no-print flex flex-wrap gap-2">
    <a href="<?= appBaseUrl() ?>/modules/attendance/index.php?center_id=<?= (int) $session['center_id'] ?>&amp;month=<?= substr($session['session_date'], 0, 7) ?>" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="arrow-left" class="h-4 w-4"></i><?= t('Class list') ?></a>
    <?php if (hasPermission('reports.view')): ?><a href="<?= appBaseUrl() ?>/modules/reports/attendance_sheet.php?session_id=<?= $sessionId ?>" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="printer" class="h-4 w-4"></i><?= t('Print sheet') ?></a><?php endif; ?>
    <?php if ($attendance && hasPermission('messages.send') && $uses('messages')): ?><a href="<?= appBaseUrl() ?>/modules/messages/index.php?session_id=<?= $sessionId ?>" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="message-circle" class="h-4 w-4"></i><?= t('Tell guardians of absent children') ?></a><?php endif; ?>
    <?php if (hasPermission('tasks.manage') && ($uses('homework') || $uses('tasks'))): ?><a href="<?= appBaseUrl() ?>/modules/tasks/index.php" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="clipboard-list" class="h-4 w-4"></i><?= t('Homework and tests') ?></a><?php endif; ?>
    <?php if (hasPermission('verses.manage') && $uses('verses')): ?><a href="<?= appBaseUrl() ?>/modules/verses/index.php?center_id=<?= (int) $session['center_id'] ?>" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="scroll-text" class="h-4 w-4"></i><?= t('Gita verses') ?></a><?php endif; ?>
</div>

<?php if ($attendance): ?>
    <section class="<?= UI_CARD ?>">
        <h2 class="font-bold text-slate-900"><?= t('Present: %s of %s', num($presentCount), num(count($students))) ?></h2>
        <ul class="mt-3 flex flex-wrap gap-2 text-sm">
            <?php foreach ($byPara as $para => $count): ?><li class="rounded-lg bg-emerald-50 px-3 py-1.5 text-emerald-900"><b><?= e($para) ?></b> <?= num($count['present']) ?>/<?= num($count['total']) ?></li><?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php if (!$students): ?>
    <section class="<?= UI_CARD ?>">
        <p class="text-sm text-slate-600"><?= t('This school has no active students yet.') ?></p>
        <?php if (hasPermission('students.manage')): ?><a href="<?= appBaseUrl() ?>/modules/students/index.php?add=1#student-form" class="mt-3 <?= UI_BTN ?>"><?= t('Add student') ?></a><?php endif; ?>
    </section>
<?php else: ?>
<form method="post" id="attendance-form">
    <?= csrfField() ?>
    <fieldset <?= $canWrite ? '' : 'disabled' ?> class="space-y-5">
        <section class="<?= UI_CARD ?>">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-bold text-slate-900"><?= t('Students') ?></h2>
                <?php if ($canWrite): ?><div class="flex gap-2"><button type="button" data-mark="1" class="<?= UI_BTN_LIGHT ?>"><?= t('All present') ?></button><button type="button" data-mark="0" class="<?= UI_BTN_LIGHT ?>"><?= t('None present') ?></button></div><?php endif; ?>
            </div>
            <ul class="mt-3 divide-y divide-slate-100">
                <?php foreach ($students as $student): ?>
                    <?php $id = (int) $student['id']; ?>
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2.5">
                        <label class="attendance-toggle flex min-h-[48px] min-w-0 flex-1 basis-56 cursor-pointer items-center gap-3">
                            <input type="checkbox" name="present[<?= $id ?>]" value="1" class="peer sr-only" <?= ($attendance[$id] ?? '') === 'Present' ? 'checked' : '' ?>>
                            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full border-2 border-slate-300 text-transparent transition peer-checked:border-emerald-700 peer-checked:bg-emerald-700 peer-checked:text-white peer-focus-visible:ring-4 peer-focus-visible:ring-emerald-300"><i data-lucide="check" class="h-5 w-5"></i></span>
                            <span class="min-w-0"><span class="block truncate font-semibold text-slate-900"><?= e($student['name']) ?></span><span class="block truncate text-xs text-slate-500"><?= e(implode(' · ', array_filter([$student['student_id'], $student['class_name'] ? t($student['class_name']) : '', $student['para']]))) ?></span></span>
                        </label>
                        <?php if ($canOffer && ($uses('pranami') || $uses('rice'))): ?>
                            <span class="flex w-full gap-2 pl-[52px] sm:w-auto sm:pl-0">
                                <?php if ($uses('pranami')): ?><label class="flex-1 text-xs text-slate-600 sm:w-28"><?= t('Pranami (Tk)') ?><input type="number" name="pranami[<?= $id ?>]" min="0" step="1" inputmode="decimal" value="<?= $offerings[$id]['Pranami'] ?? '' ?>" class="mt-0.5 <?= UI_INPUT ?>"></label><?php endif; ?>
                                <?php if ($uses('rice')): ?><label class="flex-1 text-xs text-slate-600 sm:w-28"><?= t('Rice (kg)') ?><input type="number" name="rice[<?= $id ?>]" min="0" step="0.01" inputmode="decimal" value="<?= $offerings[$id]['Rice'] ?? '' ?>" class="mt-0.5 <?= UI_INPUT ?>"></label><?php endif; ?>
                            </span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="<?= UI_CARD ?>">
            <label class="block text-sm font-bold text-slate-900"><?= t('What was taught today') ?><textarea name="notes" rows="2" placeholder="<?= t('e.g. Gita chapter 2, verse 47; harmonium practice') ?>" class="mt-2 font-normal <?= UI_INPUT ?>"><?= e($session['notes']) ?></textarea></label>
            <?php if ($uses('prasad')): ?><label class="mt-4 block text-sm font-bold text-slate-900"><?= t('Prasad or food given today') ?><input name="food" maxlength="255" value="<?= e($session['food']) ?>" placeholder="<?= t('e.g. khichuri, fruit, sweets') ?>" class="mt-2 font-normal <?= UI_INPUT ?>"></label><?php endif; ?>
            <?php if ($canWrite && hasPermission('fees.manage') && $uses('expenses')): ?>
                <?php if ($spentToday): ?>
                    <h3 class="mt-4 text-sm font-bold text-slate-900"><?= t('Spent on this day: ৳ %s', money(array_sum(array_column($spentToday, 'amount')))) ?></h3>
                    <ul class="mt-1 text-sm text-slate-700"><?php foreach ($spentToday as $row): ?><li class="flex justify-between gap-3 py-1"><span><?= e(t($row['category'])) ?><?= $row['description'] ? ' — ' . e($row['description']) : '' ?></span><b>৳ <?= money($row['amount']) ?></b></li><?php endforeach; ?></ul>
                <?php endif; ?>
                <details class="mt-4">
                    <summary class="cursor-pointer py-2 text-sm font-semibold text-emerald-800"><?= t('Write down what was spent today') ?></summary>
                    <div class="mt-2"><?php expenseLines(2); ?></div>
                </details>
            <?php endif; ?>
        </section>

        <?php if ($canWrite): ?>
            <div class="save-bar sticky bottom-20 z-10 flex items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-white p-3 shadow-lg lg:bottom-4">
                <p class="text-sm font-semibold text-slate-800"><span id="present-count" class="text-lg font-extrabold text-emerald-800"><?= $presentCount ?></span> / <?= count($students) ?> <span><?= t('present') ?></span></p>
                <button class="<?= UI_BTN ?>"><?= t('Save') ?></button>
            </div>
        <?php endif; ?>
    </fieldset>
</form>
<script>
(function () {
    var boxes = document.querySelectorAll('#attendance-form input[name^="present"]');
    var count = document.getElementById('present-count');
    function update() { if (count) count.textContent = document.querySelectorAll('#attendance-form input[name^="present"]:checked').length; }
    boxes.forEach(function (box) { box.addEventListener('change', update); });
    document.querySelectorAll('[data-mark]').forEach(function (button) {
        button.addEventListener('click', function () {
            boxes.forEach(function (box) { box.checked = button.getAttribute('data-mark') === '1'; });
            update();
        });
    });
})();
</script>
<?php endif; ?>
<?php pageEnd(); ?>
