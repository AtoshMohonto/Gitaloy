<?php
/** Income, donors and spending of one Gita school or one organization. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/finance_db.php';

requirePermission('donations.view');
$pdo = getDbConnection();
$accounts = financeAccounts();
$account = openAccount((string) ($_GET['account'] ?? array_key_first($accounts) ?? ''), $accounts);
$canDonate = hasPermission('donations.manage');
$canSpend = hasPermission('fees.manage');
$tabs = ['summary' => 'Summary', 'donations' => 'Income', 'expenses' => 'Expenses', 'donors' => 'Donors'];
if ($account && !$account['isSchool']) {
    $tabs['schools'] = 'Give to schools';
}
if ($account && $account['isSchool']) { // parts the school switched off
    $tabs = array_filter($tabs, fn($key) => $key === 'summary' || schoolUses($key === 'expenses' ? 'expenses' : 'donations', $account['id']), ARRAY_FILTER_USE_KEY);
}
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'summary';
$month = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', (string) ($_GET['month'] ?? '')) ? $_GET['month'] : date('Y-m');
$from = $month . '-01';
$to = date('Y-m-t', strtotime($from));

[$success, $error] = handlePost(function (string $action) use ($pdo, $account, $canDonate, $canSpend): string {
    if (!$account || !($action === 'expense' || $action === 'delete_expense' ? $canSpend : $canDonate)) {
        throw new RuntimeException('You do not have permission to do this.');
    }
    $column = $account['column'];
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'expense') {
        $saved = saveExpenseRows($account, postPastDate('spent_on'), postText('save_key', 60), postedExpenseRows());
        if ($saved === 0) {
            throw new RuntimeException('Write at least one amount.');
        }
        logActivity('Recorded ' . $saved . ' expense(s): ' . $account['name'], 'finance');
        return t('%s expenses saved.', num($saved));
    }
    if ($action === 'delete_expense') {
        $stmt = $pdo->prepare("DELETE FROM expenses WHERE id = ? AND $column = ?");
        $stmt->execute([$id, $account['id']]);
        logActivity('Deleted expense #' . $id, 'finance');
        return 'Expense deleted.';
    }
    if ($action === 'donation') {
        $amount = postPositiveAmount('amount');
        $date = postPastDate('donated_on');
        $donor = getDonor($account, (int) ($_POST['donor_id'] ?? 0));
        $name = $donor['name'] ?? postText('donor_name', 100);
        if (!$donor && $name !== '' && isset($_POST['keep_donor'])) {
            $pdo->prepare("INSERT INTO donors ($column, name, phone) VALUES (?, ?, ?)")->execute([$account['id'], $name, postText('donor_phone', 30) ?: null]);
            $donor = ['id' => (int) $pdo->lastInsertId()];
        }
        insertDonation([$column => $account['id'], 'donor_id' => $donor['id'] ?? null, 'donor_name' => $name ?: null,
            'kind' => ($_POST['kind'] ?? '') === 'Pranami' ? 'Pranami' : 'Donation', 'amount' => $amount, 'donated_on' => $date]);
        logActivity('Recorded a donation: ' . $account['name'], 'finance');
        return t('৳ %s saved.', money($amount));
    }
    if ($action === 'delete_donation') {
        // A school cannot remove what its organization wrote; the organization can.
        $stmt = $pdo->prepare($account['isSchool']
            ? 'DELETE FROM donations WHERE id = ? AND center_id = ? AND from_organization_id IS NULL'
            : 'DELETE FROM donations WHERE id = ? AND ? IN (organization_id, from_organization_id)');
        $stmt->execute([$id, $account['id']]);
        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('You do not have permission to do this.');
        }
        logActivity('Deleted donation #' . $id, 'finance');
        return 'Record deleted.';
    }
    if ($action === 'donor') {
        $values = [postText('name', 100), postText('phone', 30) ?: null, postText('address', 255) ?: null,
            isset(DONOR_FREQUENCIES[$_POST['frequency'] ?? '']) ? $_POST['frequency'] : 'Once', postAmount('pledge'), postText('note', 255) ?: null, isset($_POST['is_active']) ? 1 : 0];
        if ($values[0] === '') {
            throw new RuntimeException('Please write the name of the donor.');
        }
        if ($id > 0) {
            $pdo->prepare("UPDATE donors SET name = ?, phone = ?, address = ?, frequency = ?, pledge = ?, note = ?, is_active = ? WHERE id = ? AND $column = ?")->execute([...$values, $id, $account['id']]);
        } else {
            $pdo->prepare("INSERT INTO donors (name, phone, address, frequency, pledge, note, is_active, $column) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")->execute([...$values, $account['id']]);
        }
        logActivity('Saved donor: ' . $values[0], 'finance');
        return 'Donor saved.';
    }
    if ($action === 'delete_donor') {
        $pdo->prepare("DELETE FROM donors WHERE id = ? AND $column = ?")->execute([$id, $account['id']]);
        logActivity('Deleted donor #' . $id, 'finance');
        return 'Donor removed. What was given stays in the account.';
    }
    if ($action === 'grant' && !$account['isSchool']) {
        $amount = postPositiveAmount('amount');
        $date = postPastDate('donated_on');
        $chosen = array_map('intval', (array) ($_POST['centers'] ?? []));
        $stmt = $pdo->prepare('SELECT id FROM centers WHERE organization_id = ?');
        $stmt->execute([$account['id']]);
        $chosen = array_intersect($chosen, array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
        if (!$chosen) {
            throw new RuntimeException('Please choose at least one school.');
        }
        $pdo->beginTransaction();
        try {
            foreach ($chosen as $centerId) {
                insertDonation(['center_id' => $centerId, 'from_organization_id' => $account['id'], 'donor_name' => $account['name'], 'kind' => 'Donation', 'amount' => $amount, 'donated_on' => $date]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        logActivity('Gave money to ' . count($chosen) . ' school(s): ' . $account['name'], 'finance');
        return t('৳ %s given to %s schools.', money($amount * count($chosen)), num(count($chosen)));
    }
    throw new RuntimeException('Please check the information and try again.');
});

$link = fn(array $change = []): string => appBaseUrl() . '/modules/finance/index.php?' . e(http_build_query(array_merge(['account' => $account['key'] ?? '', 'tab' => $tab, 'month' => $month], $change)));
$delete = function (string $action, int $id, string $question) use ($link): void {
    echo '<form method="post" action="' . $link() . '" onsubmit="return confirm(' . tj($question) . ');">' . csrfField() . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="id" value="' . $id . '"><button class="' . UI_BTN_DANGER . '" aria-label="' . t('Delete') . '"><i data-lucide="trash-2" class="h-4 w-4"></i></button></form>';
};
$methodSelect = function (): void {
    echo '<label class="block text-sm font-medium">' . t('How') . '<select name="method" class="mt-1 ' . UI_INPUT . '">';
    foreach (DONATION_METHODS as $method) {
        echo '<option value="' . $method . '">' . t($method) . '</option>';
    }
    echo '</select></label>';
};
$dateInput = function (string $name): void {
    echo '<label class="block text-sm font-medium">' . t('Date *') . '<input type="date" name="' . $name . '" required max="' . date('Y-m-d') . '" value="' . date('Y-m-d') . '" class="mt-1 ' . UI_INPUT . '"></label>';
};

pageStart(t('Income & spending'), t('Fund'), t('Every school and every organization keeps its own account, donors and expenses.'));
alerts($success, $error);
if (!$account) {
    echo '<section class="' . UI_CARD . '"><p class="text-sm text-slate-600">' . t('There is no school yet, so there is no account.') . '</p></section>';
    pageEnd();
    return;
}
?>
<div class="no-print flex flex-wrap items-end gap-2">
    <?php if (count($accounts) > 1): ?>
        <form method="get" class="w-full sm:w-72"><input type="hidden" name="tab" value="<?= $tab === 'schools' ? 'summary' : $tab ?>"><input type="hidden" name="month" value="<?= $month ?>">
            <label class="block text-sm font-medium"><?= t('Account of') ?><select name="account" onchange="this.form.submit()" class="mt-1 <?= UI_INPUT ?>">
                <?php foreach (['o' => 'Organizations', 'c' => 'Gita schools'] as $prefix => $heading): ?>
                    <?php $group = array_filter($accounts, fn($key) => $key[0] === $prefix, ARRAY_FILTER_USE_KEY); if (!$group) { continue; } ?>
                    <optgroup label="<?= t($heading) ?>"><?php foreach ($group as $key => $name): ?><option value="<?= $key ?>" <?= $key === $account['key'] ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></optgroup>
                <?php endforeach; ?>
            </select></label></form>
    <?php endif; ?>
    <div class="flex w-full items-center justify-between gap-2 sm:ml-auto sm:w-auto">
        <a href="<?= $link(['month' => date('Y-m', strtotime($from . ' -1 month'))]) ?>" class="<?= UI_BTN_LIGHT ?>" aria-label="<?= t('Previous month') ?>"><i data-lucide="chevron-left" class="h-5 w-5"></i></a>
        <b class="text-center text-slate-900"><?= monthText($month) ?></b>
        <a href="<?= $link(['month' => date('Y-m', strtotime($from . ' +1 month'))]) ?>" class="<?= UI_BTN_LIGHT ?>" aria-label="<?= t('Next month') ?>"><i data-lucide="chevron-right" class="h-5 w-5"></i></a>
    </div>
</div>
<nav class="no-print -mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" aria-label="<?= t('Income & spending') ?>">
    <?php foreach ($tabs as $key => $label): ?><a href="<?= $link(['tab' => $key]) ?>" <?= $key === $tab ? 'aria-current="page"' : '' ?> class="shrink-0 <?= $key === $tab ? UI_BTN : UI_BTN_LIGHT ?>"><?= t($label) ?></a><?php endforeach; ?>
</nav>

<?php if ($tab === 'summary'): ?>
    <?php
    $lines = moneyLines($account);
    $days = moneyBy($account, '%Y-%m-%d', $from, $to);
    [$in, $out] = inAndOut($account, $days);
    $year = substr($month, 0, 4);
    $months = moneyBy($account, '%Y-%m', "$year-01-01", "$year-12-31");
    [$yearIn, $yearOut] = inAndOut($account, $months);
    $table = function (array $rows, callable $label) use ($lines, $account): void { ?>
        <div class="mt-3 overflow-x-auto"><table class="w-full text-left text-sm">
            <thead><tr class="border-b border-emerald-100 text-xs text-slate-600"><th class="py-3 pr-3"><?= t('Date') ?></th><?php foreach ($lines as [$name]): ?><th class="px-3 py-3 text-right"><?= t($name) ?></th><?php endforeach; ?><th class="py-3 pl-3 text-right"><?= t('Left') ?></th></tr></thead>
            <tbody class="divide-y divide-slate-100"><?php foreach ($rows as $group => $row): [$rowIn, $rowOut] = inAndOut($account, [$row]); ?>
                <tr><td class="py-3 pr-3 font-semibold text-slate-900"><?= $label($group) ?></td><?php foreach ($lines as $key => $line): ?><td class="px-3 py-3 text-right"><?= isset($row[$key]) ? '৳ ' . money($row[$key]) : '—' ?></td><?php endforeach; ?><td class="py-3 pl-3 text-right font-bold"><?= '৳ ' . money($rowIn - $rowOut) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php };
    ?>
    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <?php statCard(t('Came in this month'), '৳ ' . money($in), 'arrow-down-left'); ?>
        <?php statCard(t('Went out this month'), '৳ ' . money($out), 'arrow-up-right'); ?>
        <?php statCard(t('Left this month'), '৳ ' . money($in - $out), 'scale'); ?>
        <?php statCard(t('Money in hand now'), '৳ ' . money(accountBalance($account)), 'wallet', t('Everything received minus everything spent')); ?>
    </section>
    <section class="<?= UI_CARD ?>">
        <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="text-lg font-bold text-slate-900"><?= t('Each Friday and other day') ?></h2>
            <span class="no-print flex gap-2"><a href="<?= appBaseUrl() ?>/modules/finance/export.php?account=<?= $account['key'] ?>&amp;year=<?= $year ?>" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="download" class="h-4 w-4"></i><?= t('Excel') ?></a><button type="button" onclick="window.print()" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="printer" class="h-4 w-4"></i><?= t('Print') ?></button></span></div>
        <?php if (!$days): ?><p class="mt-3 text-sm text-slate-500"><?= t('Nothing recorded in this month.') ?></p><?php else: $table($days, dayText(...)); endif; ?>
    </section>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Months of %s', num($year)) ?></h2>
        <?php if (!$months): ?><p class="mt-3 text-sm text-slate-500"><?= t('Nothing recorded in this year.') ?></p><?php else: $table($months, monthText(...)); ?>
            <p class="mt-3 text-sm font-semibold text-slate-800"><?= t('Whole year: ৳ %s came in, ৳ %s went out.', money($yearIn), money($yearOut)) ?></p><?php endif; ?>
    </section>
<?php elseif ($tab === 'donations'): ?>
    <?php
    $donors = getDonors($account, $month);
    $picked = getDonor($account, (int) ($_GET['donor'] ?? 0));
    $rows = getDonations($account, $picked ? '2000-01-01' : $from, $picked ? '2099-12-31' : $to, (int) ($picked['id'] ?? 0));
    ?>
    <?php if ($canDonate): ?>
        <form method="post" action="<?= $link() ?>" class="<?= UI_CARD ?>">
            <?= csrfField() ?><input type="hidden" name="action" value="donation">
            <h2 class="text-lg font-bold text-slate-900"><?= t('Write down money received') ?></h2>
            <?php if ($account['isSchool']): ?><p class="mt-1 text-sm text-slate-600"><?= t('Pranami from children is written on the attendance page. Write other donors here.') ?></p><?php endif; ?>
            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <label class="block text-sm font-medium"><?= t('Amount (Tk)') ?> *<input type="number" name="amount" required min="1" step="0.01" inputmode="decimal" value="<?= $picked && $picked['pledge'] ? (float) $picked['pledge'] : '' ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <label class="block text-sm font-medium"><?= t('Donor') ?><select name="donor_id" class="mt-1 <?= UI_INPUT ?>"><?= options(array_filter($donors, fn($d) => $d['is_active'] || $d['id'] == ($picked['id'] ?? 0)), $picked['id'] ?? null, t('Someone new (write the name)')) ?></select></label>
                <label class="block text-sm font-medium"><?= t('Name of the new donor') ?><input name="donor_name" maxlength="100" class="mt-1 <?= UI_INPUT ?>"></label>
                <label class="block text-sm font-medium"><?= t('Kind') ?><select name="kind" class="mt-1 <?= UI_INPUT ?>"><option value="Donation"><?= t('Donation') ?></option><option value="Pranami"><?= t('Pranami') ?></option></select></label>
                <?php $methodSelect(); $dateInput('donated_on'); ?>
                <label class="block text-sm font-medium"><?= t('Note') ?><input name="note" maxlength="255" class="mt-1 <?= UI_INPUT ?>"></label>
                <label class="flex min-h-[44px] items-center gap-2 self-end text-sm"><input type="checkbox" name="keep_donor" value="1" checked class="h-5 w-5"> <span><?= t('Keep the new name in the donor list') ?></span></label>
            </div>
            <button class="mt-4 w-full sm:w-auto <?= UI_BTN ?>"><?= t('Save') ?></button>
        </form>
    <?php endif; ?>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= $picked ? t('Everything %s gave', e($picked['name'])) : t('Received in %s', monthText($month)) ?> · ৳ <?= money(array_sum(array_column($rows, 'amount'))) ?></h2>
        <?php if (!$rows): ?><p class="mt-3 text-sm text-slate-500"><?= t('No donation recorded.') ?></p><?php endif; ?>
        <ul class="mt-3 divide-y divide-slate-100"><?php foreach ($rows as $row): ?>
            <li class="flex items-center gap-3 py-3"><span class="min-w-0 flex-1"><b class="block text-slate-900"><?= e($row['from_name'] ?: ($row['donor_name'] ?: t('Name not written'))) ?></b><span class="block text-sm text-slate-600"><?= e(implode(' · ', array_filter([dayText($row['donated_on']), $row['from_organization_id'] ? t('From the organization') : t($row['kind']), t($row['method']), $row['note']]))) ?></span></span><b class="shrink-0">৳ <?= money($row['amount']) ?></b>
                <?php if ($canDonate && !($account['isSchool'] && $row['from_organization_id'])) { $delete('delete_donation', (int) $row['id'], 'Delete this record?'); } ?></li>
        <?php endforeach; ?></ul>
    </section>
<?php elseif ($tab === 'expenses'): ?>
    <?php $rows = getAccountExpenses($account, $from, $to); ?>
    <?php if ($canSpend): ?>
        <form method="post" action="<?= $link() ?>" class="<?= UI_CARD ?>">
            <?= csrfField() ?><input type="hidden" name="action" value="expense">
            <h2 class="text-lg font-bold text-slate-900"><?= t('Write down what was spent') ?></h2>
            <div class="my-4 sm:w-64"><?php $dateInput('spent_on'); ?></div>
            <?php expenseLines(3); ?>
            <button class="mt-4 w-full sm:w-auto <?= UI_BTN ?>"><?= t('Save expenses') ?></button>
        </form>
    <?php endif; ?>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Spent in %s', monthText($month)) ?> · ৳ <?= money(array_sum(array_column($rows, 'amount'))) ?></h2>
        <?php if (!$rows): ?><p class="mt-3 text-sm text-slate-500"><?= t('No expenses yet.') ?></p><?php endif; ?>
        <?php $lastDay = null; foreach ($rows as $row): ?>
            <?php if ($lastDay !== $row['expense_date']): $lastDay = $row['expense_date']; ?><h3 class="mt-4 flex justify-between border-b border-emerald-100 pb-2 text-sm font-bold text-emerald-900"><span><?= dayText($lastDay) ?></span><span>৳ <?= money(array_sum(array_column(array_filter($rows, fn($r) => $r['expense_date'] === $lastDay), 'amount'))) ?></span></h3><?php endif; ?>
            <div class="flex items-center gap-3 py-2.5"><span class="min-w-0 flex-1 text-sm"><b class="text-slate-900"><?= e(t($row['category'])) ?></b><?= $row['description'] ? ' — ' . e($row['description']) : '' ?><?= $row['user_name'] ? '<span class="block text-xs text-slate-500">' . e($row['user_name']) . '</span>' : '' ?></span><b class="shrink-0">৳ <?= money($row['amount']) ?></b><?php if ($canSpend) { $delete('delete_expense', (int) $row['id'], 'Delete this expense?'); } ?></div>
        <?php endforeach; ?>
    </section>
<?php elseif ($tab === 'donors'): ?>
    <?php
    $donors = getDonors($account, $month);
    $edit = getDonor($account, (int) ($_GET['edit'] ?? 0)) ?? ['id' => 0, 'name' => '', 'phone' => '', 'address' => '', 'frequency' => 'Monthly', 'pledge' => null, 'note' => '', 'is_active' => 1];
    ?>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Donors') ?> (<?= num(count($donors)) ?>)</h2>
        <?php if (!$donors): ?><p class="mt-3 text-sm text-slate-500"><?= t('No donor yet. Add the first one below.') ?></p><?php endif; ?>
        <ul class="mt-3 grid gap-3 md:grid-cols-2"><?php foreach ($donors as $donor): ?>
            <?php $regular = in_array($donor['frequency'], ['Weekly', 'Monthly'], true) && $donor['is_active']; ?>
            <li class="rounded-xl border border-emerald-100 p-4">
                <p class="flex justify-between gap-2"><b class="text-slate-900"><?= e($donor['name']) ?><?= $donor['is_active'] ? '' : ' <span class="text-xs font-normal text-slate-500">(' . t('Not giving now') . ')</span>' ?></b><b class="shrink-0">৳ <?= money($donor['total']) ?></b></p>
                <p class="text-sm text-slate-600"><?= e(implode(' · ', array_filter([t(DONOR_FREQUENCIES[$donor['frequency']]) . ($donor['pledge'] ? ' ৳ ' . money($donor['pledge']) : ''), $donor['phone'], $donor['address'], $donor['note']]))) ?></p>
                <p class="mt-1 text-sm <?= $regular && $donor['this_month'] == 0 ? 'font-semibold text-amber-800' : 'text-slate-700' ?>"><?= $donor['this_month'] > 0 ? t('Gave ৳ %s in %s', money($donor['this_month']), monthText($month)) : ($regular ? t('Nothing yet in %s', monthText($month)) : ($donor['last_on'] ? t('Last gave on %s', dateText($donor['last_on'])) : t('Has not given yet'))) ?></p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <a href="<?= $link(['tab' => 'donations', 'donor' => $donor['id']]) ?>" class="<?= $canDonate ? UI_BTN : UI_BTN_LIGHT ?>"><?= $canDonate ? t('Money received') : t('Details') ?></a>
                    <?php if ($canDonate): ?><a href="<?= $link(['edit' => $donor['id']]) ?>#donor-form" class="<?= UI_BTN_LIGHT ?>"><?= t('Edit') ?></a><?php $delete('delete_donor', (int) $donor['id'], 'Remove this donor from the list?'); endif; ?>
                </div>
            </li>
        <?php endforeach; ?></ul>
    </section>
    <?php if ($canDonate): ?>
        <form method="post" id="donor-form" action="<?= $link() ?>" class="<?= UI_CARD ?>">
            <?= csrfField() ?><input type="hidden" name="action" value="donor"><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
            <h2 class="text-lg font-bold text-slate-900"><?= $edit['id'] ? t('Edit donor') : t('Add donor') ?></h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <label class="block text-sm font-medium"><?= t('Name') ?> *<input name="name" required maxlength="100" value="<?= e($edit['name']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <label class="block text-sm font-medium"><?= t('Phone') ?><input name="phone" type="tel" maxlength="30" value="<?= e($edit['phone']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <label class="block text-sm font-medium"><?= t('Address') ?><input name="address" maxlength="255" value="<?= e($edit['address']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <label class="block text-sm font-medium"><?= t('How often') ?><select name="frequency" class="mt-1 <?= UI_INPUT ?>"><?php foreach (DONOR_FREQUENCIES as $value => $label): ?><option value="<?= $value ?>" <?= $edit['frequency'] === $value ? 'selected' : '' ?>><?= t($label) ?></option><?php endforeach; ?></select></label>
                <label class="block text-sm font-medium"><?= t('Usual amount (Tk)') ?><input name="pledge" type="number" min="0" step="1" inputmode="decimal" value="<?= $edit['pledge'] !== null ? (float) $edit['pledge'] : '' ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <label class="block text-sm font-medium"><?= t('Note') ?><input name="note" maxlength="255" value="<?= e($edit['note']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="h-5 w-5" <?= $edit['is_active'] ? 'checked' : '' ?>> <span><?= t('Still gives') ?></span></label>
            </div>
            <button class="mt-4 w-full sm:w-auto <?= UI_BTN ?>"><?= t('Save donor') ?></button>
        </form>
    <?php endif; ?>
<?php else: ?>
    <?php
    $stmt = $pdo->prepare("SELECT c.id, c.name, COALESCE(SUM(d.amount), 0) AS total FROM centers c LEFT JOIN donations d ON d.center_id = c.id AND d.from_organization_id = ? WHERE c.organization_id = ? GROUP BY c.id, c.name ORDER BY c.name");
    $stmt->execute([$account['id'], $account['id']]);
    $schools = $stmt->fetchAll();
    $rows = getGrants($account['id'], $from, $to);
    ?>
    <?php if ($canDonate): ?>
        <form method="post" action="<?= $link() ?>" class="<?= UI_CARD ?>">
            <?= csrfField() ?><input type="hidden" name="action" value="grant">
            <h2 class="text-lg font-bold text-slate-900"><?= t('Give money to run a school') ?></h2>
            <p class="mt-1 text-sm text-slate-600"><?= t('Choose one or more schools. Each one gets this amount, and it appears in their account at once.') ?></p>
            <?php if (!$schools): ?><p class="mt-3 text-sm text-slate-500"><?= t('This organization has no school yet.') ?></p><?php endif; ?>
            <div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3"><?php foreach ($schools as $school): ?><label class="flex min-h-[52px] cursor-pointer items-center gap-3 rounded-xl border border-emerald-200 px-3 py-2 text-sm has-[:checked]:border-emerald-700 has-[:checked]:bg-emerald-50"><input type="checkbox" name="centers[]" value="<?= (int) $school['id'] ?>" class="h-5 w-5 shrink-0"><span class="min-w-0"><b class="block truncate text-slate-900"><?= e($school['name']) ?></b><span class="text-xs text-slate-600"><?= t('Given so far: ৳ %s', money($school['total'])) ?></span></span></label><?php endforeach; ?></div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <label class="block text-sm font-medium"><?= t('Amount for each school (Tk)') ?> *<input type="number" name="amount" required min="1" step="0.01" inputmode="decimal" class="mt-1 <?= UI_INPUT ?>"></label>
                <?php $methodSelect(); $dateInput('donated_on'); ?>
                <label class="block text-sm font-medium"><?= t('Note') ?><input name="note" maxlength="255" class="mt-1 <?= UI_INPUT ?>"></label>
            </div>
            <button class="mt-4 w-full sm:w-auto <?= UI_BTN ?>"><?= t('Give') ?></button>
        </form>
    <?php endif; ?>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Given in %s', monthText($month)) ?> · ৳ <?= money(array_sum(array_column($rows, 'amount'))) ?></h2>
        <?php if (!$rows): ?><p class="mt-3 text-sm text-slate-500"><?= t('Nothing recorded in this month.') ?></p><?php endif; ?>
        <ul class="mt-3 divide-y divide-slate-100"><?php foreach ($rows as $row): ?><li class="flex items-center gap-3 py-3"><span class="min-w-0 flex-1"><b class="block text-slate-900"><?= e($row['center_name']) ?></b><span class="text-sm text-slate-600"><?= e(implode(' · ', array_filter([dayText($row['donated_on']), t($row['method']), $row['note']]))) ?></span></span><b class="shrink-0">৳ <?= money($row['amount']) ?></b><?php if ($canDonate) { $delete('delete_donation', (int) $row['id'], 'Delete this record?'); } ?></li><?php endforeach; ?></ul>
    </section>
<?php endif; ?>
<?php pageEnd(); ?>
