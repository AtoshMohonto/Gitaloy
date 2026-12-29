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

[$success, $error] = handlePost(function () use ($pdo, $id, $name): string {
    $off = array_diff(array_keys(SCHOOL_OPTIONS), array_filter((array) ($_POST['uses'] ?? []), 'is_string'));
    $pdo->prepare('UPDATE centers SET hidden_options = ?, rules = ? WHERE id = ?')->execute([$off ? implode(',', $off) : null, postText('rules', 5000) ?: null, $id]);
    logActivity('Changed the rules and options of the school: ' . $name, 'centers');
    schoolHidden($id, true);
    return 'Saved.';
});
$hidden = schoolHidden($id);

pageStart(t('Rules and options'), '', $name, 'max-w-3xl');
alerts($success, $error);
?>
<form method="post" class="space-y-5">
    <?= csrfField() ?><input type="hidden" name="action" value="save">
    <section class="<?= UI_CARD ?>">
        <label class="block text-lg font-bold text-slate-900"><?= t('Rules of our school') ?><textarea name="rules" rows="5" maxlength="5000" placeholder="<?= t('e.g. Class starts at 9 every Friday. Everyone brings a notebook.') ?>" class="mt-2 text-base font-normal <?= UI_INPUT ?>"><?= e(schoolRules($id)) ?></textarea></label>
        <p class="mt-1 text-sm text-slate-600"><?= t('Teachers and students of this school see the rules on their first page.') ?></p>
    </section>
    <section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('What our school does') ?></h2>
    <p class="mb-2 mt-1 text-sm text-slate-600"><?= t('Untick what your school does not need. It goes out of the pages; what was written before stays.') ?></p>    <ul class="divide-y divide-slate-100">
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
<?php pageEnd(); ?>
