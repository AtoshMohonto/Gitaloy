<?php
/**
 * Money of one account. An account is a Gita school ("c5") or an organization
 * ("o2"); each keeps its own donors, donations and expenses.
 */
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/../fees/fee_db.php';

const DONATION_METHODS = ['Cash', 'bKash', 'Nagad', 'Rocket', 'Bank', 'Other'];
const DONOR_FREQUENCIES = ['Once' => 'Sometimes', 'Weekly' => 'Every Friday', 'Monthly' => 'Every month', 'Yearly' => 'Every year'];

/** Organizations whose own money the signed-in user may see: all for the admin, else the user's own. */
function financeOrganizations(): array
{
    if (isAdmin()) {
        return getDbConnection()->query('SELECT id, name FROM organizations ORDER BY name')->fetchAll();
    }
    $role = (int) ($_SESSION['role_id'] ?? 0);
    $own = (int) (currentUser()['organization_id'] ?? 0);
    if (!in_array($role, [ROLE_ORG_HEAD, ROLE_ACCOUNTANT], true) || $own === 0) {
        return [];
    }
    $stmt = getDbConnection()->prepare('SELECT id, name FROM organizations WHERE id = ?');
    $stmt->execute([$own]);
    return $stmt->fetchAll();
}

/** [key => name] of every account the user may open. */
function financeAccounts(): array
{
    $accounts = [];
    foreach (financeOrganizations() as $row) {
        $accounts['o' . $row['id']] = $row['name'];
    }
    foreach (getScopedCenters() as $row) {
        $accounts['c' . $row['id']] = $row['name'];
    }
    return $accounts;
}

/** ['key', 'name', 'id', 'isSchool', 'column'] for an account the user may open, else null. */
function openAccount(string $key, array $accounts): ?array
{
    if (!isset($accounts[$key])) {
        return null;
    }
    $isSchool = $key[0] === 'c';
    return ['key' => $key, 'name' => $accounts[$key], 'id' => (int) substr($key, 1), 'isSchool' => $isSchool, 'column' => $isSchool ? 'center_id' : 'organization_id'];
}

/** Money sources and uses of an account: [key => [label, is income, SQL giving date + amount]]. */
function moneyLines(array $account): array
{
    $id = $account['id'];
    if ($account['isSchool']) {
        return [
            'pranami' => ['Pranami of children', true, "SELECT offered_on AS d, amount FROM offerings WHERE center_id = $id AND amount > 0"],
            'donations' => ['Donations', true, "SELECT donated_on AS d, amount FROM donations WHERE center_id = $id AND from_organization_id IS NULL"],
            'grants' => ['From the organization', true, "SELECT donated_on AS d, amount FROM donations WHERE center_id = $id AND from_organization_id IS NOT NULL"],
            'fees' => ['Fees', true, "SELECT DATE(COALESCE(f.paid_at, f.created_at)) AS d, f.paid_amount AS amount FROM fees f JOIN students s ON s.id = f.student_id WHERE s.center_id = $id AND f.paid_amount > 0"],
            'spent' => ['Spent', false, "SELECT expense_date AS d, amount FROM expenses WHERE center_id = $id"],
        ];
    }
    return [
        'pranami' => ['Pranami', true, "SELECT donated_on AS d, amount FROM donations WHERE organization_id = $id AND kind = 'Pranami'"],
        'donations' => ['Donations', true, "SELECT donated_on AS d, amount FROM donations WHERE organization_id = $id AND kind = 'Donation'"],
        'given' => ['Given to schools', false, "SELECT donated_on AS d, amount FROM donations WHERE from_organization_id = $id"],
        'spent' => ['Spent', false, "SELECT expense_date AS d, amount FROM expenses WHERE organization_id = $id"],
    ];
}

/**
 * Totals between two dates, grouped by day ('%Y-%m-%d') or month ('%Y-%m'):
 * [group => [line key => amount]], newest first.
 */
