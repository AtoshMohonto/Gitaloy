<?php
/** One student, one chapter: tap the verses the student knows by heart. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/../../includes/verses.php';
require_once __DIR__ . '/../students/student_db.php';

requirePermission('progress.view');
requirePostPermission('verses.manage');
$student = getStudentById((int) ($_GET['id'] ?? 0));
if (!$student) {
    header('Location: ' . appBaseUrl() . '/modules/verses/index.php');
    exit;
}
$id = (int) $student['id'];
$canWrite = hasPermission('verses.manage');
$counts = versesByChapter($id);
// Opens the chapter the student is learning now unless one was chosen.
$chapter = isset($_GET['chapter']) ? chapterFrom($_GET['chapter']) : (int) (array_key_last($counts) ?? 1);

[$success, $error] = handlePost(function () use ($id, $chapter, $student): string {
    saveChapterVerses($id, $chapter, (array) ($_POST['known'] ?? []));
    logActivity('Updated Gita verses of ' . $student['name'], 'verses');
    return 'Verses saved.';
});
$counts = versesByChapter($id);
$known = versesKnown($id, $chapter);
$total = GITA_CHAPTERS[$chapter][2];
$self = appBaseUrl() . '/modules/verses/student.php?id=' . $id;

pageStart($student['name'], t('Gita verses'), t('%s of 700 verses known by heart', num(array_sum($counts))), 'max-w-4xl');
alerts($success, $error);
?>
<div class="flex flex-wrap gap-2">
    <a href="<?= appBaseUrl() ?>/modules/verses/index.php" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="arrow-left" class="h-4 w-4"></i><?= t('All students') ?></a>
    <a href="<?= appBaseUrl() ?>/modules/students/view.php?id=<?= $id ?>" class="<?= UI_BTN_LIGHT ?>"><?= t('Profile') ?></a>
</div>
<form method="get" class="<?= UI_CARD ?>">
    <input type="hidden" name="id" value="<?= $id ?>">
    <label class="block text-sm font-medium"><?= t('Chapter') ?><select name="chapter" onchange="this.form.submit()" class="mt-1 <?= UI_INPUT ?>"><?php foreach (GITA_CHAPTERS as $n => [, , $verses]): ?><option value="<?= $n ?>" <?= $n === $chapter ? 'selected' : '' ?>><?= num($n) ?>. <?= e(chapterName($n)) ?> (<?= num($counts[$n] ?? 0) ?>/<?= num($verses) ?>)</option><?php endforeach; ?></select></label>
    <noscript><button class="mt-2 <?= UI_BTN_LIGHT ?>"><?= t('Open') ?></button></noscript>
</form>
<form method="post" action="<?= $self ?>&amp;chapter=<?= $chapter ?>" id="verse-form">
    <?= csrfField() ?>
    <fieldset <?= $canWrite ? '' : 'disabled' ?> class="space-y-5">
        <section class="<?= UI_CARD ?>">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-bold text-slate-900"><?= num($chapter) ?>. <?= e(chapterName($chapter)) ?></h2>
                <?php if ($canWrite): ?><div class="flex gap-2"><button type="button" data-all="1" class="<?= UI_BTN_LIGHT ?>"><?= t('Whole chapter') ?></button><button type="button" data-all="0" class="<?= UI_BTN_LIGHT ?>"><?= t('None') ?></button></div><?php endif; ?>
            </div>
            <?php if ($canWrite): ?><p class="mt-1 text-sm text-slate-600"><?= t('Tap a number when the student can recite that verse.') ?></p><?php endif; ?>
            <div class="mt-4 grid grid-cols-6 gap-2 sm:grid-cols-10">
                <?php for ($verse = 1; $verse <= $total; $verse++): ?>
                    <label class="cursor-pointer" <?= isset($known[$verse]) ? 'title="' . dateText($known[$verse]) . '"' : '' ?>><input type="checkbox" name="known[]" value="<?= $verse ?>" class="peer sr-only" <?= isset($known[$verse]) ? 'checked' : '' ?>><span class="grid h-12 place-items-center rounded-xl border-2 border-slate-300 text-base font-bold text-slate-700 peer-checked:border-emerald-700 peer-checked:bg-emerald-700 peer-checked:text-white peer-focus-visible:ring-4 peer-focus-visible:ring-emerald-300"><?= num($verse) ?></span></label>
                <?php endfor; ?>
            </div>
        </section>
        <?php if ($canWrite): ?>
            <div class="save-bar sticky bottom-20 z-10 flex items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-white p-3 shadow-lg lg:bottom-4">
                <p class="text-sm font-semibold text-slate-800"><span id="verse-count" class="text-lg font-extrabold text-emerald-800"><?= count($known) ?></span> / <?= $total ?> <?= t('verses') ?></p>
                <button class="<?= UI_BTN ?>"><?= t('Save') ?></button>
            </div>
        <?php endif; ?>
    </fieldset>
</form>
<section class="<?= UI_CARD ?>">
    <h2 class="mb-3 text-lg font-bold text-slate-900"><?= t('All 18 chapters') ?></h2>
    <?php chapterBars($counts, fn(int $n): string => $self . '&chapter=' . $n); ?>
</section>
<script>
(function () {
    var boxes = document.querySelectorAll('#verse-form input[name="known[]"]');
    var count = document.getElementById('verse-count');
    function update() { if (count) count.textContent = document.querySelectorAll('#verse-form input[name="known[]"]:checked').length; }
    boxes.forEach(function (box) { box.addEventListener('change', update); });
    document.querySelectorAll('[data-all]').forEach(function (button) {
        button.addEventListener('click', function () {
            boxes.forEach(function (box) { box.checked = button.getAttribute('data-all') === '1'; });
            update();
        });
    });
})();
</script>
<?php pageEnd(); ?>