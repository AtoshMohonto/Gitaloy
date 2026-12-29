<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/fee_db.php';
require_once __DIR__ . '/../students/student_db.php';

requirePermission('fees.view');
requirePostPermission('fees.manage');
$canManage = hasPermission('fees.manage');

$pdo = getDbConnection();
$success = null;
$error = null;

$isTeacher = isTeacher();
$teacherCenterId = $isTeacher ? (int) (currentUser()['center_id'] ?? 0) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!validateCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request. Please refresh and try again.';
    } else {
    if ($action === 'create_fee') {
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $headId = (int) ($_POST['head_id'] ?? 0);
        $periodType = in_array($_POST['period_type'] ?? '', ['Friday', 'Monthly'], true) ? $_POST['period_type'] : 'Admission';
        $month = trim($_POST['month'] ?? '');
        $sessionId = (int) ($_POST['session_id'] ?? 0);
        $amount = (float) ($_POST['amount'] ?? 0);
        $paidNow = min(max((float) ($_POST['paid_now'] ?? 0), 0), max($amount, 0));
        $dueDate = trim($_POST['due_date'] ?? '');

        if ($studentId <= 0 || $amount <= 0) {
            $error = 'Student and amount are required.';
            } elseif (!studentInScope($studentId)) {
                $error = 'You do not have permission to do this.';
            } elseif ($periodType === 'Admission' && hasAdmissionFee($studentId, activeYearId())) {
                $error = 'This student already has an admission fee for this year.';
        } elseif ($periodType === 'Monthly' && $month === '') {
            $error = 'Month is required for monthly fees.';
            } elseif ($dueDate !== '' && !isValidDateString($dueDate)) {
                $error = 'Please enter a valid date.';
        } else {
            $status = feeStatus($amount, $paidNow);
            if ($periodType === 'Admission' && $headId <= 0) {
                $headId = (int) admissionHeadId();
            }
            createFee([
                'student_id' => $studentId,
                'head_id' => $headId > 0 ? $headId : null,
                'year_id' => activeYearId(),
                'period_type' => $periodType,
                'session_id' => $sessionId > 0 ? $sessionId : null,
                'month' => $periodType === 'Monthly' ? $month : null,
                'amount' => $amount,
                'paid_amount' => $paidNow,
                'status' => $status,
                'due_date' => $dueDate !== '' ? $dueDate : null,
                'paid_at' => $paidNow > 0 ? date('Y-m-d H:i:s') : null,
            ]);
            $success = 'Fee record created.';
            logActivity('Created fee record for student #' . $studentId . ' (' . number_format($amount, 2) . ' BDT)', 'fees');
        }
    }

    if ($action === 'record_payment') {
        $feeId = (int) ($_POST['fee_id'] ?? 0);
        $payment = (float) ($_POST['payment'] ?? 0);
        $fee = getFeeById($feeId);
        if ($fee && $payment > 0) {
            $newPaid = min(round((float) $fee['paid_amount'] + $payment, 2), (float) $fee['amount']);
            $status = feeStatus((float) $fee['amount'], $newPaid);
            updateFeePayment($feeId, $newPaid, $status);
            $success = 'Payment recorded.';
            logActivity('Recorded payment of ' . number_format($payment, 2) . ' BDT for fee #' . $feeId, 'fees');
        }
    }

    if ($action === 'bulk_admission') {
        $centerId = (int) ($_POST['center_id'] ?? 0);
        $amount = (float) ($_POST['amount'] ?? 0);
        if (!centerInScope($centerId)) {
            $error = 'Please choose a school in your area.';
        } elseif ($amount <= 0) {
            $error = 'Amount must be greater than zero.';
        } else {
            $added = createAdmissionFeesForCenter($centerId, $amount);
            $success = t('Admission fee added for %s students.', num($added));
            logActivity('Added admission fees for ' . $added . ' students at center #' . $centerId, 'fees');
        }
    }

    if ($action === 'delete_fee') {
        deleteFee((int) ($_POST['fee_id'] ?? 0));
        $success = 'Fee record deleted.';
        logActivity('Deleted fee record #' . (int) ($_POST['fee_id'] ?? 0), 'fees');
    }

    if ($action === 'create_expense') {
        $amount = (float) ($_POST['amount'] ?? 0);
        $category = in_array($_POST['category'] ?? '', expenseCategories(), true) ? $_POST['category'] : 'Other';
        $description = trim($_POST['description'] ?? '');
        $centerId = (int) ($_POST['center_id'] ?? 0);
        $expenseDate = isValidDateString(postText('expense_date', 10)) ? postText('expense_date', 10) : date('Y-m-d');

        if ($amount <= 0) {
            $error = 'Expense amount must be greater than zero.';
        } else {
            if ($centerId <= 0 && $isTeacher) {
                $centerId = $teacherCenterId;
            }
            if (!isAdmin() && !centerInScope((int) $centerId)) {
                $error = 'You can only add expenses for your own center.';
            } else {
                createExpense([
                    'center_id' => $centerId > 0 ? $centerId : null,
                    'year_id' => activeYearId(),
                    'user_id' => (int) $_SESSION['user_id'],
                    'category' => $category,
                    'description' => $description,
                    'amount' => $amount,
                    'expense_date' => $expenseDate,
                ]);
                $success = 'Expense recorded.';
                logActivity('Recorded expense: ' . number_format($amount, 2) . ' BDT (' . $category . ')', 'fees');
            }
        }
    }

    if ($action === 'delete_expense') {
        deleteExpense((int) ($_POST['expense_id'] ?? 0));
        $success = 'Expense deleted.';
        logActivity('Deleted expense #' . (int) ($_POST['expense_id'] ?? 0), 'fees');
    }
    }
}

