<?php
/** Students in order of merit: who comes regularly, who is learning well and who needs help. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/performance_db.php';

requirePermission('performance.view');
[$from, $to, $period] = performancePeriod((string) ($_GET['period'] ?? ''));
$centers = getScopedCenters();
$centerId = centerInScope((int) ($_GET['center_id'] ?? 0)) ? (int) $_GET['center_id'] : 0;
$sort = isset(RANKING_SORTS[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'score';
$show = isset(RANKING_GROUPS[$_GET['show'] ?? '']) ? $_GET['show'] : 'all';

$ranked = rankStudents(studentScores($from, $to, $centerId), $sort);
$counts = [];
foreach (RANKING_GROUPS as $key => $label) {
    $counts[$key] = count(array_filter($ranked, fn($row) => inRankingGroup($row, $key)));
}
$rows = array_values(array_filter($ranked, fn($row) => inRankingGroup($row, $show)));
$perPage = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$pages = max(1, (int) ceil(count($rows) / $perPage));
$rows = array_slice($rows, ($page - 1) * $perPage, $perPage);

$link = fn(array $change): string => '?' . e(http_build_query(array_filter(array_merge(['show' => $show, 'sort' => $sort, 'period' => $period, 'center_id' => $centerId], $change))));
$percent = fn(?float $value): string => $value === null ? '—' : num(round($value)) . '%';

pageStart(t('Student ranking'), '', t('Out of 100: attendance 40, homework 20, marks 20, new verses 20. What a school does not use is left out.'));
?>
<form method="get" class="no-print grid gap-3 sm:grid-cols-4 sm:items-end">
    <input type="hidden" name="show" value="<?= $show ?>">
    <?php if (count($centers) > 1): ?><label class="block text-sm font-medium"><?= t('School') ?><select name="center_id" class="mt-1 <?= UI_INPUT ?>"><?= options($centers, $centerId ?: null, t('All schools')) ?></select></label><?php endif; ?>
    <label class="block text-sm font-medium"><?= t('Time') ?><select name="period" class="mt-1 <?= UI_INPUT ?>"><?php foreach (PERFORMANCE_PERIODS as $key => $label): ?><option value="<?= $key ?>" <?= $key === $period ? 'selected' : '' ?>><?= t($label) ?></option><?php endforeach; ?></select></label>
    <label class="block text-sm font-medium"><?= t('Order by') ?><select name="sort" class="mt-1 <?= UI_INPUT ?>"><?php foreach (RANKING_SORTS as $key => $label): ?><option value="<?= $key ?>" <?= $key === $sort ? 'selected' : '' ?>><?= t($label) ?></option><?php endforeach; ?></select></label>
    <button class="<?= UI_BTN_LIGHT ?>"><?= t('Show') ?></button>
</form>
<nav class="no-print flex flex-wrap gap-2" aria-label="<?= t('Which students') ?>">
    <?php foreach (RANKING_GROUPS as $key => $label): ?><a href="<?= $link(['show' => $key]) ?>" <?= $key === $show ? 'aria-current="true"' : '' ?> class="<?= $key === $show ? UI_BTN : UI_BTN_LIGHT ?>"><?= t($label) ?> (<?= num($counts[$key]) ?>)</a><?php endforeach; ?>
    <button type="button" onclick="window.print()" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="printer" class="h-4 w-4"></i><?= t('Print') ?></button>
</nav>
<?php if ($show === 'regular' || $show === 'good' || $show === 'help'): ?><p class="text-sm text-slate-600"><?= t(['regular' => 'Came to at least 80% of the classes, with 3 or more classes held.', 'good' => 'Regular, and 75 or more out of 100.', 'help' => 'Came to less than half of the classes, or got less than 40.'][$show]) ?></p><?php endif; ?>

<section class="<?= UI_CARD ?>">
    <?php if (!$rows): ?><p class="text-sm text-slate-500"><?= t('No student here in this time.') ?></p><?php endif; ?>
    <ol class="divide-y divide-slate-100">
        <?php foreach ($rows as $row): ?>
            <li class="flex items-start gap-3 py-3">
                <span class="grid h-10 min-w-[2.5rem] shrink-0 place-items-center rounded-full px-1 font-bold <?= $row['rank'] !== null && $row['rank'] <= 3 ? 'bg-amber-400 text-[#022c22]' : 'bg-emerald-100 text-emerald-900' ?>"><?= $row['rank'] === null ? '—' : num($row['rank']) ?></span>
                <span class="min-w-0 flex-1">
                    <?php if (hasPermission('students.view')): ?><a href="<?= appBaseUrl() ?>/modules/students/view.php?id=<?= (int) $row['id'] ?>" class="block truncate py-2 font-bold text-emerald-800 hover:underline"><?= e($row['name']) ?></a><?php else: ?><b class="block truncate text-slate-900"><?= e($row['name']) ?></b><?php endif; ?>
                    <span class="block text-xs text-slate-600"><?= e(implode(' · ', array_filter([$row['student_id'], $row['para'], count($centers) > 1 ? $row['center_name'] : '']))) ?></span>
                    <span class="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-sm text-slate-700">
                        <span><?= t('Attendance') ?> <b><?= $percent($row['attendance']) ?></b></span>
                        <?php if ($row['homework'] !== null): ?><span><?= t('Homework') ?> <b><?= $percent($row['homework']) ?></b></span><?php endif; ?>
                        <?php if ($row['marks'] !== null): ?><span><?= t('Marks') ?> <b><?= $percent($row['marks']) ?></b></span><?php endif; ?>
                        <?php if ($row['verses'] !== null): ?><span><?= t('New verses') ?> <b><?= num($row['verses']) ?></b></span><?php endif; ?>
                    </span>
                </span>
                <span class="shrink-0 text-right"><b class="block text-xl text-slate-900"><?= $row['score'] === null ? '—' : num(round($row['score'])) ?></b><?php if (inRankingGroup($row, 'good')): ?><span class="text-xs font-semibold text-emerald-800"><?= t('Regular and good') ?></span><?php elseif (inRankingGroup($row, 'regular')): ?><span class="text-xs font-semibold text-emerald-800"><?= t('Regular') ?></span><?php endif; ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php if ($pages > 1): ?><nav class="no-print mt-4 flex justify-between gap-2" aria-label="<?= t('Pages') ?>"><?php if ($page > 1): ?><a class="<?= UI_BTN_LIGHT ?>" href="<?= $link(['page' => $page - 1]) ?>"><?= t('Previous') ?></a><?php else: ?><span></span><?php endif; ?><?php if ($page < $pages): ?><a class="<?= UI_BTN_LIGHT ?>" href="<?= $link(['page' => $page + 1]) ?>"><?= t('Next') ?></a><?php endif; ?></nav><?php endif; ?>
</section>
<?php pageEnd(); ?>
