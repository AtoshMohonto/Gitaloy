<?php
/** One Gita school in detail: attendance by month and by student, verses, money, instruments, inspections. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/../../includes/verses.php';
require_once __DIR__ . '/performance_db.php';

requirePermission('performance.view');
$id = (int) ($_GET['id'] ?? 0);
[$from, $to, $period] = performancePeriod((string) ($_GET['period'] ?? ''));
$school = centerInScope($id) ? (schoolPerformance($from, $to, $id)[$id] ?? null) : null;
if (!$school) {
    header('Location: ' . appBaseUrl() . '/modules/performance/index.php');
    exit;
}
$pdo = getDbConnection();
$base = appBaseUrl();
$months = monthlyAttendance($id, date('Y-m-01', strtotime($to . ' -11 months')), $to);

$stmt = $pdo->prepare("SELECT s.id, s.name, s.student_id, s.para,
        (SELECT COUNT(*) FROM student_verses sv WHERE sv.student_id = s.id) AS verses,
        COALESCE(x.present, 0) AS present, COALESCE(x.total, 0) AS total
    FROM students s
    LEFT JOIN (SELECT a.student_id, SUM(a.status = 'Present') AS present, COUNT(*) AS total FROM attendance a JOIN sessions ss ON ss.id = a.session_id
               WHERE ss.center_id = ? AND ss.session_date BETWEEN ? AND ? GROUP BY a.student_id) x ON x.student_id = s.id
    WHERE s.center_id = ? AND s.status = 'Active' ORDER BY x.present / NULLIF(x.total, 0) DESC, s.name LIMIT 500");
$stmt->execute([$id, $from, $to, $id]);
$students = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT sv.chapter, COUNT(*) FROM student_verses sv JOIN students s ON s.id = sv.student_id WHERE s.center_id = ? AND s.status = 'Active' GROUP BY sv.chapter ORDER BY sv.chapter");
$stmt->execute([$id]);
$chapters = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$links = [
    [true, "modules/performance/students.php?center_id=$id&period=$period", 'trophy', 'Student ranking'],
    [hasPermission('donations.view'), "modules/finance/index.php?account=c$id", 'wallet', 'Income & spending'],
    [hasPermission('attendance.view'), "modules/attendance/index.php?center_id=$id", 'calendar-check', 'Attendance'],
    [hasPermission('progress.view'), "modules/verses/index.php?center_id=$id", 'scroll-text', 'Gita verses'],
    [hasPermission('instruments.view'), "modules/instruments/index.php?center_id=$id", 'music', 'Instruments'],
    [hasPermission('inspections.view'), "modules/inspections/index.php?center_id=$id", 'clipboard-check', 'Inspections'],
];

pageStart($school['name'], $school['organization_name'] ?: t('Independent school'), implode(' · ', array_filter([$school['village_name'], $school['teachers'] ?: t('No teacher yet')])));
?>
<div class="no-print flex flex-wrap gap-2">
    <a href="<?= $base ?>/modules/performance/index.php" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="arrow-left" class="h-4 w-4"></i><?= t('Performance') ?></a>
    <?php foreach (PERFORMANCE_PERIODS as $key => $label): ?><a href="?id=<?= $id ?>&amp;period=<?= $key ?>" class="<?= $key === $period ? UI_BTN : UI_BTN_LIGHT ?>"><?= t($label) ?></a><?php endforeach; ?>
</div>
<section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <?php statCard(t('Attendance'), $school['attendance'] === null ? '—' : num(round($school['attendance'])) . '%', 'calendar-check', t('%s classes held', num($school['classes']))); ?>
    <?php statCard(t('Verses for each student'), $school['verses_each'] === null ? '—' : num($school['verses_each'], 1), 'scroll-text', t('%s new in this time', num($school['new_verses']))); ?>
    <?php statCard(t('Inspection'), $school['rating'] === null ? '—' : t('%s of 5', num((float) $school['rating'], 1)), 'clipboard-check', t('%s visits', num($school['visits']))); ?>
    <?php if (hasPermission('donations.view')) { statCard(t('Money in'), '৳ ' . money($school['income']), 'wallet', t('Spent ৳ %s', money($school['spent']))); } ?>
</section>
<div class="no-print flex flex-wrap gap-2"><?php foreach ($links as [$show, $path, $icon, $label]): if ($show): ?><a href="<?= $base ?>/<?= e($path) ?>" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="<?= $icon ?>" class="h-4 w-4"></i><?= t($label) ?></a><?php endif; endforeach; ?></div>
<div class="grid gap-5 lg:grid-cols-2 lg:items-start">
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Attendance by month') ?></h2>
        <?php if (!$months): ?><p class="mt-3 text-sm text-slate-500"><?= t('No class has been held yet.') ?></p><?php endif; ?>
        <?php foreach ($months as $month => $row): $rate = $row['marked'] > 0 ? $row['present'] / $row['marked'] * 100 : null; performanceBar(monthText($month), $rate, $rate === null ? '—' : num(round($rate)) . '%'); endforeach; ?>
    </section>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Verses by chapter') ?></h2>
        <?php if (!$chapters): ?><p class="mt-3 text-sm text-slate-500"><?= t('No verse has been marked yet.') ?></p><?php endif; ?>
        <ul class="mt-2 divide-y divide-slate-100 text-sm"><?php foreach ($chapters as $chapter => $n): ?><li class="flex justify-between gap-3 py-2"><span><?= num($chapter) ?>. <?= e(chapterName((int) $chapter)) ?></span><b><?= num($n) ?></b></li><?php endforeach; ?></ul>
    </section>
</div>
<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Each student') ?> (<?= num($school['students']) ?>)</h2>
    <?php if (!$students): ?><p class="mt-3 text-sm text-slate-500"><?= t('No students yet.') ?></p><?php else: ?>
        <div class="mt-2 overflow-x-auto"><table class="w-full text-left text-sm">
            <thead><tr class="border-b border-emerald-100 text-xs text-slate-600"><th class="py-3 pr-3"><?= t('Student') ?></th><th class="px-3 py-3 text-right"><?= t('Present') ?></th><th class="px-3 py-3 text-right"><?= t('Absent') ?></th><th class="px-3 py-3 text-right"><?= t('Attendance') ?></th><th class="py-3 pl-3 text-right"><?= t('Verses known') ?></th></tr></thead>
            <tbody class="divide-y divide-slate-100"><?php foreach ($students as $row): ?><tr>
                <td class="py-3 pr-3 font-semibold"><?php if (hasPermission('students.view')): ?><a href="<?= $base ?>/modules/students/view.php?id=<?= (int) $row['id'] ?>" class="text-emerald-800 hover:underline"><?= e($row['name']) ?></a><?php else: ?><?= e($row['name']) ?><?php endif; ?></td>
                <td class="px-3 py-3 text-right"><?= num($row['present']) ?></td><td class="px-3 py-3 text-right"><?= num($row['total'] - $row['present']) ?></td>
                <td class="px-3 py-3 text-right font-semibold"><?= $row['total'] > 0 ? num(round($row['present'] / $row['total'] * 100)) . '%' : '—' ?></td><td class="py-3 pl-3 text-right"><?= num($row['verses']) ?></td>
            </tr><?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php pageEnd(); ?>
