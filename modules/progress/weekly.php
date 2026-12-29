<?php
/** Result of one week (Saturday to Friday): who came, new verses and marks of every student. Can be printed. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';

requirePermission('progress.view');
$pdo = getDbConnection();
$centers = getScopedCenters();
$centerId = (int) ($_GET['center_id'] ?? 0);
if (!in_array($centerId, array_map('intval', array_column($centers, 'id')), true)) {
    $centerId = (int) ($centers[0]['id'] ?? 0);
}
$centerName = (string) (array_column($centers, 'name', 'id')[$centerId] ?? '');

$day = is_string($_GET['week'] ?? null) ? DateTime::createFromFormat('!Y-m-d', $_GET['week']) : false;
$day = $day ?: new DateTime('today');
$to = (clone $day)->modify('+' . ((5 - (int) $day->format('N') + 7) % 7) . ' days')->format('Y-m-d'); // the Friday that ends the week
$from = date('Y-m-d', strtotime("$to -6 days"));

$showVerses = schoolUses('verses', $centerId);
$showMarks = schoolUses('tasks', $centerId);

$grouped = function (string $sql) use ($pdo, $centerId, $from, $to): array {
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$centerId, $from, $to]);
    return $stmt->fetchAll(PDO::FETCH_UNIQUE);
};
$stmt = $pdo->prepare("SELECT s.id, s.name, s.student_id, s.para FROM students s WHERE s.status = 'Active' AND s.center_id = ? AND " . getStudentScopeFilter('s') . ' ORDER BY s.name, s.id');
$stmt->execute([$centerId]);
$students = $stmt->fetchAll();
$attendance = $grouped("SELECT a.student_id, SUM(a.status = 'Present') AS present, COUNT(*) AS total
    FROM attendance a JOIN sessions ss ON ss.id = a.session_id WHERE ss.center_id = ? AND ss.session_date BETWEEN ? AND ? GROUP BY a.student_id");
$verses = $showVerses ? $grouped('SELECT sv.student_id, COUNT(*) AS known
    FROM student_verses sv JOIN students s ON s.id = sv.student_id WHERE s.center_id = ? AND sv.known_on BETWEEN ? AND ? GROUP BY sv.student_id') : [];
$marks = $showMarks ? $grouped('SELECT tr.student_id, SUM(tr.obtained_marks) AS got, SUM(IF(tr.obtained_marks IS NULL, 0, t.total_marks)) AS possible
    FROM task_results tr JOIN tasks t ON t.id = tr.task_id JOIN students s ON s.id = tr.student_id
    WHERE s.center_id = ? AND DATE(tr.marked_at) BETWEEN ? AND ? GROUP BY tr.student_id') : [];

$link = fn(string $week): string => '?' . e(http_build_query(['center_id' => $centerId, 'week' => $week]));

pageStart(t('Weekly result'), '', implode(' · ', array_filter([$centerName, dateText($from) . ' – ' . dateText($to)])), 'max-w-4xl');
?>
<div class="no-print flex flex-wrap items-center gap-2">
    <a href="<?= $link(date('Y-m-d', strtotime("$to -7 days"))) ?>" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="chevron-left" class="h-4 w-4"></i><?= t('Previous week') ?></a>
    <?php if ($to < date('Y-m-d')): ?><a href="<?= $link(date('Y-m-d', strtotime("$to +7 days"))) ?>" class="<?= UI_BTN_LIGHT ?>"><?= t('Next week') ?><i data-lucide="chevron-right" class="h-4 w-4"></i></a><?php endif; ?>
    <?php if (count($centers) > 1): ?><form method="get"><input type="hidden" name="week" value="<?= $to ?>"><select name="center_id" onchange="this.form.submit()" aria-label="<?= t('School') ?>" class="<?= UI_INPUT ?>"><?= options($centers, $centerId) ?></select></form><?php endif; ?>
    <button type="button" onclick="window.print()" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="printer" class="h-4 w-4"></i><?= t('Print') ?></button>
</div>
<section class="<?= UI_CARD ?>">
    <?php if (!$students): ?><p class="text-sm text-slate-500"><?= t('No students yet.') ?></p><?php else: ?>
        <div class="overflow-x-auto"><table class="w-full text-left text-sm">
            <thead><tr class="border-b border-emerald-100 text-xs text-slate-600"><th class="py-3 pr-3"><?= t('Student') ?></th><th class="px-2 py-3 text-right"><?= t('Attendance') ?></th><?php if ($showVerses): ?><th class="px-2 py-3 text-right"><?= t('New verses') ?></th><?php endif; ?><?php if ($showMarks): ?><th class="py-3 pl-2 text-right"><?= t('Marks') ?></th><?php endif; ?></tr></thead>
            <tbody class="divide-y divide-slate-100"><?php foreach ($students as $student): $id = (int) $student['id']; ?>
                <tr>
                    <td class="py-3 pr-3"><b class="block text-slate-900"><?= e($student['name']) ?></b><span class="text-xs text-slate-600"><?= e($student['para']) ?></span></td>
                    <td class="px-2 py-3 text-right"><?= isset($attendance[$id]) ? num($attendance[$id]['present']) . '/' . num($attendance[$id]['total']) : '—' ?></td>
                    <?php if ($showVerses): ?><td class="px-2 py-3 text-right"><?= isset($verses[$id]) ? num($verses[$id]['known']) : '—' ?></td><?php endif; ?>
                    <?php if ($showMarks): ?><td class="py-3 pl-2 text-right"><?= ($marks[$id]['possible'] ?? 0) > 0 ? num((float) $marks[$id]['got']) . '/' . num($marks[$id]['possible']) : '—' ?></td><?php endif; ?>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php pageEnd(); ?>