$yearId = (int) ($_GET['year_id'] ?? activeYearId());
$centers = getScopedCenters();
$centerId = count($centers) === 1 ? (int) $centers[0]['id'] : (int) ($_REQUEST['center_id'] ?? 0);
if ($centerId && !centerInScope($centerId)) {
    $centerId = 0;
}
$filters = [
    'center_id' => $centerId ?: '',
    'period_type' => in_array($_GET['period_type'] ?? '', ['Admission', 'Monthly', 'Friday'], true) ? $_GET['period_type'] : '',
    'status' => in_array($_GET['status'] ?? '', ['Paid', 'Partial', 'Unpaid'], true) ? $_GET['status'] : '',
    'year_id' => $yearId,
];
$fees = getFees(array_filter($filters, fn($v) => $v !== ''));
$expenses = getExpenses(array_filter(['year_id' => $yearId, 'center_id' => $centerId]));
$stats = feeStats($yearId);
$estats = expenseStats($yearId);
$years = getAcademicYears();
$students = $canManage && $centerId ? getStudents(['status' => 'Active', 'center_id' => $centerId], 's.id, s.student_id, s.name') : [];
$url = appBaseUrl() . '/modules/fees/index.php' . ($centerId ? '?center_id=' . $centerId : '');
$periodNames = ['Admission' => t('Admission fee'), 'Monthly' => t('Monthly fee'), 'Friday' => t('Friday fee')];
$statusStyle = ['Paid' => 'bg-emerald-100 text-emerald-900', 'Partial' => 'bg-amber-100 text-amber-900', 'Unpaid' => 'bg-rose-100 text-rose-900'];

pageStart(t('Fees & expenses'), t('Fund'), t('Admission fees collected, and what the money was spent on.'));
alerts($success, $error);
?>
<section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <?php statCard(t('Fees to collect'), '৳ ' . money($stats['billed']), 'receipt'); ?>
    <?php statCard(t('Fees collected'), '৳ ' . money($stats['collected']), 'wallet'); ?>
    <?php statCard(t('Fees due'), '৳ ' . money($stats['due']), 'clock'); ?>
    <?php statCard(t('Money spent'), '৳ ' . money($estats['total']), 'arrow-up-right'); ?>
</section>

<section class="<?= UI_CARD ?>">
    <form method="get" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
        <?php if (count($centers) > 1): ?><select name="center_id" aria-label="<?= t('School') ?>" class="<?= UI_INPUT ?>"><?= options($centers, $centerId ?: null, t('All schools')) ?></select><?php endif; ?>
        <select name="period_type" aria-label="<?= t('Kind of fee') ?>" class="<?= UI_INPUT ?>"><option value=""><?= t('All fees') ?></option><?php foreach ($periodNames as $key => $label): ?><option value="<?= $key ?>" <?= $filters['period_type'] === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select>
        <select name="status" aria-label="<?= t('Status') ?>" class="<?= UI_INPUT ?>"><option value=""><?= t('Any status') ?></option><?php foreach (array_keys($statusStyle) as $key): ?><option value="<?= $key ?>" <?= $filters['status'] === $key ? 'selected' : '' ?>><?= t($key) ?></option><?php endforeach; ?></select>
        <select name="year_id" aria-label="<?= t('Year') ?>" class="<?= UI_INPUT ?>"><?= options($years, $yearId) ?></select>
        <button class="<?= UI_BTN_LIGHT ?>"><?= t('Show') ?></button>
    </form>
