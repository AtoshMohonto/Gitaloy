<?php
require_once __DIR__ . '/../../includes/helpers.php';

function createFee(array $data): int
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'INSERT INTO fees (student_id, head_id, year_id, period_type, session_id, month, amount, paid_amount, status, due_date, paid_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $data['student_id'],
        $data['head_id'],
        $data['year_id'],
        $data['period_type'],
        $data['session_id'],
        $data['month'],
        $data['amount'],
        $data['paid_amount'],
        $data['status'],
        $data['due_date'],
        $data['paid_at'],
    ]);
    return (int) $pdo->lastInsertId();
}

function getFees(array $filters = []): array
{
    $pdo = getDbConnection();
    $scope = getStudentScopeFilter('s');

    $sql = "SELECT f.*, s.name AS student_name, s.student_id AS student_code, c.name AS center_name,
                   fh.name AS head_name, ss.session_date
            FROM fees f
            JOIN students s ON s.id = f.student_id
            LEFT JOIN centers c ON c.id = s.center_id
            LEFT JOIN fee_heads fh ON fh.id = f.head_id
            LEFT JOIN sessions ss ON ss.id = f.session_id
            WHERE $scope";

    $params = [];
    if (!empty($filters['student_id'])) {
        $sql .= ' AND f.student_id = ?';
        $params[] = (int) $filters['student_id'];
    }
    if (!empty($filters['session_id'])) {
        $sql .= ' AND f.session_id = ?';
        $params[] = (int) $filters['session_id'];
    }
    if (!empty($filters['center_id'])) {
        $sql .= ' AND s.center_id = ?';
        $params[] = (int) $filters['center_id'];
    }
    if (!empty($filters['period_type'])) {
        $sql .= ' AND f.period_type = ?';
        $params[] = $filters['period_type'];
    }
    if (!empty($filters['status'])) {
        $sql .= ' AND f.status = ?';
        $params[] = $filters['status'];
    }
    if (!empty($filters['year_id'])) {
        $sql .= ' AND f.year_id = ?';
        $params[] = (int) $filters['year_id'];
    }

    $sql .= ' ORDER BY f.created_at DESC, f.id DESC LIMIT 500';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getFeeById(int $id): ?array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT f.*, s.name AS student_name, s.student_id AS student_code FROM fees f JOIN students s ON s.id = f.student_id WHERE f.id = ? AND ' . getStudentScopeFilter('s'));
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function updateFeePayment(int $feeId, float $paidAmount, string $status): bool
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('UPDATE fees SET paid_amount = ?, status = ?, paid_at = NOW() WHERE id = ?');
    return $stmt->execute([$paidAmount, $status, $feeId]);
}

/** One admission fee per student per year. */
function hasAdmissionFee(int $studentId, int $yearId): bool
{
    $stmt = getDbConnection()->prepare("SELECT 1 FROM fees WHERE student_id = ? AND year_id = ? AND period_type = 'Admission' LIMIT 1");
    $stmt->execute([$studentId, $yearId]);
    return $stmt->fetchColumn() !== false;
}

function admissionHeadId(): ?int
{
    $id = getDbConnection()->query("SELECT id FROM fee_heads WHERE name IN ('ভর্তি ফি', 'Admission Fee') ORDER BY id LIMIT 1")->fetchColumn();
    return $id ? (int) $id : null;
}

function createAdmissionFee(int $studentId, float $amount, float $paid): int
{
    $paid = min(max($paid, 0), $amount);
    return createFee([
        'student_id' => $studentId,
        'head_id' => admissionHeadId(),
        'year_id' => activeYearId(),
        'period_type' => 'Admission',
        'session_id' => null,
        'month' => null,
        'amount' => $amount,
        'paid_amount' => $paid,
        'status' => feeStatus($amount, $paid),
        'due_date' => null,
        'paid_at' => $paid > 0 ? date('Y-m-d H:i:s') : null,
    ]);
}

function feeStatus(float $amount, float $paid): string
{
    return $paid >= $amount ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid');
}

