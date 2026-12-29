<?php
/** Syllabus: what is taught, from which book, with which homework and how. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/syllabus_db.php';

requirePermission('syllabus.view');
requirePostPermission('syllabus.manage');
$canManage = hasPermission('syllabus.manage');
$self = appBaseUrl() . '/modules/syllabus/index.php';

[$success, $error] = handlePost(function (string $action) use ($self): string {
    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'state') {
        setLessonState($id, postText('state', 10));
        return 'Saved.';
    }
    if ($action === 'adapt') {
        header('Location: ' . $self . '?edit=' . adaptSyllabus($id) . '#form');
        exit;
    }
    if ($action === 'delete') {
        if (!deleteSyllabus($id)) {
            throw new RuntimeException('This lesson was not found.');
        }
        logActivity('Deleted syllabus #' . $id, 'syllabus');
        return 'Syllabus deleted.';
    }
    if ($action !== 'save') {
        throw new RuntimeException('Invalid request. Please refresh and try again.');
    }
    $data = [
        'title' => postText('title', 200), 'kind' => postText('kind', 100) ?: null, 'description' => postText('description', 5000) ?: null, 'book' => postText('book', 255) ?: null,
        'homework' => postText('homework', 2000) ?: null, 'method' => postText('method', 5000) ?: null, 'term' => postText('term', 50) ?: null,
        'class_id' => (int) ($_POST['class_id'] ?? 0) ?: null, 'year_id' => (int) ($_POST['year_id'] ?? 0) ?: activeYearId(),
    ];
    if ($data['title'] === '') {
        throw new RuntimeException('Syllabus title is required.');
    }
    if ($id > 0) {
        if (!(getSyllabuses(['id' => $id])[0]['can_edit'] ?? false)) {
            throw new RuntimeException('This lesson was not found.');
        }
        updateSyllabus($id, $data);
        logActivity('Updated syllabus: ' . $data['title'], 'syllabus');
        return 'Syllabus updated.';
    }
    createSyllabus($data, ...sharedScopeForNew((int) ($_POST['center_id'] ?? 0)));
    logActivity('Added syllabus: ' . $data['title'], 'syllabus');
    return 'Syllabus added.';
});

$edit = isset($_GET['edit']) && $canManage ? (getSyllabuses(['id' => (int) $_GET['edit']])[0] ?? null) : null;
if ($edit && !$edit['can_edit']) {
    $edit = null;
}
$value = fn(string $key): string => e($edit[$key] ?? '');
$years = getAcademicYears();
$filters = ['kind' => trim(is_string($_GET['kind'] ?? null) ? $_GET['kind'] : ''), 'year_id' => (int) ($_GET['year_id'] ?? activeYearId())];
$lessons = getSyllabuses($filters);
$kinds = lessonKinds();
$school = lessonSchool();

pageStart(t('Syllabus'), t('Daily work'), $school ? t('What your school teaches. Lessons from your organization can be changed to suit your school.') : t('What the schools teach: Gita, songs, prayers and more, with the book, the homework and the way of teaching.'));
alerts($success, $error);
?>
<?php if ($canManage): ?>
<details class="<?= UI_CARD ?>" id="form" <?= $edit || !$lessons || $error !== null ? 'open' : '' ?>>
    <summary class="min-h-[44px] cursor-pointer text-lg font-bold text-slate-900"><?= $edit ? t('Edit lesson') : t('Add lesson') ?></summary>
    <form method="post" action="<?= $self ?>" class="mt-3 grid gap-4 sm:grid-cols-2">
        <?= csrfField() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
        <label class="block text-sm font-medium"><?= t('Lesson *') ?><input name="title" required maxlength="200" value="<?= $value('title') ?>" placeholder="<?= t('e.g. Chapter 12, verses 1 to 10') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Kind (choose or write)') ?><input name="kind" maxlength="100" list="lesson-kinds" value="<?= $value('kind_name') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <datalist id="lesson-kinds"><?php foreach ($kinds as $kind): ?><option value="<?= e($kind) ?>"></option><?php endforeach; ?></datalist>
        <label class="block text-sm font-medium sm:col-span-2"><?= t('What the students will learn') ?><textarea name="description" rows="3" maxlength="5000" class="mt-1 <?= UI_INPUT ?>"><?= $value('description') ?></textarea></label>
        <label class="block text-sm font-medium"><?= t('Book') ?><input name="book" maxlength="255" value="<?= $value('book') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Homework') ?><textarea name="homework" rows="2" maxlength="2000" class="mt-1 <?= UI_INPUT ?>"><?= $value('homework') ?></textarea></label>
        <label class="block text-sm font-medium sm:col-span-2"><?= t('How to teach it') ?><textarea name="method" rows="3" maxlength="5000" class="mt-1 <?= UI_INPUT ?>"><?= $value('method') ?></textarea></label>
        <label class="block text-sm font-medium"><?= t('When (optional)') ?><input name="term" maxlength="50" value="<?= $value('term') ?>" placeholder="<?= t('e.g. January to March') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Year') ?><select name="year_id" class="mt-1 <?= UI_INPUT ?>"><?= options($years, $edit['year_id'] ?? activeYearId()) ?></select></label>
        <?php if (!$edit && !isTeacher()): ?>
            <label class="block text-sm font-medium"><?= t('For which school') ?><select name="center_id" class="mt-1 <?= UI_INPUT ?>"><?= options(getScopedCenters(), null, t('All schools')) ?></select></label>
        <?php endif; ?>
        <label class="block text-sm font-medium"><?= t('Class (optional)') ?><select name="class_id" class="mt-1 <?= UI_INPUT ?>"><?= options(array_map(fn($c) => ['id' => $c['id'], 'name' => t($c['name'])], getClasses()), $edit['class_id'] ?? null, t('Any class')) ?></select></label>
        <div class="flex gap-2 sm:col-span-2"><button class="<?= UI_BTN ?>"><?= t('Save') ?></button><?php if ($edit): ?><a href="<?= $self ?>" class="<?= UI_BTN_LIGHT ?>"><?= t('Cancel') ?></a><?php endif; ?></div>
    </form>
</details>
<?php endif; ?>

<section class="<?= UI_CARD ?>">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Lessons') ?> (<?= num(count($lessons)) ?>)</h2>
        <form method="get" class="flex w-full flex-wrap items-end gap-2 sm:w-auto">
            <label class="min-w-0 flex-1 text-sm font-medium sm:w-56"><?= t('Kind') ?><select name="kind" class="mt-1 <?= UI_INPUT ?>"><option value=""><?= t('All kinds') ?></option><?php foreach ($kinds as $kind): ?><option <?= $kind === $filters['kind'] ? 'selected' : '' ?>><?= e($kind) ?></option><?php endforeach; ?></select></label>
            <label class="text-sm font-medium"><?= t('Year') ?><select name="year_id" class="mt-1 <?= UI_INPUT ?>"><?= options($years, $filters['year_id']) ?></select></label>
            <button class="<?= UI_BTN_LIGHT ?>"><?= t('Show') ?></button>
        </form>
    </div>
    <?php if (!$lessons): ?><p class="mt-4 text-sm text-slate-500"><?= t('No lesson written down yet.') ?></p><?php endif; ?>
    <div class="mt-4 grid gap-3 md:grid-cols-2">
        <?php foreach ($lessons as $row): ?>
            <article class="rounded-xl border border-emerald-100 p-4 <?= $school && $row['state'] === 'skip' ? 'opacity-70' : '' ?>">
                <p class="text-xs font-semibold text-emerald-800"><?= e(implode(' · ', array_filter([$row['kind_name'], $row['term'], t($row['class_name'])]))) ?></p>
                <h3 class="font-bold text-slate-900"><?= e($row['title']) ?></h3>
                <?php if ($row['description']): ?><p class="mt-1 whitespace-pre-line text-sm text-slate-700"><?= e($row['description']) ?></p><?php endif; ?>
                <dl class="mt-2 space-y-1 text-sm text-slate-700">
                    <?php foreach (['book' => 'Book', 'homework' => 'Homework', 'method' => 'How to teach it'] as $key => $label): if ($row[$key]): ?><div><dt class="inline font-semibold"><?= t($label) ?>:</dt> <dd class="inline whitespace-pre-line"><?= e($row[$key]) ?></dd></div><?php endif; endforeach; ?>
                </dl>
                <p class="mt-2 text-xs text-slate-500"><?= $row['center_id'] !== null ? e($row['center_name']) . ($row['copied_from'] ? ' · ' . t('changed for this school') : '') : ($row['organization_id'] !== null ? t('For all schools of %s', $row['organization_name']) : t('For all schools')) ?></p>
                <?php if ($school && $canManage): ?>
                    <form method="post" class="mt-3"><?= csrfField() ?><input type="hidden" name="action" value="state"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                        <label class="block text-xs font-semibold text-slate-600"><?= t('In my school') ?><select name="state" onchange="this.form.submit()" class="mt-1 <?= UI_INPUT ?>"><?php foreach (LESSON_STATES as $key => $label): ?><option value="<?= $key ?>" <?= $key === $row['state'] ? 'selected' : '' ?>><?= t($label) ?></option><?php endforeach; ?></select></label>
                        <noscript><button class="mt-2 <?= UI_BTN_LIGHT ?>"><?= t('Save') ?></button></noscript></form>
                <?php elseif (!$school && ($row['schools_now'] || $row['schools_done'])): ?>
                    <p class="mt-2 text-sm font-semibold text-emerald-800"><?= t('%s schools are teaching it now, %s have finished', num($row['schools_now']), num($row['schools_done'])) ?></p>
                <?php endif; ?>
                <?php if ($canManage): ?>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <?php if ($row['can_edit']): ?>
                            <a href="<?= $self ?>?edit=<?= (int) $row['id'] ?>#form" class="<?= UI_BTN_LIGHT ?>"><?= t('Edit') ?></a>
                            <form method="post" onsubmit="return confirm(<?= tj('Delete this lesson?') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><button class="<?= UI_BTN_DANGER ?>"><?= t('Delete') ?></button></form>
                        <?php elseif ($school): ?>
                            <form method="post"><?= csrfField() ?><input type="hidden" name="action" value="adapt"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><button class="<?= UI_BTN_LIGHT ?>"><?= t('Change for my school') ?></button></form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php pageEnd(); ?>