</section>

<?php if ($canManage): ?>
    <?php if (!$centerId): ?>
        <p class="rounded-xl border border-emerald-200 bg-white px-4 py-3 text-sm text-slate-700"><?= t('Choose one school above to add fees or expenses.') ?></p>
    <?php else: ?>
        <?php $fee = admissionFeeFor($centerId); ?>
        <div class="grid gap-3 lg:grid-cols-3 lg:items-start">
            <details class="<?= UI_CARD ?>">
                <summary class="cursor-pointer py-1 font-bold text-slate-900"><?= t('Admission fee for every student') ?></summary>
                <p class="mt-2 text-sm text-slate-600"><?= t('Adds this year\'s fee for each student who does not have one yet. Nobody is billed twice.') ?></p>
                <form method="post" action="<?= $url ?>" class="mt-3 space-y-3"><?= csrfField() ?><input type="hidden" name="action" value="bulk_admission"><input type="hidden" name="center_id" value="<?= $centerId ?>">
                    <label class="block text-sm font-medium"><?= t('Admission fee (Tk)') ?><input type="number" name="amount" min="1" step="1" required inputmode="decimal" value="<?= $fee > 0 ? $fee : '' ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                    <button class="<?= UI_BTN ?>"><?= t('Add for all') ?></button>
                </form>
            </details>
            <details class="<?= UI_CARD ?>">
                <summary class="cursor-pointer py-1 font-bold text-slate-900"><?= t('Fee for one student') ?></summary>
                <form method="post" action="<?= $url ?>" class="mt-3 space-y-3"><?= csrfField() ?><input type="hidden" name="action" value="create_fee"><input type="hidden" name="center_id" value="<?= $centerId ?>">
                    <label class="block text-sm font-medium"><?= t('Student *') ?><select name="student_id" required class="mt-1 <?= UI_INPUT ?>"><option value=""><?= t('Select') ?></option><?php foreach ($students as $row): ?><option value="<?= (int) $row['id'] ?>"><?= e($row['name']) ?> (<?= e($row['student_id']) ?>)</option><?php endforeach; ?></select></label>
                    <label class="block text-sm font-medium"><?= t('Kind of fee') ?><select name="period_type" class="mt-1 <?= UI_INPUT ?>"><?php foreach ($periodNames as $key => $label): ?><option value="<?= $key ?>"><?= $label ?></option><?php endforeach; ?></select></label>
                    <label class="block text-sm font-medium"><?= t('Fee head') ?><select name="head_id" class="mt-1 <?= UI_INPUT ?>"><?= options(getFeeHeads(), null, '—') ?></select></label>
                    <label class="block text-sm font-medium"><?= t('Month (only for a monthly fee)') ?><input type="month" name="month" class="mt-1 <?= UI_INPUT ?>"></label>
                    <div class="grid grid-cols-2 gap-3"><label class="block text-sm font-medium"><?= t('Amount (Tk) *') ?><input type="number" name="amount" min="1" step="0.01" required inputmode="decimal" class="mt-1 <?= UI_INPUT ?>"></label><label class="block text-sm font-medium"><?= t('Paid now (Tk)') ?><input type="number" name="paid_now" min="0" step="0.01" inputmode="decimal" class="mt-1 <?= UI_INPUT ?>"></label></div>
                    <label class="block text-sm font-medium"><?= t('Last date to pay') ?><input type="date" name="due_date" class="mt-1 <?= UI_INPUT ?>"></label>
                    <button class="<?= UI_BTN ?>"><?= t('Add fee') ?></button>
                </form>
            </details>
            <details class="<?= UI_CARD ?>">
                <summary class="cursor-pointer py-1 font-bold text-slate-900"><?= t('Add an expense') ?></summary>
                <form method="post" action="<?= $url ?>" class="mt-3 space-y-3"><?= csrfField() ?><input type="hidden" name="action" value="create_expense"><input type="hidden" name="center_id" value="<?= $centerId ?>">
                    <label class="block text-sm font-medium"><?= t('For what') ?><select name="category" class="mt-1 <?= UI_INPUT ?>"><?php foreach (expenseCategories() as $category): ?><option value="<?= e($category) ?>"><?= e(t($category)) ?></option><?php endforeach; ?></select></label>
                    <label class="block text-sm font-medium"><?= t('Amount (Tk) *') ?><input type="number" name="amount" min="0.01" step="0.01" required inputmode="decimal" class="mt-1 <?= UI_INPUT ?>"></label>
                    <label class="block text-sm font-medium"><?= t('Details') ?><input name="description" maxlength="255" class="mt-1 <?= UI_INPUT ?>"></label>
                    <label class="block text-sm font-medium"><?= t('Date') ?><input type="date" name="expense_date" required value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                    <button class="<?= UI_BTN ?>"><?= t('Add expense') ?></button>
                </form>
            </details>
        </div>
    <?php endif; ?>
