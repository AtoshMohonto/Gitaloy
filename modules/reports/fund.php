<?php
/** Money in and out: admission fees, other fees and pranami against expenses. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/../offerings/offering_db.php';

requirePermission('reports.view');
requirePermission('fees.view');
$pdo = getDbConnection();
$centers = getScopedCenters();
$years = getAcademicYears();
$centerId = (int) ($_GET['center_id'] ?? 0);
$yearId = (int) ($_GET['year_id'] ?? activeYearId());
$only = fn(string $column): string => centerScopeSql($column) . ($centerId ? " AND $column = $centerId" : '');

$fees = $pdo->query("SELECT f.period_type, SUM(f.paid_amount) AS paid, SUM(f.amount - f.paid_amount) AS due
    FROM fees f JOIN students s ON s.id = f.student_id WHERE f.year_id = $yearId AND " . $only('s.center_id') . ' GROUP BY f.period_type')->fetchAll(PDO::FETCH_UNIQUE);
$gifts = offeringTotals($yearId, $centerId);
$expenses = $pdo->query("SELECT COALESCE(category, 'Other') AS category, SUM(amount) AS total FROM expenses e WHERE e.organization_id IS NULL AND e.year_id = $yearId AND " . $only('e.center_id') . ' GROUP BY 1 ORDER BY total DESC')->fetchAll(PDO::FETCH_KEY_PAIR);

$donated = $pdo->query("SELECT from_organization_id IS NOT NULL AS grants, SUM(amount) FROM donations WHERE center_id IS NOT NULL AND year_id = $yearId AND " . $only('center_id') . ' GROUP BY 1')->fetchAll(PDO::FETCH_KEY_PAIR);

$income = [
    'Admission fees' => (float) ($fees['Admission']['paid'] ?? 0),
    'Monthly and other fees' => (float) ($fees['Monthly']['paid'] ?? 0) + (float) ($fees['Friday']['paid'] ?? 0),
    'Pranami' => (float) $gifts['money'],
    'Donations' => (float) ($donated[0] ?? 0),
    'From organizations' => (float) ($donated[1] ?? 0),
];
$due = array_sum(array_column($fees, 'due'));
$in = array_sum($income);
$out = array_sum($expenses);

pageStart(t('Fund account'), t('Reports'), t('What came in, what was spent, and what is left.'), 'max-w-4xl');
?>
<form method="get" class="no-print flex flex-wrap gap-2">
    <select name="center_id" aria-label="<?= t('School') ?>" class="<?= UI_INPUT ?> sm:!w-64"><?= options($centers, $centerId ?: null, t('All schools')) ?></select>
    <select name="year_id" aria-label="<?= t('Year') ?>" class="<?= UI_INPUT ?> sm:!w-40"><?= options($years, $yearId) ?></select>
    <button class="<?= UI_BTN_LIGHT ?>"><?= t('Show') ?></button>
    <button type="button" onclick="window.print()" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="printer" class="h-4 w-4"></i><?= t('Print') ?></button>
</form>
<section class="grid gap-3 sm:grid-cols-3">
    <?php statCard(t('Money in'), '৳ ' . money($in), 'arrow-down-left'); ?>
    <?php statCard(t('Money spent'), '৳ ' . money($out), 'arrow-up-right'); ?>
    <?php statCard(t('Balance'), '৳ ' . money($in - $out), 'wallet', $due > 0 ? t('Fees still due: ৳ %s', money($due)) : ''); ?>
</section>
<div class="grid gap-5 md:grid-cols-2">
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Money in') ?></h2>
        <dl class="mt-3 divide-y divide-slate-100 text-sm"><?php foreach ($income as $label => $amount): ?><div class="flex justify-between py-2.5"><dt><?= t($label) ?></dt><dd class="font-semibold">৳ <?= money($amount) ?></dd></div><?php endforeach; ?>
            <div class="flex justify-between py-2.5"><dt><?= t('Rice received') ?></dt><dd class="font-semibold"><?= t('%s kg', num((float) $gifts['rice'], 2)) ?></dd></div></dl>
    </section>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Money spent') ?></h2>
        <?php if (!$expenses): ?><p class="mt-3 text-sm text-slate-500"><?= t('No expenses yet.') ?></p><?php endif; ?>
        <dl class="mt-3 divide-y divide-slate-100 text-sm"><?php foreach ($expenses as $label => $amount): ?><div class="flex justify-between py-2.5"><dt><?= e(t($label)) ?></dt><dd class="font-semibold">৳ <?= money($amount) ?></dd></div><?php endforeach; ?></dl>
    </section>
</div>
<?php pageEnd(); ?>