function moneyBy(array $account, string $format, string $from, string $to): array
{
    $pdo = getDbConnection();
    $rows = [];
    foreach (moneyLines($account) as $key => [, , $sql]) {
        $stmt = $pdo->prepare("SELECT DATE_FORMAT(d, '$format') AS g, SUM(amount) AS total FROM ($sql) x WHERE d BETWEEN ? AND ? GROUP BY g");
        $stmt->execute([$from, $to]);
        foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $group => $total) {
            $rows[$group][$key] = (float) $total;
        }
    }
    krsort($rows);
    return $rows;
}

/** Everything that ever came in minus everything that went out. */
function accountBalance(array $account): float
{
    $balance = 0.0;
    foreach (moneyLines($account) as [, $isIncome, $sql]) {
        $total = (float) getDbConnection()->query("SELECT COALESCE(SUM(amount), 0) FROM ($sql) x")->fetchColumn();
        $balance += $isIncome ? $total : -$total;
    }
    return $balance;
}

/** [money in, money out] of rows from moneyBy(). */
function inAndOut(array $account, array $rows): array
{
    $in = $out = 0.0;
    $lines = moneyLines($account);
    foreach ($rows as $row) {
        foreach ($row as $key => $amount) {
            $lines[$key][1] ? $in += $amount : $out += $amount;
        }
    }
    return [$in, $out];
}

/** Donors of an account with what they gave this month and in total. */
function getDonors(array $account, string $month): array
{
    $stmt = getDbConnection()->prepare(
        "SELECT dn.*, COALESCE(SUM(d.amount), 0) AS total, MAX(d.donated_on) AS last_on,
                COALESCE(SUM(IF(DATE_FORMAT(d.donated_on, '%Y-%m') = ?, d.amount, 0)), 0) AS this_month
         FROM donors dn LEFT JOIN donations d ON d.donor_id = dn.id
         WHERE dn.{$account['column']} = ? GROUP BY dn.id ORDER BY dn.is_active DESC, dn.name"
    );
    $stmt->execute([$month, $account['id']]);
    return $stmt->fetchAll();
}

function getDonor(array $account, int $id): ?array
{
    $stmt = getDbConnection()->prepare("SELECT * FROM donors WHERE id = ? AND {$account['column']} = ?");
    $stmt->execute([$id, $account['id']]);
    return $stmt->fetch() ?: null;
}

/** Donations an account received, newest first; for one donor when $donorId is given. */
function getDonations(array $account, string $from, string $to, int $donorId = 0): array
{
    $stmt = getDbConnection()->prepare(
        "SELECT d.*, u.name AS added_by_name, o.name AS from_name FROM donations d
         LEFT JOIN users u ON u.id = d.added_by LEFT JOIN organizations o ON o.id = d.from_organization_id
         WHERE d.{$account['column']} = ? AND d.donated_on BETWEEN ? AND ?" . ($donorId ? ' AND d.donor_id = ' . $donorId : '') . '
         ORDER BY d.donated_on DESC, d.id DESC LIMIT 5000'
    );
    $stmt->execute([$account['id'], $from, $to]);
    return $stmt->fetchAll();
}

function getAccountExpenses(array $account, string $from, string $to): array
{
    $stmt = getDbConnection()->prepare(
        "SELECT x.*, u.name AS user_name FROM expenses x LEFT JOIN users u ON u.id = x.user_id
         WHERE x.{$account['column']} = ? AND x.expense_date BETWEEN ? AND ? ORDER BY x.expense_date DESC, x.id DESC LIMIT 5000"
    );
    $stmt->execute([$account['id'], $from, $to]);
    return $stmt->fetchAll();
}

/** Money an organization gave to its schools. */
function getGrants(int $organizationId, string $from, string $to): array
{
    $stmt = getDbConnection()->prepare(
        'SELECT d.*, c.name AS center_name FROM donations d JOIN centers c ON c.id = d.center_id
         WHERE d.from_organization_id = ? AND d.donated_on BETWEEN ? AND ? ORDER BY d.donated_on DESC, d.id DESC LIMIT 500'
    );
    $stmt->execute([$organizationId, $from, $to]);
    return $stmt->fetchAll();
}

/** A date from the form that is real and not in the future. */
function postPastDate(string $key): string
{
    $date = postText($key, 10);
    if (!isValidDateString($date) || $date > date('Y-m-d')) {
        throw new RuntimeException('Please enter a valid date.');
    }
    return $date;
}

