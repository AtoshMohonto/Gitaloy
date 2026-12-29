<?php
/** How many children come from which village and para, and in which class they are. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';

requirePermission('reports.view');
$pdo = getDbConnection();
$centers = getScopedCenters();
$centerId = (int) ($_GET['center_id'] ?? 0);
$days = in_array((int) ($_GET['days'] ?? 30), [30, 90, 365], true) ? (int) ($_GET['days'] ?? 30) : 30;
$where = centerScopeSql('s.center_id') . " AND s.status = 'Active'" . ($centerId ? ' AND s.center_id = ' . $centerId : '');

$areas = $pdo->query(
    "SELECT COALESCE(v.name, '') AS village, COALESCE(s.para, '') AS para, COUNT(*) AS students,
            SUM(s.gender = 'Male') AS boys, SUM(s.gender = 'Female') AS girls,
            COALESCE(SUM(a.present), 0) AS present, COALESCE(SUM(a.total), 0) AS total, SUM(COALESCE(a.present, 0) > 0) AS coming
     FROM students s
     LEFT JOIN villages v ON v.id = s.village_id
     LEFT JOIN (SELECT a.student_id, SUM(a.status = 'Present') AS present, COUNT(*) AS total
                FROM attendance a JOIN sessions ss ON ss.id = a.session_id
                WHERE ss.session_date >= CURDATE() - INTERVAL $days DAY AND " . centerScopeSql('ss.center_id') . "
                GROUP BY a.student_id) a ON a.student_id = s.id
     WHERE $where
     GROUP BY v.name, s.para ORDER BY students DESC, village, para"
)->fetchAll();
$classes = $pdo->query("SELECT cl.name, COUNT(*) AS students FROM students s LEFT JOIN classes cl ON cl.id = s.class_id WHERE $where GROUP BY cl.id, cl.name ORDER BY cl.name")->fetchAll();
$max = max(1, ...array_map(fn($r) => (int) $r['students'], $areas ?: [['students' => 1]]));

pageStart(t('Children by para'), t('Reports'), t('How many children come from each village and para.'));
?>
<form method="get" class="no-print flex flex-wrap gap-2">
    <select name="center_id" aria-label="<?= t('School') ?>" class="<?= UI_INPUT ?> sm:!w-64"><?= options($centers, $centerId ?: null, t('All schools')) ?></select>
    <select name="days" aria-label="<?= t('Period') ?>" class="<?= UI_INPUT ?> sm:!w-48"><option value="30" <?= $days === 30 ? 'selected' : '' ?>><?= t('Last 30 days') ?></option><option value="90" <?= $days === 90 ? 'selected' : '' ?>><?= t('Last 3 months') ?></option><option value="365" <?= $days === 365 ? 'selected' : '' ?>><?= t('Last 12 months') ?></option></select>
    <button class="<?= UI_BTN_LIGHT ?>"><?= t('Show') ?></button>
    <button type="button" onclick="window.print()" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="printer" class="h-4 w-4"></i><?= t('Print') ?></button>
</form>
<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('By village and para') ?></h2>
    <?php if (!$areas): ?><p class="mt-3 text-sm text-slate-500"><?= t('No students yet.') ?></p><?php endif; ?>
    <ul class="mt-3 space-y-4">
        <?php foreach ($areas as $row): ?>
            <li>
                <div class="flex items-baseline justify-between gap-3"><span class="font-semibold text-slate-900"><?= e($row['para'] ?: t('Para not written')) ?><span class="font-normal text-slate-600"><?= $row['village'] ? ', ' . e($row['village']) : '' ?></span></span><b class="shrink-0"><?= num($row['students']) ?></b></div>
                <div class="mt-1.5 h-2 rounded bg-slate-100"><div class="h-2 rounded bg-emerald-600" style="width:<?= max(2, round($row['students'] / $max * 100)) ?>%"></div></div>
                <p class="mt-1 text-xs text-slate-600"><?= t('Boys %s, girls %s', num((int) $row['boys']), num((int) $row['girls'])) ?> · <?= t('%s came to class in this period', num((int) $row['coming'])) ?><?= $row['total'] > 0 ? ' · ' . t('attendance %s%%', num(round($row['present'] / $row['total'] * 100))) : '' ?></p>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('By class') ?></h2>
    <dl class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4"><?php foreach ($classes as $row): ?><div class="rounded-xl bg-emerald-50 p-3"><dt class="text-sm text-slate-700"><?= e($row['name'] ? t($row['name']) : t('No class')) ?></dt><dd class="text-xl font-extrabold text-emerald-900"><?= num($row['students']) ?></dd></div><?php endforeach; ?></dl>
</section>
<?php pageEnd(); ?>