/** Adds this year's admission fee for every active student of a school who has none yet. */
function createAdmissionFeesForCenter(int $centerId, float $amount): int
{
    $yearId = activeYearId();
    $stmt = getDbConnection()->prepare(
        "SELECT s.id FROM students s WHERE s.center_id = ? AND s.status = 'Active'
         AND NOT EXISTS (SELECT 1 FROM fees f WHERE f.student_id = s.id AND f.year_id = ? AND f.period_type = 'Admission')"
    );
    $stmt->execute([$centerId, $yearId]);
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        createAdmissionFee((int) $id, $amount, 0);
    }
    return count($ids);
}

function deleteFee(int $id): bool
{
    $pdo = getDbConnection();
    return $pdo->prepare('DELETE f FROM fees f JOIN students s ON s.id = f.student_id WHERE f.id = ? AND ' . getStudentScopeFilter('s'))->execute([$id]);
}

function createExpense(array $data): int
{
    $pdo = getDbConnection();
    // INSERT IGNORE: a row whose save_key is already there (a form sent twice) is not added again.
    $stmt = $pdo->prepare('INSERT IGNORE INTO expenses (center_id, organization_id, year_id, user_id, category, description, amount, expense_date, save_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $data['center_id'],
        $data['organization_id'] ?? null,
        $data['year_id'],
        $data['user_id'],
        $data['category'],
        $data['description'],
        $data['amount'],
        $data['expense_date'],
        $data['save_key'] ?? null,
    ]);
    return $stmt->rowCount() > 0 ? (int) $pdo->lastInsertId() : 0;
}

function getExpenses(array $filters = []): array
{
    $pdo = getDbConnection();
    $centerFilter = centerScopeSql('e.center_id');

    $sql = "SELECT e.*, e.center_id, c.name AS center_name, u.name AS user_name
            FROM expenses e
            LEFT JOIN centers c ON c.id = e.center_id
            LEFT JOIN users u ON u.id = e.user_id
            WHERE e.organization_id IS NULL AND $centerFilter";

    $params = [];
    if (!empty($filters['year_id'])) {
        $sql .= ' AND e.year_id = ?';
        $params[] = (int) $filters['year_id'];
    }
    if (!empty($filters['center_id'])) {
        $sql .= ' AND e.center_id = ?';
        $params[] = (int) $filters['center_id'];
    }
    if (!empty($filters['from'])) {
        $sql .= ' AND e.expense_date >= ?';
        $params[] = $filters['from'];
    }
    if (!empty($filters['to'])) {
        $sql .= ' AND e.expense_date <= ?';
        $params[] = $filters['to'];
    }

    $sql .= ' ORDER BY e.expense_date DESC, e.id DESC LIMIT 500';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function deleteExpense(int $id): bool
{
    $pdo = getDbConnection();
    return $pdo->prepare('DELETE FROM expenses WHERE id = ? AND ' . centerScopeSql('center_id'))->execute([$id]);
}

function feeStats(?int $yearId = null): array
{
    $pdo = getDbConnection();
    $scope = getStudentScopeFilter('s');
    $yearFilter = $yearId ? ' AND f.year_id = ' . (int) $yearId : '';

    $stmt = $pdo->query(
        "SELECT COALESCE(SUM(f.amount), 0) AS billed,
                COALESCE(SUM(f.paid_amount), 0) AS collected,
                COUNT(*) AS records,
                COALESCE(SUM(f.status = 'Unpaid'), 0) AS unpaid
         FROM fees f
         JOIN students s ON s.id = f.student_id
         WHERE $scope$yearFilter"
    );
    $row = $stmt->fetch() ?: ['billed' => 0, 'collected' => 0, 'records' => 0, 'unpaid' => 0];
    $row['due'] = round((float) $row['billed'] - (float) $row['collected'], 2);
    return $row;
}

function expenseStats(?int $yearId = null): array
{
    $pdo = getDbConnection();
    $centerFilter = centerScopeSql('e.center_id');
    $yearFilter = $yearId ? ' AND e.year_id = ' . (int) $yearId : '';

    $stmt = $pdo->query(
        "SELECT COALESCE(SUM(e.amount), 0) AS total, COUNT(*) AS records
         FROM expenses e WHERE e.organization_id IS NULL AND $centerFilter$yearFilter"
    );
    return $stmt->fetch() ?: ['total' => 0, 'records' => 0];
}
