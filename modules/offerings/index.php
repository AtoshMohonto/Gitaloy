<?php
/** Pranami, rice and other voluntary gifts. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/offering_db.php';

requirePermission('offerings.view');
requirePostPermission('offerings.manage');
$pdo = getDbConnection();
$canWrite = hasPermission('offerings.manage');

[$success, $error] = handlePost(function (string $action) use ($pdo): string {
    if ($action === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM offerings WHERE id = ? AND ' . centerScopeSql('center_id'));
        $stmt->execute([(int) ($_POST['id'] ?? 0)]);
        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('You do not have permission to do this.');
        }
        logActivity('Deleted offering #' . (int) $_POST['id'], 'offerings');
        return 'Record deleted.';
    }
    $centerId = (int) ($_POST['center_id'] ?? 0);
    $kind = in_array($_POST['kind'] ?? '', ['Pranami', 'Rice', 'Other'], true) ? $_POST['kind'] : 'Pranami';
    $value = (float) postAmount('value');
    $note = postText('note', 255);
    $date = postText('offered_on', 10);
    if (!centerInScope($centerId)) {
        throw new RuntimeException('Please choose a school in your area.');
    }
    if (!isValidDateString($date) || $date > date('Y-m-d')) {
        throw new RuntimeException('Please enter a valid date.');
    }
    if ($value <= 0) {
        throw new RuntimeException('Amount must be greater than zero.');
    }
    if ($kind === 'Other' && $note === '') {
        throw new RuntimeException('Please write what was given.');
    }
    $pdo->prepare('INSERT INTO offerings (center_id, donor_name, year_id, kind, amount, quantity, unit, note, offered_on, added_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$centerId, postText('donor_name', 100) ?: null, activeYearId(), $kind, $kind === 'Pranami' ? $value : 0, $kind === 'Pranami' ? 0 : $value,
            $kind === 'Rice' ? 'kg' : ($kind === 'Other' ? 'pcs' : null), $note ?: null, $date, (int) $_SESSION['user_id']]);
    logActivity('Recorded an offering (' . $kind . ')', 'offerings');
    return 'Offering saved.';
});

$yearId = activeYearId();
$centers = getScopedCenters();
$centerId = (int) ($_GET['center_id'] ?? 0);
$totals = offeringTotals($yearId, $centerId);
$rows = getOfferings($yearId, $centerId);
$kindNames = ['Pranami' => t('Pranami'), 'Rice' => t('Rice'), 'Other' => t('Other')];

pageStart(t('Pranami & offerings'), t('Fund'), t('What families give by choice: money, rice or anything else. This is separate from the admission fee.'));
alerts($success, $error);
?>
<section class="grid grid-cols-2 gap-3 sm:grid-cols-3">
    <?php statCard(t('Pranami this year'), '৳ ' . money($totals['money']), 'hand-coins'); ?>
    <?php statCard(t('Rice this year'), t('%s kg', num((float) $totals['rice'], fmod((float) $totals['rice'], 1) == 0.0 ? 0 : 2)), 'wheat'); ?>
    <?php statCard(t('Records'), num($totals['records']), 'list'); ?>
</section>

<?php if ($canWrite && $centers): ?>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Record an offering') ?></h2>
        <p class="mt-1 text-sm text-slate-600"><?= t('Offerings from students are easier to enter on the attendance page. Use this form for guardians and other donors.') ?></p>
        <form method="post" action="<?= appBaseUrl() ?>/modules/offerings/index.php" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <?= csrfField() ?><input type="hidden" name="action" value="create">
            <label class="block text-sm font-medium"><?= t('School *') ?><select name="center_id" required class="mt-1 <?= UI_INPUT ?>"><?= options($centers, count($centers) === 1 ? $centers[0]['id'] : $centerId, t('Select')) ?></select></label>
            <label class="block text-sm font-medium"><?= t('What was given') ?><select name="kind" class="mt-1 <?= UI_INPUT ?>"><option value="Pranami"><?= t('Pranami (Tk)') ?></option><option value="Rice"><?= t('Rice (kg)') ?></option><option value="Other"><?= t('Other (number)') ?></option></select></label>
            <label class="block text-sm font-medium"><?= t('Amount *') ?><input name="value" type="number" required min="0.01" step="0.01" inputmode="decimal" class="mt-1 <?= UI_INPUT ?>"></label>
            <label class="block text-sm font-medium"><?= t('Given by') ?><input name="donor_name" maxlength="100" class="mt-1 <?= UI_INPUT ?>"></label>
            <label class="block text-sm font-medium"><?= t('Date *') ?><input name="offered_on" type="date" required max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
            <label class="block text-sm font-medium"><?= t('Note') ?><input name="note" maxlength="255" class="mt-1 <?= UI_INPUT ?>"></label>
            <div><button class="<?= UI_BTN ?>"><?= t('Save') ?></button></div>
        </form>
    </section>
<?php endif; ?>

<section class="<?= UI_CARD ?>">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Offerings this year') ?></h2>
        <?php if (count($centers) > 1): ?>
            <form method="get"><select name="center_id" onchange="this.form.submit()" aria-label="<?= t('School') ?>" class="<?= UI_INPUT ?>"><?= options($centers, $centerId ?: null, t('All schools')) ?></select></form>
        <?php endif; ?>
    </div>
    <?php if (!$rows): ?><p class="mt-4 text-sm text-slate-500"><?= t('No offerings recorded yet.') ?></p><?php else: ?>
        <div class="mt-4 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr class="border-b border-emerald-100 text-xs text-slate-600"><th class="px-3 py-3"><?= t('Date') ?></th><th class="px-3 py-3"><?= t('Given by') ?></th><th class="px-3 py-3"><?= t('What') ?></th><th class="px-3 py-3 text-right"><?= t('Amount') ?></th><th class="px-3 py-3"><?= t('School') ?></th><?php if ($canWrite): ?><th></th><?php endif; ?></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td class="px-3 py-3"><?= dateText($row['offered_on']) ?></td>
                            <td class="px-3 py-3 font-semibold text-slate-800"><?= e($row['student_name'] ?: ($row['donor_name'] ?: '—')) ?></td>
                            <td class="px-3 py-3"><?= e($kindNames[$row['kind']]) ?><?= $row['note'] ? ' — ' . e($row['note']) : '' ?></td>
                            <td class="px-3 py-3 text-right font-semibold"><?= $row['kind'] === 'Pranami' ? '৳ ' . money($row['amount']) : ($row['kind'] === 'Rice' ? t('%s kg', num((float) $row['quantity'], 2)) : num((float) $row['quantity'])) ?></td>
                            <td class="px-3 py-3"><?= e($row['center_name']) ?></td>
                            <?php if ($canWrite): ?><td class="px-3 py-3 text-right"><form method="post" onsubmit="return confirm(<?= tj('Delete this record?') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><button class="<?= UI_BTN_DANGER ?>"><?= t('Delete') ?></button></form></td><?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php pageEnd(); ?>
