<?php
require_once __DIR__ . '/../../includes/helpers.php';

/**
 * Saves the pranami (Tk) or rice (kg) of one student for one class. Saving the
 * same page again changes the amount instead of adding a second record.
 */
function saveClassOffering(array $session, int $studentId, string $kind, float $value): void
{
    $pdo = getDbConnection();
    if ($value <= 0) {
        $pdo->prepare('DELETE FROM offerings WHERE session_id = ? AND student_id = ? AND kind = ?')
            ->execute([(int) $session['id'], $studentId, $kind]);
        return;
    }
    $isRice = $kind === 'Rice';
    $pdo->prepare(
        'INSERT INTO offerings (center_id, session_id, student_id, year_id, kind, amount, quantity, unit, offered_on, added_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE amount = VALUES(amount), quantity = VALUES(quantity)'
    )->execute([
        (int) $session['center_id'], (int) $session['id'], $studentId, (int) $session['year_id'] ?: null, $kind,
        $isRice ? 0 : $value, $isRice ? $value : 0, $isRice ? 'kg' : null, $session['session_date'], (int) $_SESSION['user_id'],
    ]);
}

/** [student id => ['Pranami' => Tk, 'Rice' => kg]] for one class. */
function getClassOfferings(int $sessionId): array
{
    $stmt = getDbConnection()->prepare('SELECT student_id, kind, amount, quantity FROM offerings WHERE session_id = ? AND student_id IS NOT NULL');
    $stmt->execute([$sessionId]);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[(int) $row['student_id']][$row['kind']] = (float) ($row['kind'] === 'Rice' ? $row['quantity'] : $row['amount']);
    }
    return $map;
}

function getOfferings(int $yearId, int $centerId = 0, int $limit = 200): array
{
    return getDbConnection()->query(
        'SELECT o.*, c.name AS center_name, s.name AS student_name
         FROM offerings o JOIN centers c ON c.id = o.center_id LEFT JOIN students s ON s.id = o.student_id
         WHERE ' . centerScopeSql('o.center_id') . ' AND o.year_id = ' . $yearId . ($centerId ? ' AND o.center_id = ' . $centerId : '') . '
         ORDER BY o.offered_on DESC, o.id DESC LIMIT ' . $limit
    )->fetchAll();
}

/** Totals for a year: money, rice in kg, number of records. */
function offeringTotals(int $yearId, int $centerId = 0): array
{
    return getDbConnection()->query(
        "SELECT COALESCE(SUM(amount), 0) AS money,
                COALESCE(SUM(IF(kind = 'Rice', quantity, 0)), 0) AS rice,
                COUNT(*) AS records
         FROM offerings WHERE " . centerScopeSql('center_id') . ' AND year_id = ' . $yearId . ($centerId ? ' AND center_id = ' . $centerId : '')
    )->fetch();
}
