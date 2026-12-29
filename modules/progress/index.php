<?php
/** Attendance and marks of every student this year, by class, village or para. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';

requirePermission('progress.view');
$pdo = getDbConnection();
$yearId = activeYearId();
$centers = getScopedCenters();
$centerId = (int) ($_GET['center_id'] ?? 0);
$groups = ['para' => ['By para', "COALESCE(s.para, '')"], 'village' => ['By village', "COALESCE(v.name, '')"], 'class' => ['By class', "COALESCE(cl.name, '')"]];
$group = isset($groups[$_GET['group'] ?? '']) ? $_GET['group'] : 'para';
$showFees = hasPermission('fees.view') && schoolUses('fees');
$showMarks = schoolUses('tasks');

$where = "s.status = 'Active' AND " . getStudentScopeFilter('s') . ($centerId ? " AND s.center_id = $centerId" : '');

// One small query per subject, joined in PHP: much faster than one large join when there are many schools.
$sessionScope = centerScopeSql('ss.center_id') . ($centerId ? " AND ss.center_id = $centerId" : '');
$byStudent = fn(string $sql): array => $pdo->query($sql)->fetchAll(PDO::FETCH_UNIQUE);
$attendance = $byStudent("SELECT a.student_id, SUM(a.status = 'Present') AS present, COUNT(*) AS total
    FROM attendance a JOIN sessions ss ON ss.id = a.session_id WHERE ss.year_id = $yearId AND $sessionScope GROUP BY a.student_id");
$marks = $byStudent("SELECT tr.student_id, SUM(tr.obtained_marks) AS got, SUM(IF(tr.obtained_marks IS NULL, 0, t.total_marks)) AS possible
    FROM task_results tr JOIN tasks t ON t.id = tr.task_id WHERE t.year_id = $yearId GROUP BY tr.student_id");
$dues = $showFees ? $byStudent("SELECT f.student_id, SUM(f.amount - f.paid_amount) AS due FROM fees f WHERE f.year_id = $yearId GROUP BY f.student_id") : [];

$summary = [];
$labels = $pdo->query("SELECT s.id, {$groups[$group][1]} AS label FROM students s
    LEFT JOIN classes cl ON cl.id = s.class_id LEFT JOIN villages v ON v.id = s.village_id WHERE $where");
foreach ($labels as ['id' => $id, 'label' => $label]) {
    $sum = &$summary[$label];
    $sum ??= ['label' => (string) $label, 'students' => 0, 'present' => 0, 'total' => 0, 'got' => 0, 'possible' => 0, 'due' => 0];
    $sum['students']++;
    $sum['present'] += $attendance[$id]['present'] ?? 0;
    $sum['total'] += $attendance[$id]['total'] ?? 0;
    $sum['got'] += $marks[$id]['got'] ?? 0;
    $sum['possible'] += $marks[$id]['possible'] ?? 0;
    $sum['due'] += $dues[$id]['due'] ?? 0;
    unset($sum);
}
ksort($summary);
foreach ($summary as &$sum) {
    $sum['attendance'] = $sum['total'] > 0 ? $sum['present'] / $sum['total'] * 100 : null;
    $sum['marks'] = $sum['possible'] > 0 ? $sum['got'] / $sum['possible'] * 100 : null;
}
unset($sum);

$perPage = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$rows = $pdo->query("SELECT s.id, s.name, s.student_id, s.para, cl.name AS class_name FROM students s
    LEFT JOIN classes cl ON cl.id = s.class_id WHERE $where ORDER BY s.name, s.id LIMIT " . ($perPage + 1) . ' OFFSET ' . ($page - 1) * $perPage)->fetchAll();
foreach ($rows as &$row) {
    $row += ($attendance[$row['id']] ?? ['present' => 0, 'total' => 0]) + ($marks[$row['id']] ?? ['got' => null, 'possible' => 0]) + ($dues[$row['id']] ?? ['due' => 0]);
}
unset($row);
$hasNext = count($rows) > $perPage;
$rows = array_slice($rows, 0, $perPage);
$percent = fn($value): string => $value === null ? '—' : num(round((float) $value)) . '%';
$link = fn(array $change): string => '?' . e(http_build_query(array_filter(array_merge(['group' => $group, 'center_id' => $centerId], $change))));

pageStart(t('Progress'), t('Daily work'), t('How regularly children come, and how well they are learning this year.'));
?>
<div class="flex flex-wrap gap-2">
    <?php foreach ($groups as $key => [$label]): ?><a href="<?= $link(['group' => $key]) ?>" class="<?= $key === $group ? UI_BTN : UI_BTN_LIGHT ?>" <?= $key === $group ? 'aria-current="true"' : '' ?>><?= t($label) ?></a><?php endforeach; ?>
    <?php if (count($centers) > 1): ?><form method="get"><input type="hidden" name="group" value="<?= $group ?>"><select name="center_id" onchange="this.form.submit()" aria-label="<?= t('School') ?>" class="<?= UI_INPUT ?>"><?= options($centers, $centerId ?: null, t('All schools')) ?></select></form><?php endif; ?>
</div>
<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Summary') ?></h2>
    <?php if (!$summary): ?><p class="mt-3 text-sm text-slate-500"><?= t('No students yet.') ?></p><?php endif; ?>
    <ul class="mt-3 space-y-4">
        <?php foreach ($summary as $row): ?>
            <li>
                <p class="flex flex-wrap items-baseline justify-between gap-x-3"><b class="text-slate-900"><?= e($row['label'] !== '' ? t($row['label']) : t('Not written')) ?></b><span class="text-sm text-slate-600"><?= t('%s students', num($row['students'])) ?><?= $showFees && $row['due'] > 0 ? ' · ' . t('Due ৳ %s', money($row['due'])) : '' ?></span></p>
                <?php foreach (['attendance' => 'Attendance'] + ($showMarks ? ['marks' => 'Marks'] : []) as $key => $label): ?>
                    <div class="mt-1.5 flex items-center gap-3 text-sm"><span class="w-20 shrink-0 text-slate-600"><?= t($label) ?></span><span class="h-2 flex-1 rounded bg-slate-100"><span class="block h-2 rounded bg-emerald-600" style="width:<?= min(100, round((float) $row[$key])) ?>%"></span></span><span class="w-12 shrink-0 text-right font-semibold"><?= $percent($row[$key]) ?></span></div>
                <?php endforeach; ?>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Each student') ?></h2>
    <ul class="mt-2 divide-y divide-slate-100">
        <?php foreach ($rows as $row): ?>
            <li><a href="<?= appBaseUrl() ?>/modules/students/view.php?id=<?= (int) $row['id'] ?>" class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg py-3 hover:bg-emerald-50">
                <span class="min-w-0 flex-1 basis-52"><span class="block truncate font-semibold text-slate-900"><?= e($row['name']) ?></span><span class="block truncate text-xs text-slate-600"><?= e(implode(' · ', array_filter([$row['student_id'], $row['class_name'] ? t($row['class_name']) : '', $row['para']]))) ?></span></span>
                <span class="text-sm"><?= t('Attendance') ?> <b><?= $percent($row['total'] > 0 ? $row['present'] / $row['total'] * 100 : null) ?></b> <span class="text-slate-500">(<?= num($row['present']) ?>/<?= num($row['total']) ?>)</span></span>
                <?php if ($showMarks): ?><span class="text-sm"><?= t('Marks') ?> <b><?= $percent($row['possible'] > 0 ? $row['got'] / $row['possible'] * 100 : null) ?></b></span><?php endif; ?>
                <?php if ($showFees && $row['due'] > 0): ?><span class="text-sm text-amber-800"><?= t('Due ৳ %s', money($row['due'])) ?></span><?php endif; ?>
            </a></li>
        <?php endforeach; ?>
    </ul>
    <?php if ($page > 1 || $hasNext): ?><nav class="mt-4 flex justify-between" aria-label="<?= t('Pages') ?>"><?php if ($page > 1): ?><a class="<?= UI_BTN_LIGHT ?>" href="<?= $link(['page' => $page - 1]) ?>"><?= t('Previous') ?></a><?php else: ?><span></span><?php endif; ?><?php if ($hasNext): ?><a class="<?= UI_BTN_LIGHT ?>" href="<?= $link(['page' => $page + 1]) ?>"><?= t('Next') ?></a><?php endif; ?></nav><?php endif; ?>
</section>
<?php pageEnd(); ?>
