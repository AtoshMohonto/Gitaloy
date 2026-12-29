<?php
/** One homework or test: tick who did it, and see who did not. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/task_db.php';

requirePermission('tasks.view');
requirePostPermission('tasks.manage');
$canManage = hasPermission('tasks.manage');
$task = getTaskById((int) ($_GET['id'] ?? 0));
if (!$task) {
    header('Location: ' . appBaseUrl() . '/modules/tasks/index.php');
    exit;
}
$taskId = (int) $task['id'];
$total = (int) $task['total_marks'];

// Work for several schools is checked one school at a time.
$centers = array_values(array_filter(getScopedCenters(), fn($c) => $task['center_id'] ? $c['id'] == $task['center_id'] : (!$task['organization_id'] || $c['organization_id'] == $task['organization_id'])));
$centerId = (int) ($_GET['center_id'] ?? 0);
if (!in_array($centerId, array_map('intval', array_column($centers, 'id')), true)) {
    $centerId = (int) ($centers[0]['id'] ?? 0);
}

[$success, $error] = handlePost(function () use ($task, $taskId, $total, $centerId): string {
    foreach (getTaskStudents($task, $centerId) as $student) {
        $id = (int) $student['id'];
        $state = $_POST['state'][$id] ?? null;
        if (!is_string($state)) {
            continue; // added after the page was opened
        }
        $typed = $_POST['marks'][$id] ?? '';
        $typed = is_string($typed) ? latinDigits(trim($typed)) : '';
        if ($state === '' && $total > 0 && is_numeric($typed)) {
            $state = '1'; // marks were written, so the work was done
        }
        if ($state === '') {
            deleteTaskResult($taskId, $id);
            continue;
        }
        $marks = null; // nothing written: does not count
        if ($total > 0 && $state === '1' && is_numeric($typed)) {
            $marks = round(max(0, min($total, (float) $typed)), 2);
        } elseif ($total > 0 && $state === '0' && $task['kind'] === 'Test') {
            $marks = 0.0; // missed the test
        }
        $remark = $_POST['remarks'][$id] ?? '';
        saveTaskResult($taskId, $id, $marks, $state === '1', is_string($remark) && trim($remark) !== '' ? mb_substr(trim($remark), 0, 255) : null);
    }
    logActivity('Saved marks for task: ' . $task['title'], 'tasks');
    return 'Saved.';
});
if (isset($_GET['new']) && $success === null && $error === null) {
    $success = 'The work is given. Come back here to tick who did it.';
}

$students = getTaskStudents($task, $centerId);
$done = array_filter($students, fn($s) => $s['completed'] !== null && $s['completed']);
$missed = array_filter($students, fn($s) => $s['completed'] !== null && !$s['completed']);
$choices = ['1' => ['Done', 'peer-checked:border-emerald-700 peer-checked:bg-emerald-700 peer-checked:text-white'],
    '0' => ['Not done', 'peer-checked:border-rose-700 peer-checked:bg-rose-700 peer-checked:text-white'], '' => ['Not checked yet', 'peer-checked:border-slate-400 peer-checked:bg-slate-100']];

pageStart($task['title'], '', implode(' · ', array_filter([t($task['kind']), $task['due_date'] ? t('For %s', dateText($task['due_date'])) : '', $task['class_name'] ? t($task['class_name']) : '', $task['subject_name'],
    $total > 0 ? t('%s marks', num($total)) : ''])), 'max-w-4xl');
alerts($success, $error);
?>
<div class="flex flex-wrap items-center gap-2">
    <a href="<?= appBaseUrl() ?>/modules/tasks/index.php" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="arrow-left" class="h-4 w-4"></i><?= t('All homework and tests') ?></a>
    <?php if (count($centers) > 1): ?><form method="get"><input type="hidden" name="id" value="<?= $taskId ?>"><select name="center_id" onchange="this.form.submit()" aria-label="<?= t('School') ?>" class="<?= UI_INPUT ?>"><?= options($centers, $centerId) ?></select></form><?php endif; ?>
</div>
<?php if ($task['description']): ?><p class="<?= UI_CARD ?> whitespace-pre-line text-slate-800"><?= e($task['description']) ?></p><?php endif; ?>

<?php if (!$students): ?>
    <p class="<?= UI_CARD ?> text-sm text-slate-600"><?= t('No student got this work.') ?></p>
<?php else: ?>
    <section class="grid grid-cols-3 gap-3">
        <?php statCard(t('Done'), num(count($done))); ?>
        <?php statCard(t('Not done'), num(count($missed))); ?>
        <?php statCard(t('Not checked yet'), num(count($students) - count($done) - count($missed))); ?>
    </section>
    <?php if ($missed): ?><p class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"><b><?= t('Did not do it:') ?></b> <?= e(implode(', ', array_column($missed, 'name'))) ?></p><?php endif; ?>
    <form method="post" id="task-form">
        <?= csrfField() ?><input type="hidden" name="action" value="save">
        <fieldset <?= $canManage ? '' : 'disabled' ?> class="space-y-4">
            <section class="<?= UI_CARD ?>">
                <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="text-lg font-bold text-slate-900"><?= t('Students') ?></h2>
                    <?php if ($canManage): ?><button type="button" id="all-done" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="check" class="h-4 w-4"></i><?= t('The rest did it') ?></button><?php endif; ?></div>
                <ul class="mt-2 divide-y divide-slate-100">
                    <?php foreach ($students as $student): ?>
                        <?php $id = (int) $student['id']; $state = $student['completed'] === null ? '' : (string) (int) $student['completed']; ?>
                        <li class="grid gap-2 py-3 sm:grid-cols-[1fr_auto] sm:items-center">
                            <span class="min-w-0"><b class="block truncate text-slate-900"><?= e($student['name']) ?></b><span class="block truncate text-xs text-slate-600"><?= e(implode(' · ', array_filter([$student['student_id'], $student['para']]))) ?></span></span>
                            <span class="flex gap-2" role="radiogroup" aria-label="<?= e($student['name']) ?>">
                                <?php foreach ($choices as $value => [$label, $color]): ?><label class="flex-1 cursor-pointer sm:flex-none"><input type="radio" name="state[<?= $id ?>]" value="<?= $value ?>" class="peer sr-only" <?= (string) $value === $state ? 'checked' : '' ?>><span class="flex min-h-[44px] items-center justify-center rounded-xl border border-slate-200 px-3 text-center text-sm font-semibold text-slate-700 peer-focus-visible:ring-4 peer-focus-visible:ring-emerald-300 <?= $color ?>"><?= t($label) ?></span></label><?php endforeach; ?>
                            </span>
                            <span class="flex gap-2 sm:col-span-2">
                                <?php if ($total > 0): ?><input type="number" name="marks[<?= $id ?>]" min="0" max="<?= $total ?>" step="0.5" inputmode="decimal" value="<?= $state === '1' && $student['obtained_marks'] !== null ? (float) $student['obtained_marks'] : '' ?>" placeholder="<?= t('Marks (out of %s)', num($total)) ?>" aria-label="<?= t('Marks (out of %s)', num($total)) ?>" class="flex-1 <?= UI_INPUT ?>"><?php endif; ?>
                                <input name="remarks[<?= $id ?>]" maxlength="255" value="<?= e($student['remarks']) ?>" placeholder="<?= t('Note') ?>" aria-label="<?= t('Note') ?>" class="flex-1 <?= UI_INPUT ?>">
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php if ($canManage): ?><div class="save-bar sticky bottom-20 z-10 flex justify-end rounded-2xl border border-emerald-200 bg-white p-3 shadow-lg lg:bottom-4"><button class="w-full sm:w-auto <?= UI_BTN ?>"><?= t('Save') ?></button></div><?php endif; ?>
        </fieldset>
    </form>
    <script>
    (function () {
        var button = document.getElementById('all-done');
        if (button) button.addEventListener('click', function () {
            document.querySelectorAll('#task-form input[type="radio"][value=""]:checked').forEach(function (empty) {
                document.querySelector('#task-form input[name="' + empty.name + '"][value="1"]').checked = true;
            });
        });
    })();
    </script>
<?php endif; ?>
<?php pageEnd(); ?>
