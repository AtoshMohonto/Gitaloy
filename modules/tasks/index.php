<?php
/** Homework and tests: give one, and see at a glance who did it. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/task_db.php';

requirePermission('tasks.view');
requirePostPermission('tasks.manage');
$canManage = hasPermission('tasks.manage');
$url = appBaseUrl() . '/modules/tasks/index.php';
$classes = getClasses();
$kinds = usedTaskKinds() ?: array_keys(TASK_KINDS);

[$success, $error] = handlePost(function (string $action) use ($classes): string {
    if ($action === 'delete') {
        $id = (int) ($_POST['task_id'] ?? 0);
        if (!deleteTask($id)) {
            throw new RuntimeException('You do not have permission to do this.');
        }
        logActivity('Deleted task #' . $id, 'tasks');
        return 'Deleted.';
    }
    $kind = isset(TASK_KINDS[$_POST['kind'] ?? '']) ? $_POST['kind'] : 'Homework';
    $title = postText('title', 200);
    $due = postText('due_date', 10);
    $total = (int) round((float) postAmount('total_marks'));
    if ($title === '') {
        throw new RuntimeException('Please write what the work is.');
    }
    if ($due !== '' && !isValidDateString($due)) {
        throw new RuntimeException('Please enter a valid date.');
    }
    if ($total > 999 || ($kind === 'Test' && $total < 1)) {
        throw new RuntimeException('Write the total marks of the test, from 1 to 999.');
    }
    $classId = (int) ($_POST['class_id'] ?? 0);
    [$centerId, $organizationId] = sharedScopeForNew((int) ($_POST['center_id'] ?? 0));
    $id = createTask([
        'kind' => $kind, 'title' => $title, 'description' => postText('description', 2000) ?: null, 'due_date' => $due ?: null, 'total_marks' => $total,
        'class_id' => in_array($classId, array_map('intval', array_column($classes, 'id')), true) ? $classId : null, 'subject_id' => (int) ($_POST['subject_id'] ?? 0) ?: null,
        'year_id' => activeYearId(), 'teacher_id' => (int) $_SESSION['user_id'], 'center_id' => $centerId, 'organization_id' => $organizationId,
    ]);
    logActivity('Created task: ' . $title, 'tasks');
    header('Location: ' . appBaseUrl() . '/modules/tasks/mark.php?id=' . $id . '&new=1');
    exit;
});

$kind = in_array($_GET['kind'] ?? '', $kinds, true) ? $_GET['kind'] : (count($kinds) === 1 ? $kinds[0] : '');
$tasks = getTasks(['kind' => $kind, 'class_id' => (int) ($_GET['class_id'] ?? 0)]);
$centers = isTeacher() ? [] : getScopedCenters();

pageStart(t('Homework and tests'));
alerts($success, $error);
?>
<?php if ($canManage): ?>
<form method="post" action="<?= $url ?>" class="<?= UI_CARD ?>">
    <?= csrfField() ?><input type="hidden" name="action" value="create">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Give new work') ?></h2>
    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <label class="block text-sm font-medium sm:col-span-2"><?= t('What to do *') ?><input name="title" required maxlength="200" value="<?= $error !== null ? e(postText('title', 200)) : '' ?>" placeholder="<?= t('e.g. Memorise Gita 2.47') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Kind') ?><select name="kind" class="mt-1 <?= UI_INPUT ?>"><?php foreach ($kinds as $name): ?><option value="<?= $name ?>" <?= ($error !== null ? ($_POST['kind'] ?? '') : $kind) === $name ? 'selected' : '' ?>><?= t($name) ?></option><?php endforeach; ?></select></label>
        <label class="block text-sm font-medium"><?= t('To be done by') ?><input type="date" name="due_date" value="<?= $error !== null ? e(postText('due_date', 10)) : '' ?>" class="mt-1 <?= UI_INPUT ?>"></label>
    </div>
    <details class="mt-1" <?= $error !== null ? 'open' : '' ?>>
        <summary class="inline-flex min-h-[44px] cursor-pointer items-center text-sm font-semibold text-emerald-800"><?= t('Marks, class and details') ?></summary>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <label class="block text-sm font-medium"><?= t('Total marks (a test needs it)') ?><input type="number" name="total_marks" min="0" max="999" step="1" inputmode="numeric" value="<?= $error !== null ? e(postText('total_marks', 3)) : '' ?>" class="mt-1 <?= UI_INPUT ?>"></label>
            <label class="block text-sm font-medium"><?= t('Class') ?><select name="class_id" class="mt-1 <?= UI_INPUT ?>"><?= options(array_map(fn($c) => ['id' => $c['id'], 'name' => t($c['name'])], $classes), null, t('All students')) ?></select></label>
            <label class="block text-sm font-medium"><?= t('Subject') ?><select name="subject_id" class="mt-1 <?= UI_INPUT ?>"><?= options(getSubjects(), null, '—') ?></select></label>
            <?php if ($centers): ?><label class="block text-sm font-medium"><?= t('School') ?><select name="center_id" class="mt-1 <?= UI_INPUT ?>"><?= options($centers, null, t('All schools')) ?></select></label><?php endif; ?>
            <label class="block text-sm font-medium sm:col-span-2 lg:col-span-4"><?= t('Details') ?><textarea name="description" rows="2" maxlength="2000" class="mt-1 <?= UI_INPUT ?>"><?= $error !== null ? e(postText('description', 2000)) : '' ?></textarea></label>
        </div>
    </details>
    <button class="mt-3 w-full sm:w-auto <?= UI_BTN ?>"><?= t('Give the work') ?></button>
</form>
<?php endif; ?>

<?php if (count($kinds) > 1): ?>
    <nav class="flex flex-wrap gap-2" aria-label="<?= t('Kind') ?>">
        <?php foreach (['' => 'All', 'Homework' => 'Homework', 'Test' => 'Test'] as $key => $label): ?><a href="?kind=<?= $key ?>" <?= $key === $kind ? 'aria-current="true"' : '' ?> class="<?= $key === $kind ? UI_BTN : UI_BTN_LIGHT ?>"><?= t($label) ?></a><?php endforeach; ?>
    </nav>
<?php endif; ?>
<section class="grid gap-3 md:grid-cols-2">
    <?php if (!$tasks): ?><p class="<?= UI_CARD ?> text-sm text-slate-500 md:col-span-2"><?= t('No homework or test yet.') ?></p><?php endif; ?>
    <?php foreach ($tasks as $task): ?>
        <?php $all = $task['done'] + $task['missed'] + $task['left']; ?>
        <article class="<?= UI_CARD ?> flex flex-col">
            <div class="flex items-start justify-between gap-2"><h3 class="font-bold text-slate-900"><?= e($task['title']) ?></h3><span class="shrink-0 rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800"><?= t($task['kind']) ?></span></div>
            <p class="text-sm text-slate-600"><?= e(implode(' · ', array_filter([$task['due_date'] ? t('For %s', dateText($task['due_date'])) : dateText($task['created_at']), $task['class_name'] ? t($task['class_name']) : '',
                $task['subject_name'], $task['total_marks'] > 0 ? t('%s marks', num($task['total_marks'])) : '', isTeacher() ? '' : ($task['center_name'] ?: t('All schools'))]))) ?></p>
            <span class="mt-3 flex h-2.5 overflow-hidden rounded bg-slate-100" aria-hidden="true"><span class="bg-emerald-600" style="width:<?= $all ? round($task['done'] / $all * 100, 1) : 0 ?>%"></span><span class="bg-rose-400" style="width:<?= $all ? round($task['missed'] / $all * 100, 1) : 0 ?>%"></span></span>
            <p class="mt-1.5 flex-1 text-sm text-slate-700"><b class="text-emerald-800"><?= t('%s did it', num($task['done'])) ?></b> · <b class="text-rose-700"><?= t('%s did not', num($task['missed'])) ?></b> · <?= t('%s to check', num($task['left'])) ?></p>
            <div class="mt-3 flex flex-wrap gap-2">
                <a href="<?= appBaseUrl() ?>/modules/tasks/mark.php?id=<?= (int) $task['id'] ?>" class="<?= $task['left'] > 0 && $canManage ? UI_BTN : UI_BTN_LIGHT ?>"><?= t($canManage ? 'Check who did it' : 'See who did it') ?></a>
                <?php if ($canManage && $task['can_edit']): ?><form method="post" action="<?= $url ?>" onsubmit="return confirm(<?= tj('Delete this work and all its results?') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="task_id" value="<?= (int) $task['id'] ?>"><button class="<?= UI_BTN_DANGER ?>"><?= t('Delete') ?></button></form><?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
</section>
<?php pageEnd(); ?>
