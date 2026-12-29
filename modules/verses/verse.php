<?php
/** One verse, the whole school: tap the names of those who can recite it. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/../../includes/verses.php';
require_once __DIR__ . '/../attendance/attendance_db.php';

requirePermission('verses.manage');
$centerId = (int) ($_GET['center_id'] ?? 0);
if (!centerInScope($centerId)) {
    header('Location: ' . appBaseUrl() . '/modules/verses/index.php');
    exit;
}
$chapter = chapterFrom($_GET['chapter'] ?? 1);
$verse = max(1, min(GITA_CHAPTERS[$chapter][2], (int) ($_GET['verse'] ?? 1)));
$students = getCenterStudents($centerId);

[$success, $error] = handlePost(function () use ($students, $chapter, $verse): string {
    $known = (array) ($_POST['known'] ?? []);
    foreach ($students as $student) {
        setVerseKnown((int) $student['id'], $chapter, $verse, isset($known[$student['id']]));
    }
    logActivity("Marked Gita verse $chapter.$verse", 'verses');
    return 'Verses saved.';
});

$stmt = getDbConnection()->prepare('SELECT sv.student_id FROM student_verses sv JOIN students s ON s.id = sv.student_id WHERE s.center_id = ? AND sv.chapter = ? AND sv.verse = ?');
$stmt->execute([$centerId, $chapter, $verse]);
$known = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
$go = fn(int $c, int $v): string => '?' . e(http_build_query(['center_id' => $centerId, 'chapter' => $c, 'verse' => $v]));

pageStart(t('Chapter %s, verse %s', num($chapter), num($verse)), chapterName($chapter), t('Tap the names of those who can recite this verse.'), 'max-w-4xl');
alerts($success, $error);
?>
<div class="flex flex-wrap justify-between gap-2">
    <a href="<?= appBaseUrl() ?>/modules/verses/index.php" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="arrow-left" class="h-4 w-4"></i><?= t('All students') ?></a>
    <span class="flex gap-2">
        <?php if ($verse > 1): ?><a href="<?= $go($chapter, $verse - 1) ?>" class="<?= UI_BTN_LIGHT ?>"><?= t('Verse %s', num($verse - 1)) ?></a><?php endif; ?>
        <?php if ($verse < GITA_CHAPTERS[$chapter][2]): ?><a href="<?= $go($chapter, $verse + 1) ?>" class="<?= UI_BTN_LIGHT ?>"><?= t('Verse %s', num($verse + 1)) ?></a><?php endif; ?>
    </span>
</div>
<form method="post" class="space-y-5">
    <?= csrfField() ?>
    <section class="<?= UI_CARD ?>">
        <?php if (!$students): ?><p class="text-sm text-slate-600"><?= t('This school has no active students yet.') ?></p><?php endif; ?>
        <ul class="grid gap-2 sm:grid-cols-2">
            <?php foreach ($students as $student): ?>
                <li><label class="flex min-h-[52px] cursor-pointer items-center gap-3 rounded-xl border border-emerald-200 px-3 py-2 has-[:checked]:border-emerald-700 has-[:checked]:bg-emerald-50"><input type="checkbox" name="known[<?= (int) $student['id'] ?>]" value="1" class="h-6 w-6 shrink-0" <?= isset($known[$student['id']]) ? 'checked' : '' ?>><span class="min-w-0"><span class="block truncate font-semibold text-slate-900"><?= e($student['name']) ?></span><span class="block truncate text-xs text-slate-600"><?= e(implode(' · ', array_filter([$student['student_id'], $student['para']]))) ?></span></span></label></li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php if ($students): ?><div class="save-bar sticky bottom-20 z-10 flex items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-white p-3 shadow-lg lg:bottom-4"><p class="text-sm font-semibold text-slate-800"><?= t('%s of %s students know it', num(count($known)), num(count($students))) ?></p><button class="<?= UI_BTN ?>"><?= t('Save') ?></button></div><?php endif; ?>
</form>
<?php pageEnd(); ?>