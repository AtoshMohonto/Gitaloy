<?php
/** The short lists used in forms: classes, subjects, fee heads and items to distribute. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/admin_db.php';

requireRole(ROLE_ADMIN);
$lists = [
    'classes' => ['classes', 'Classes', 'Class levels (e.g. Class 1, Class 5) assigned to each student and syllabus.', 'getClasses'],
    'subjects' => ['subjects', 'Subjects', 'Subjects such as Bangla, English, Math, and Science used across the syllabus and tasks.', 'getSubjects'],
    'fee_heads' => ['fee_heads', 'Fee heads', 'Admission, monthly tuition, exam, and other fee categories collected from students.', 'getFeeHeads'],
    'items' => ['distribution_items', 'Items', 'Books, notebooks, pens, bags, and lamps distributed to students — used by the distribution plans.', 'getDistributionItems'],
];
$type = isset($lists[$_GET['type'] ?? '']) ? $_GET['type'] : 'classes';
[$table, $title, $intro, $getRows] = $lists[$type];

[$success, $error] = handlePost(function (string $action) use ($type, $table): string {
    if ($action === 'delete') {
        deleteRow($table, (int) ($_POST['id'] ?? 0));
        logActivity("Deleted from $table #" . (int) ($_POST['id'] ?? 0), 'setup');
        return 'Deleted.';
    }
    $name = postText('name', 100);
    if ($name === '') {
        throw new RuntimeException('Name is required.');
    }
    if ($type === 'classes') {
        $min = (int) ($_POST['age_min'] ?? 0) ?: null;
        $max = (int) ($_POST['age_max'] ?? 0) ?: null;
        if ($min !== null && $max !== null && $min > $max) {
            throw new RuntimeException('"Age from" cannot be greater than "Age to".');
        }
        addClass($name, $min, $max);
    } else {
        match ($type) {
            'subjects' => addSubject($name),
            'fee_heads' => addFeeHead($name),
            'items' => addDistributionItem($name, postText('unit', 30) ?: null),
        };
    }
    logActivity("Added to $table: $name", 'setup');
    return 'Added.';
});
$rows = $getRows();

pageStart(t($title), t('Setup'), t($intro), 'max-w-4xl');
require __DIR__ . '/admin_nav.php';
alerts($success, $error);
?>
<section class="<?= UI_CARD ?>">
    <form method="post" class="flex flex-wrap items-end gap-3">
        <?= csrfField() ?><input type="hidden" name="action" value="add">
        <label class="min-w-0 flex-1 basis-48 text-sm font-medium"><?= t('Name') ?><input name="name" required maxlength="100" class="mt-1 <?= UI_INPUT ?>"></label>
        <?php if ($type === 'classes'): ?>
            <label class="basis-36 text-sm font-medium"><?= t('Age from (optional)') ?><input type="number" name="age_min" min="1" max="99" class="mt-1 <?= UI_INPUT ?>"></label>
            <label class="basis-36 text-sm font-medium"><?= t('Age to (optional)') ?><input type="number" name="age_max" min="1" max="99" class="mt-1 <?= UI_INPUT ?>"></label>
        <?php elseif ($type === 'items'): ?>
            <label class="basis-36 text-sm font-medium"><?= t('Unit (pc/kg)') ?><input name="unit" maxlength="30" class="mt-1 <?= UI_INPUT ?>"></label>
        <?php endif; ?>
        <button class="<?= UI_BTN ?>"><?= t('Add') ?></button>
    </form>
    <?php if (!$rows): ?><p class="mt-5 text-sm text-slate-500"><?= t('Nothing here yet.') ?></p><?php endif; ?>
    <ul class="mt-5 divide-y divide-slate-100">
        <?php foreach ($rows as $row): ?>
            <li class="flex items-center justify-between gap-3 py-2">
                <span class="font-semibold text-slate-900"><?= e(t($row['name'])) ?>
                    <?php if (!empty($row['age_min']) || !empty($row['age_max'])): ?><span class="font-normal text-slate-600"><?= t('(age %s to %s)', num($row['age_min'] ?: '?'), num($row['age_max'] ?: '?')) ?></span><?php endif; ?>
                    <?php if (!empty($row['unit'])): ?><span class="font-normal text-slate-600">(<?= e($row['unit']) ?>)</span><?php endif; ?></span>
                <form method="post" onsubmit="return confirm(<?= tj('Delete this item?') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><button class="<?= UI_BTN_DANGER ?>"><?= t('Delete') ?></button></form>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php pageEnd(); ?>
