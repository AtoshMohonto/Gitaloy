<?php
/** How many Gita verses each student knows by heart. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/../../includes/verses.php';

requirePermission('progress.view');
$pdo = getDbConnection();
$centers = getScopedCenters();
$centerId = (int) ($_GET['center_id'] ?? 0);
$search = trim((string) ($_GET['q'] ?? ''));
$perPage = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = "s.status = 'Active' AND " . getStudentScopeFilter('s') . ($centerId ? " AND s.center_id = $centerId" : '');
$params = [];
if ($search !== '') {
    $where .= ' AND (s.name LIKE ? OR s.student_id LIKE ?)';
    $params = ["%$search%", "%$search%"];
}
$stmt = $pdo->prepare("SELECT s.id, s.name, s.student_id, s.para, c.name AS center_name,
        (SELECT COUNT(*) FROM student_verses sv WHERE sv.student_id = s.id) AS known,
        (SELECT MAX(sv.known_on) FROM student_verses sv WHERE sv.student_id = s.id) AS last_on
    FROM students s JOIN centers c ON c.id = s.center_id WHERE $where
    ORDER BY known DESC, s.name, s.id LIMIT " . ($perPage + 1) . ' OFFSET ' . ($page - 1) * $perPage);
$stmt->execute($params);
$rows = $stmt->fetchAll();
$hasNext = count($rows) > $perPage;
$rows = array_slice($rows, 0, $perPage);

$counts = $pdo->prepare("SELECT sv.chapter, sv.verse, COUNT(*) AS students FROM student_verses sv JOIN students s ON s.id = sv.student_id
    WHERE $where GROUP BY sv.chapter, sv.verse ORDER BY students DESC, sv.chapter, sv.verse LIMIT 8");
$counts->execute($params);
$popular = $counts->fetchAll();
$url = appBaseUrl() . '/modules/verses';
$link = fn(int $to): string => '?' . e(http_build_query(array_filter(['q' => $search, 'center_id' => $centerId, 'page' => $to])));

pageStart(t('Gita verses'), t('Daily work'), t('Which verses each student knows by heart, out of 700 in 18 chapters.'));
?>
<?php if (hasPermission('verses.manage') && $centers): ?>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Hear one verse from everyone') ?></h2>
        <p class="mt-1 text-sm text-slate-600"><?= t('Choose the verse of the day, then tap the names of those who can recite it.') ?></p>
        <form method="get" action="<?= $url ?>/verse.php" class="mt-3 flex flex-wrap items-end gap-3">
            <?php if (count($centers) > 1): ?><label class="block w-full text-sm font-medium sm:w-64"><?= t('School') ?><select name="center_id" required class="mt-1 <?= UI_INPUT ?>"><?= options($centers, $centerId ?: null, t('Select')) ?></select></label><?php else: ?><input type="hidden" name="center_id" value="<?= (int) $centers[0]['id'] ?>"><?php endif; ?>
            <label class="block flex-1 text-sm font-medium sm:max-w-xs"><?= t('Chapter') ?><select name="chapter" class="mt-1 <?= UI_INPUT ?>"><?php foreach (GITA_CHAPTERS as $n => $chapter): ?><option value="<?= $n ?>"><?= num($n) ?>. <?= e(chapterName($n)) ?></option><?php endforeach; ?></select></label>
            <label class="block w-24 text-sm font-medium"><?= t('Verse') ?><input type="number" name="verse" min="1" max="78" required value="1" inputmode="numeric" class="mt-1 <?= UI_INPUT ?>"></label>
            <button class="<?= UI_BTN ?>"><?= t('Open') ?></button>
        </form>
    </section>
<?php endif; ?>

<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Each student') ?></h2>
    <form method="get" class="mt-3 flex flex-wrap gap-2">
        <input type="search" name="q" value="<?= e($search) ?>" placeholder="<?= t('Student name or ID') ?>" aria-label="<?= t('Student name or ID') ?>" class="<?= UI_INPUT ?> sm:!w-64">
        <?php if (count($centers) > 1): ?><select name="center_id" aria-label="<?= t('School') ?>" class="<?= UI_INPUT ?> sm:!w-64"><?= options($centers, $centerId ?: null, t('All schools')) ?></select><?php endif; ?>
        <button class="<?= UI_BTN_LIGHT ?>"><?= t('Search') ?></button>
    </form>
    <?php if (!$rows): ?><p class="mt-4 text-sm text-slate-500"><?= t('No students found.') ?></p><?php endif; ?>
    <ul class="mt-3 divide-y divide-slate-100">
        <?php foreach ($rows as $row): ?>
            <li><a href="<?= $url ?>/student.php?id=<?= (int) $row['id'] ?>" class="block rounded-lg py-3 hover:bg-emerald-50">
                <span class="flex items-baseline justify-between gap-3"><span class="min-w-0 truncate font-semibold text-slate-900"><?= e($row['name']) ?></span><span class="shrink-0 text-sm"><?= t('%s verses', '<b>' . num($row['known']) . '</b>') ?></span></span>
                <span class="block truncate text-xs text-slate-600"><?= e(implode(' · ', array_filter([$row['student_id'], $row['para'], count($centers) > 1 ? $row['center_name'] : '', $row['last_on'] ? t('Last verse on %s', dateText($row['last_on'])) : '']))) ?></span>
                <span class="mt-1.5 block h-2 rounded bg-slate-100"><span class="block h-2 rounded bg-emerald-600" style="width:<?= round($row['known'] / GITA_VERSES * 100, 1) ?>%"></span></span>
            </a></li>
        <?php endforeach; ?>
    </ul>
    <?php if ($page > 1 || $hasNext): ?><nav class="mt-4 flex justify-between" aria-label="<?= t('Pages') ?>"><?php if ($page > 1): ?><a class="<?= UI_BTN_LIGHT ?>" href="<?= $link($page - 1) ?>"><?= t('Previous') ?></a><?php else: ?><span></span><?php endif; ?><?php if ($hasNext): ?><a class="<?= UI_BTN_LIGHT ?>" href="<?= $link($page + 1) ?>"><?= t('Next') ?></a><?php endif; ?></nav><?php endif; ?>
</section>

<?php if ($popular): ?>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Verses most students know') ?></h2>
        <ul class="mt-3 flex flex-wrap gap-2 text-sm"><?php foreach ($popular as $row): ?><li class="rounded-lg bg-emerald-50 px-3 py-2 text-emerald-900"><b><?= num($row['chapter']) ?>.<?= num($row['verse']) ?></b> · <?= t('%s students', num($row['students'])) ?></li><?php endforeach; ?></ul>
    </section>
<?php endif; ?>
<?php pageEnd(); ?>