function postPositiveAmount(string $key): float
{
    $amount = (float) postAmount($key);
    if ($amount <= 0) {
        throw new RuntimeException('Amount must be greater than zero.');
    }
    return $amount;
}

function insertDonation(array $row): void
{
    $row += ['year_id' => activeYearId() ?: null, 'added_by' => (int) $_SESSION['user_id'],
        'method' => in_array($_POST['method'] ?? '', DONATION_METHODS, true) ? $_POST['method'] : 'Cash', 'note' => postText('note', 255) ?: null];
    getDbConnection()->prepare('INSERT INTO donations (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')
        ->execute(array_values($row));
}

/** Form boxes for several expenses at once: "Harmonium 5000, Photocopy 60". */
function expenseLines(int $count = 2): void
{
    ?>
    <input type="hidden" name="save_key" value="<?= bin2hex(random_bytes(12)) ?>">
    <div data-lines class="space-y-3">
        <?php for ($i = 0; $i < $count; $i++): ?>
            <div class="grid grid-cols-2 gap-2 rounded-xl bg-slate-50 p-3 sm:grid-cols-4">
                <label class="text-sm"><?= t('Amount (Tk)') ?><input type="number" name="expense_amount[]" min="0" step="0.01" inputmode="decimal" class="mt-1 <?= UI_INPUT ?>"></label>
                <label class="text-sm"><?= t('For what') ?><select name="expense_category[]" class="mt-1 <?= UI_INPUT ?>"><?php foreach (expenseCategories() as $category): ?><option value="<?= e($category) ?>"><?= e(t($category)) ?></option><?php endforeach; ?></select></label>
                <label class="col-span-2 text-sm"><?= t('Details') ?><input name="expense_description[]" maxlength="255" class="mt-1 <?= UI_INPUT ?>"></label>
            </div>
        <?php endfor; ?>
    </div>
    <button type="button" data-add-line class="mt-2 <?= UI_BTN_LIGHT ?>"><i data-lucide="plus" class="h-4 w-4"></i><?= t('One more line') ?></button>
    <?php
}

/**
 * Saves expense rows [['amount', 'category', 'description']]. The same $saveKey
 * is stored only once, so a form sent twice does not double the money.
 */
function saveExpenseRows(array $account, string $date, string $saveKey, array $rows): int
{
    $saveKey = preg_replace('/[^A-Za-z0-9-]/', '', $saveKey) ?: bin2hex(random_bytes(12));
    $saved = 0;
    foreach (array_values($rows) as $i => $row) {
        $amount = trim((string) ($row['amount'] ?? ''));
        if ($amount === '' || (float) $amount == 0.0) {
            continue;
        }
        if (!is_numeric($amount) || (float) $amount < 0 || (float) $amount > 9999999) {
            throw new RuntimeException('Please enter a valid amount.');
        }
        $category = (string) ($row['category'] ?? '');
        $saved += createExpense([
            'center_id' => $account['isSchool'] ? $account['id'] : null, 'organization_id' => $account['isSchool'] ? null : $account['id'],
            'year_id' => activeYearId() ?: null, 'user_id' => (int) $_SESSION['user_id'],
            'category' => in_array($category, expenseCategories(), true) ? $category : 'Other',
            'description' => mb_substr(trim((string) ($row['description'] ?? '')), 0, 255), 'amount' => round((float) $amount, 2),
            'expense_date' => $date, 'save_key' => substr($saveKey, 0, 60) . '-' . $i,
        ]) > 0 ? 1 : 0;
    }
    return $saved;
}

/** The rows typed into expenseLines(). */
function postedExpenseRows(): array
{
    $rows = [];
    foreach ((array) ($_POST['expense_amount'] ?? []) as $i => $amount) {
        $rows[] = ['amount' => is_string($amount) ? $amount : '', 'category' => $_POST['expense_category'][$i] ?? '',
            'description' => is_string($_POST['expense_description'][$i] ?? null) ? $_POST['expense_description'][$i] : ''];
    }
    return $rows;
}

/** "Friday, 1 January 2027" */
function dayText(string $date): string
{
    return t(date('l', strtotime($date))) . ', ' . dateText($date);
}
