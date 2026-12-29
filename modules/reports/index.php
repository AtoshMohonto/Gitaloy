<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';

requirePermission('reports.view');
$pdo = getDbConnection();
$base = appBaseUrl();
$sessions = $pdo->query(
    'SELECT ss.id, ss.session_date, c.name AS center_name FROM sessions ss LEFT JOIN centers c ON c.id = ss.center_id
     WHERE ' . centerScopeSql('ss.center_id') . ' ORDER BY ss.session_date DESC, ss.id DESC LIMIT 60'
)->fetchAll();

// A report card is opened by student ID or name, so the page stays small with thousands of students.
$search = trim((string) ($_GET['student'] ?? ''));
$found = [];
if ($search !== '') {
    $stmt = $pdo->prepare('SELECT s.id, s.student_id, s.name, c.name AS center_name FROM students s LEFT JOIN centers c ON c.id = s.center_id
        WHERE (s.name LIKE ? OR s.student_id LIKE ?) AND ' . getStudentScopeFilter('s') . ' ORDER BY s.name LIMIT 20');
    $stmt->execute(["%$search%", "%$search%"]);
    $found = $stmt->fetchAll();
}
$cards = [
    [true, 'modules/reports/areas.php', 'map-pin', 'Children by para', 'How many children come from each village and para.'],
    [hasPermission('fees.view'), 'modules/reports/fund.php', 'wallet', 'Fund account', 'Admission fees and pranami against what was spent.'],
    [hasPermission('progress.view'), 'modules/progress/index.php', 'trending-up', 'Progress', 'Attendance and marks of every student.'],
    [hasPermission('progress.view') && schoolUses('weekly'), 'modules/progress/weekly.php', 'star', 'Weekly result', 'Attendance, new verses and marks of each week'],
    [hasPermission('inspections.view'), 'modules/inspections/index.php', 'clipboard-check', 'Inspections', 'What the field inspectors saw.'],
    [hasPermission('distribution.view'), 'modules/distribution/index.php', 'package', 'Distribution', 'Who received books, notebooks and pens.'],
];
pageStart(t('Reports'), t('Schools'), t('Every report can be printed on A4 paper or saved as PDF.'));
?>
<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    <?php foreach ($cards as [$show, $path, $icon, $title, $text]): if (!$show) { continue; } ?>
        <a href="<?= $base ?>/<?= $path ?>" class="<?= UI_CARD ?> flex gap-3 transition hover:border-emerald-400"><i data-lucide="<?= $icon ?>" class="mt-0.5 h-5 w-5 shrink-0 text-emerald-700"></i><span><b class="block text-slate-900"><?= t($title) ?></b><span class="text-sm text-slate-600"><?= t($text) ?></span></span></a>
    <?php endforeach; ?>
</div>
<div class="grid gap-5 lg:grid-cols-2 lg:items-start">
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Attendance sheet') ?></h2>
        <?php if (!$sessions): ?><p class="mt-3 text-sm text-slate-500"><?= t('No class has been held yet.') ?></p><?php else: ?>
            <form method="get" action="<?= $base ?>/modules/reports/attendance_sheet.php" class="mt-3 flex gap-2"><select name="session_id" required aria-label="<?= t('Class') ?>" class="<?= UI_INPUT ?>"><?php foreach ($sessions as $row): ?><option value="<?= (int) $row['id'] ?>"><?= dateText($row['session_date']) ?> — <?= e($row['center_name']) ?></option><?php endforeach; ?></select><button class="<?= UI_BTN ?>"><?= t('Open') ?></button></form>
        <?php endif; ?>
    </section>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Report card') ?></h2>
        <form method="get" class="mt-3 flex gap-2"><input type="search" name="student" required value="<?= e($search) ?>" placeholder="<?= t('Student name or ID') ?>" aria-label="<?= t('Student name or ID') ?>" class="<?= UI_INPUT ?>"><button class="<?= UI_BTN ?>"><?= t('Search') ?></button></form>
        <?php if ($search !== '' && !$found): ?><p class="mt-3 text-sm text-slate-500"><?= t('No students found.') ?></p><?php endif; ?>
        <ul class="mt-2 divide-y divide-slate-100 text-sm"><?php foreach ($found as $row): ?><li><a class="block py-3 font-semibold text-emerald-800 hover:underline" href="<?= $base ?>/modules/reports/report_card.php?id=<?= (int) $row['id'] ?>"><?= e($row['name']) ?> <span class="font-normal text-slate-600"><?= e($row['student_id']) ?> · <?= e($row['center_name']) ?></span></a></li><?php endforeach; ?></ul>
    </section>
</div>
<?php pageEnd(); ?>