<?php endif; ?>

<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Fees') ?> (<?= num(count($fees)) ?>)</h2>
    <?php if (!$fees): ?><p class="mt-3 text-sm text-slate-500"><?= t('No fees here yet.') ?></p><?php endif; ?>
    <?php if (count($fees) >= 500): ?><p class="mt-2 text-sm text-slate-600"><?= t('Showing the latest 500. Choose a school or status to see fewer.') ?></p><?php endif; ?>
    <ul class="mt-3 divide-y divide-slate-100">
        <?php foreach ($fees as $row): ?>
            <?php $left = round((float) $row['amount'] - (float) $row['paid_amount'], 2); ?>
            <li class="flex flex-wrap items-center gap-3 py-3">
                <div class="min-w-0 flex-1 basis-64">
                    <p class="truncate font-semibold text-slate-900"><?= e($row['student_name']) ?> <span class="ml-1 rounded-full px-2 py-0.5 text-xs font-semibold <?= $statusStyle[$row['status']] ?? '' ?>"><?= t($row['status']) ?></span></p>
                    <p class="text-sm text-slate-600"><?= $periodNames[$row['period_type']] ?? e($row['period_type']) ?><?= $row['month'] ? ' ' . e(num($row['month'])) : '' ?><?= $row['head_name'] && $row['period_type'] !== 'Admission' ? ' · ' . e($row['head_name']) : '' ?> · <?= t('Paid %s of %s', '৳ ' . money($row['paid_amount']), '৳ ' . money($row['amount'])) ?></p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <?php if ($canManage && $left > 0): ?><form method="post" action="<?= $url ?>" class="flex gap-2"><?= csrfField() ?><input type="hidden" name="action" value="record_payment"><input type="hidden" name="fee_id" value="<?= (int) $row['id'] ?>"><input type="number" name="payment" min="0.01" max="<?= $left ?>" step="0.01" required inputmode="decimal" value="<?= $left ?>" aria-label="<?= t('Amount received') ?>" class="<?= UI_INPUT ?> !w-28"><button class="<?= UI_BTN ?> !px-4"><?= t('Received') ?></button></form><?php endif; ?>
                    <?php if ((float) $row['paid_amount'] > 0 && hasPermission('reports.view')): ?><a href="<?= appBaseUrl() ?>/modules/reports/fee_receipt.php?id=<?= (int) $row['id'] ?>" class="<?= UI_BTN_LIGHT ?>"><?= t('Receipt') ?></a><?php endif; ?>
                    <?php if ($canManage): ?><form method="post" action="<?= $url ?>" onsubmit="return confirm(<?= tj('Delete this fee record?') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="delete_fee"><input type="hidden" name="fee_id" value="<?= (int) $row['id'] ?>"><button class="<?= UI_BTN_DANGER ?>"><?= t('Delete') ?></button></form><?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
</section>

<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Expenses') ?></h2>
    <?php if (!$expenses): ?><p class="mt-3 text-sm text-slate-500"><?= t('No expenses yet.') ?></p><?php endif; ?>
    <ul class="mt-3 divide-y divide-slate-100 text-sm">
        <?php foreach ($expenses as $row): ?>
            <li class="flex flex-wrap items-center gap-3 py-3">
                <div class="min-w-0 flex-1"><p class="font-semibold text-slate-900"><?= e(t($row['category'])) ?><?= $row['description'] ? ' — ' . e($row['description']) : '' ?></p><p class="text-slate-600"><?= dateText($row['expense_date']) ?><?= count($centers) > 1 ? ' · ' . e($row['center_name'] ?: '—') : '' ?> · <?= e($row['user_name'] ?: '—') ?></p></div>
                <b>৳ <?= money($row['amount']) ?></b>
                <?php if ($canManage): ?><form method="post" action="<?= $url ?>" onsubmit="return confirm(<?= tj('Delete this expense?') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="delete_expense"><input type="hidden" name="expense_id" value="<?= (int) $row['id'] ?>"><button class="<?= UI_BTN_DANGER ?>"><?= t('Delete') ?></button></form><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php pageEnd(); ?>
