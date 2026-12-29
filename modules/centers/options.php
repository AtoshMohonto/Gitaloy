<?php
/** Rules of a school and what it uses. Everything is on at first; the teacher switches off what the school does not need. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';

requireAuth();
$id = isTeacher() ? (int) (currentUser()['center_id'] ?? 0) : (int) ($_GET['id'] ?? 0);
if ($id === 0 || !centerInScope($id) || !(isTeacher() || hasPermission('centers.manage'))) {
    header('Location: ' . appBaseUrl() . '/modules/dashboard/index.php');
    exit;
}
$pdo = getDbConnection();
$name = (string) $pdo->query("SELECT name FROM centers WHERE id = $id")->fetchColumn();

[$success, $error] = handlePost(function (string $action) use ($pdo, $id, $name): string {
    if ($action === 'delete_class') {
        $classId = (int) ($_POST['class_id'] ?? 0);
        foreach (['students', 'tasks', 'syllabuses'] as $table) {
            if ($pdo->query("SELECT 1 FROM $table WHERE class_id = $classId LIMIT 1")->fetchColumn() !== false) {
                throw new RuntimeException('This class is in use, so it cannot be deleted.');
            }
        }
        $pdo->prepare('DELETE FROM classes WHERE id = ? AND center_id = ?')->execute([$classId, $id]);
        return 'Deleted.';
    }
    $off = array_diff(array_keys(SCHOOL_OPTIONS), array_filter((array) ($_POST['uses'] ?? []), 'is_string'));
    $pdo->prepare('UPDATE centers SET class_day = ?, class_time = ?, hidden_options = ?, rules = ? WHERE id = ?')
        ->execute([postedClassDays(), postText('class_time', 50) ?: null, $off ? implode(',', $off) : null, postText('rules', 5000) ?: null, $id]);
    logActivity('Changed the rules and options of the school: ' . $name, 'centers');
    schoolHidden($id, true);
    return 'Saved.';
});
$hidden = schoolHidden($id);
$school = $pdo->query("SELECT class_day, class_time FROM centers WHERE id = $id")->fetch();

pageStart(t('Rules and options'), '', $name, 'max-w-3xl');
alerts($success, $error);
?>
<form method="post" class="space-y-5">
    <?= csrfField() ?><input type="hidden" name="action" value="save">
    <section id="days" class="scroll-mt-24 space-y-4 <?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('When our school has class') ?></h2>
        <?php classDayBoxes($school['class_day']); ?>
        <label class="block text-sm font-medium"><?= t('Class time') ?><input name="class_time" maxlength="50" value="<?= e($school['class_time']) ?>" placeholder="<?= t('e.g. Friday 9 am, Monday 5 pm') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
    </section>
    <section class="<?= UI_CARD ?>">
        <label class="block text-lg font-bold text-slate-900"><?= t('Rules of our school') ?><textarea name="rules" rows="5" maxlength="5000" placeholder="<?= t('e.g. Class starts at 9 every Friday. Everyone brings a notebook.') ?>" class="mt-2 text-base font-normal <?= UI_INPUT ?>"><?= e(schoolRules($id)) ?></textarea></label>
        <p class="mt-1 text-sm text-slate-600"><?= t('Teachers and students of this school see the rules on their first page.') ?></p>
    </section>
    <section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('What our school does') ?></h2>
    <p class="mb-2 mt-1 text-sm text-slate-600"><?= t('Untick what your school does not need. It goes out of the pages; what was written before stays.') ?></p>
    <ul class="divide-y divide-slate-100">
        <?php foreach (SCHOOL_OPTIONS as $key => [$label, $hint]): ?>
            <li><label class="flex min-h-[56px] cursor-pointer items-center justify-between gap-4 py-2">
                <span><b class="block text-slate-900"><?= t($label) ?></b><span class="text-sm text-slate-600"><?= t($hint) ?></span></span>
                <input type="checkbox" name="uses[]" value="<?= $key ?>" class="h-6 w-6 shrink-0" <?= in_array($key, $hidden, true) ? '' : 'checked' ?>>
            </label></li>
        <?php endforeach; ?>
    </ul>
    </section>
    <button class="w-full sm:w-auto <?= UI_BTN ?>"><?= t('Save') ?></button>
</form>
<?php $own = $pdo->query("SELECT cl.id, cl.name, (SELECT COUNT(*) FROM students s WHERE s.class_id = cl.id) AS students FROM classes cl WHERE cl.center_id = $id ORDER BY cl.name")->fetchAll(); ?>
<?php if ($own): ?>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Classes our school wrote') ?></h2>
        <ul class="mt-2 divide-y divide-slate-100"><?php foreach ($own as $class): ?><li class="flex min-h-[56px] items-center justify-between gap-3 py-2"><span><b class="text-slate-900"><?= e($class['name']) ?></b> <span class="text-sm text-slate-600"><?= t('%s students', num($class['students'])) ?></span></span>
            <?php if (!$class['students']): ?><form method="post"><?= csrfField() ?><input type="hidden" name="action" value="delete_class"><input type="hidden" name="class_id" value="<?= (int) $class['id'] ?>"><button class="<?= UI_BTN_DANGER ?>"><?= t('Delete') ?></button></form><?php endif; ?></li><?php endforeach; ?></ul>
    </section>
<?php endif; ?>
<?php pageEnd(); ?>
