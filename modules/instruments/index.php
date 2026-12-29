<?php
/** Harmonium, tabla, sound system: what each school has and what needs repair. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';

requirePermission('instruments.view');
requirePostPermission('instruments.manage');
$pdo = getDbConnection();
$canWrite = hasPermission('instruments.manage');
const INSTRUMENT_STATES = ['Good', 'Needs repair', 'Broken'];
const INSTRUMENT_NAMES = ['Harmonium', 'Tabla', 'Mridanga (khol)', 'Kartal', 'Sound system', 'Microphone', 'Blackboard', 'Mat'];

[$success, $error] = handlePost(function (string $action) use ($pdo): string {
    $id = (int) ($_POST['id'] ?? 0);
    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT 1 FROM instruments WHERE id = ? AND ' . centerScopeSql('center_id'));
        $stmt->execute([$id]);
        if ($stmt->fetchColumn() === false) {
            throw new RuntimeException('You do not have permission to do this.');
        }
    }
    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM instruments WHERE id = ?')->execute([$id]);
        logActivity('Removed an instrument #' . $id, 'instruments');
        return 'Instrument removed.';
    }
    $centerId = (int) ($_POST['center_id'] ?? 0);
    $name = postText('name', 100);
    $received = postText('received_on', 10);
    if (!centerInScope($centerId)) {
        throw new RuntimeException('Please choose a school in your area.');
    }
    if ($name === '') {
        throw new RuntimeException('Please write the name of the instrument.');
    }
    if ($received !== '' && (!isValidDateString($received) || $received > date('Y-m-d'))) {
        throw new RuntimeException('Please enter a valid date.');
    }
    $values = [$centerId, $name, max(1, min(999, (int) latinDigits(postText('quantity', 5)))), in_array($_POST['state'] ?? '', INSTRUMENT_STATES, true) ? $_POST['state'] : 'Good',
        $received ?: null, postAmount('price'), postText('source') ?: null, postText('note', 255) ?: null];
    if ($id > 0) {
        $pdo->prepare('UPDATE instruments SET center_id = ?, name = ?, quantity = ?, state = ?, received_on = ?, price = ?, source = ?, note = ? WHERE id = ?')->execute([...$values, $id]);
    } else {
        $pdo->prepare('INSERT INTO instruments (center_id, name, quantity, state, received_on, price, source, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute($values);
    }
    logActivity('Saved instrument: ' . $name, 'instruments');
    return 'Instrument saved.';
});

$centers = getScopedCenters();
$centerId = (int) ($_GET['center_id'] ?? 0);
$state = in_array($_GET['state'] ?? '', INSTRUMENT_STATES, true) ? $_GET['state'] : '';
$rows = $pdo->query('SELECT i.*, c.name AS center_name FROM instruments i JOIN centers c ON c.id = i.center_id
    WHERE ' . centerScopeSql('i.center_id') . ($centerId ? " AND i.center_id = $centerId" : '') . ($state ? ' AND i.state = ' . $pdo->quote($state) : '') . ' ORDER BY c.name, i.name LIMIT 1000')->fetchAll();
$edit = null;
if ($canWrite && isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM instruments WHERE id = ? AND ' . centerScopeSql('center_id'));
    $stmt->execute([(int) $_GET['edit']]);
    $edit = $stmt->fetch() ?: null;
}
$v = $edit ?? ['id' => 0, 'center_id' => count($centers) === 1 ? $centers[0]['id'] : $centerId, 'name' => '', 'quantity' => 1, 'state' => 'Good', 'received_on' => '', 'price' => null, 'source' => '', 'note' => ''];
$url = appBaseUrl() . '/modules/instruments/index.php';
$colors = ['Good' => 'bg-emerald-100 text-emerald-900', 'Needs repair' => 'bg-amber-100 text-amber-900', 'Broken' => 'bg-rose-100 text-rose-900'];
$perSchool = [];
foreach ($rows as $row) {
    $perSchool[$row['center_name']][] = $row;
}

pageStart(t('Instruments'), t('Schools'), t('Which school has which instrument, and what needs repair.'));
alerts($success, $error);
?>
<form method="get" class="flex flex-wrap gap-2">
    <?php if (count($centers) > 1): ?><select name="center_id" aria-label="<?= t('School') ?>" class="<?= UI_INPUT ?> sm:!w-64"><?= options($centers, $centerId ?: null, t('All schools')) ?></select><?php endif; ?>
    <select name="state" aria-label="<?= t('Condition') ?>" class="<?= UI_INPUT ?> sm:!w-48"><option value=""><?= t('Any condition') ?></option><?php foreach (INSTRUMENT_STATES as $name): ?><option value="<?= $name ?>" <?= $state === $name ? 'selected' : '' ?>><?= t($name) ?></option><?php endforeach; ?></select>
    <button class="<?= UI_BTN_LIGHT ?>"><?= t('Show') ?></button>
</form>
<?php if (!$rows): ?><p class="<?= UI_CARD ?> text-sm text-slate-500"><?= t('No instrument written down yet.') ?></p><?php endif; ?>
<?php foreach ($perSchool as $school => $items): ?>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= e($school) ?></h2>
        <ul class="mt-2 divide-y divide-slate-100"><?php foreach ($items as $row): ?>
            <li class="flex flex-wrap items-center gap-3 py-3">
                <span class="min-w-0 flex-1 basis-52"><b class="text-slate-900"><?= e(t($row['name'])) ?> × <?= num($row['quantity']) ?></b> <span class="ml-1 rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $colors[$row['state']] ?>"><?= t($row['state']) ?></span>
                    <span class="block text-sm text-slate-600"><?= e(implode(' · ', array_filter([$row['received_on'] ? dateText($row['received_on']) : '', $row['price'] !== null ? '৳ ' . money($row['price']) : '', $row['source'], $row['note']]))) ?></span></span>
                <?php if ($canWrite): ?><span class="flex gap-2"><a href="<?= $url ?>?edit=<?= (int) $row['id'] ?>#form" class="<?= UI_BTN_LIGHT ?>"><?= t('Edit') ?></a><form method="post" action="<?= $url ?>" onsubmit="return confirm(<?= tj('Remove this instrument from the list?') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><button class="<?= UI_BTN_DANGER ?>"><?= t('Delete') ?></button></form></span><?php endif; ?>
            </li>
        <?php endforeach; ?></ul>
    </section>
<?php endforeach; ?>
<?php if ($canWrite && $centers): ?>
    <form method="post" id="form" action="<?= $url ?>" class="<?= UI_CARD ?>">
        <?= csrfField() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= $edit ? t('Edit instrument') : t('Add instrument') ?></h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <label class="block text-sm font-medium"><?= t('School *') ?><select name="center_id" required class="mt-1 <?= UI_INPUT ?>"><?= options($centers, $v['center_id'], t('Select')) ?></select></label>
            <label class="block text-sm font-medium"><?= t('Name') ?> *<input name="name" required maxlength="100" list="instrument-names" value="<?= e($v['name']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
            <datalist id="instrument-names"><?php foreach (INSTRUMENT_NAMES as $name): ?><option value="<?= t($name) ?>"><?php endforeach; ?></datalist>
            <label class="block text-sm font-medium"><?= t('Number') ?><input name="quantity" type="number" min="1" max="999" inputmode="numeric" value="<?= (int) $v['quantity'] ?>" class="mt-1 <?= UI_INPUT ?>"></label>
            <label class="block text-sm font-medium"><?= t('Condition') ?><select name="state" class="mt-1 <?= UI_INPUT ?>"><?php foreach (INSTRUMENT_STATES as $name): ?><option value="<?= $name ?>" <?= $v['state'] === $name ? 'selected' : '' ?>><?= t($name) ?></option><?php endforeach; ?></select></label>
            <label class="block text-sm font-medium"><?= t('Date received') ?><input name="received_on" type="date" max="<?= date('Y-m-d') ?>" value="<?= e($v['received_on']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
            <label class="block text-sm font-medium"><?= t('Price (Tk)') ?><input name="price" type="number" min="0" step="1" inputmode="decimal" value="<?= $v['price'] !== null ? (float) $v['price'] : '' ?>" class="mt-1 <?= UI_INPUT ?>"></label>
            <label class="block text-sm font-medium"><?= t('Bought or given by') ?><input name="source" maxlength="150" value="<?= e($v['source']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
            <label class="block text-sm font-medium"><?= t('Note') ?><input name="note" maxlength="255" value="<?= e($v['note']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        </div>
        <div class="mt-4 flex gap-2"><button class="<?= UI_BTN ?>"><?= t('Save') ?></button><?php if ($edit): ?><a href="<?= $url ?>" class="<?= UI_BTN_LIGHT ?>"><?= t('Cancel') ?></a><?php endif; ?></div>
    </form>
<?php endif; ?>
<?php pageEnd(); ?>
