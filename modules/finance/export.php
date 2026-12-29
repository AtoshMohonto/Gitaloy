<?php
/** One year of an account as an Excel file: months, days, income, expenses and donors. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/finance_db.php';
require_once __DIR__ . '/../../includes/spreadsheet.php';

requirePermission('donations.view');
$account = openAccount((string) ($_GET['account'] ?? ''), financeAccounts());
if (!$account) {
    header('Location: ' . appBaseUrl() . '/modules/finance/index.php');
    exit;
}
$year = max(2000, min(2100, (int) ($_GET['year'] ?? date('Y'))));
[$from, $to] = ["$year-01-01", "$year-12-31"];
$lines = moneyLines($account);
$table = function (string $format, callable $label) use ($account, $from, $to, $lines): array {
    $sheet = [[t('Date'), ...array_map(fn($line) => t($line[0]), array_values($lines)), t('Left')]];
    foreach (array_reverse(moneyBy($account, $format, $from, $to), true) as $group => $row) {
        [$in, $out] = inAndOut($account, [$row]);
        $sheet[] = [$label($group), ...array_map(fn($key) => $row[$key] ?? 0.0, array_keys($lines)), $in - $out];
    }
    return $sheet;
};
$income = [[t('Date'), t('Donor'), t('Kind'), t('How'), t('Amount'), t('Note')]];
foreach (getDonations($account, $from, $to) as $row) {
    $income[] = [$row['donated_on'], $row['from_name'] ?: $row['donor_name'], $row['from_organization_id'] ? t('From the organization') : t($row['kind']), t($row['method']), (float) $row['amount'], $row['note']];
}
$expenses = [[t('Date'), t('For what'), t('Details'), t('Amount')]];
foreach (getAccountExpenses($account, $from, $to) as $row) {
    $expenses[] = [$row['expense_date'], t($row['category']), $row['description'], (float) $row['amount']];
}
$donors = [[t('Name'), t('Phone'), t('Address'), t('How often'), t('Usual amount (Tk)'), t('Total given'), t('Note')]];
foreach (getDonors($account, date('Y-m')) as $row) {
    $donors[] = [$row['name'], $row['phone'], $row['address'], t(DONOR_FREQUENCIES[$row['frequency']]), $row['pledge'] !== null ? (float) $row['pledge'] : '', (float) $row['total'], $row['note']];
}
logActivity('Downloaded the account of ' . $account['name'], 'finance');
sendSpreadsheet('gitaloy-account-' . $year, [
    t('Months') => $table('%Y-%m', fn($g) => $g), t('Days') => $table('%Y-%m-%d', fn($g) => $g),
    t('Income') => $income, t('Expenses') => $expenses, t('Donors') => $donors,
]);
