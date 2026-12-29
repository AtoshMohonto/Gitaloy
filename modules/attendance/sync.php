<?php
/**
 * Receives one class that was saved on a phone without internet (JSON).
 * GET answers with the user and a fresh token; POST stores the class. Sending the
 * same class twice changes nothing: attendance and pranami are overwritten with the
 * same values and expenses carry a key that is stored once.
 */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/attendance_db.php';
require_once __DIR__ . '/../finance/finance_db.php';
require_once __DIR__ . '/../offerings/offering_db.php';

requirePermission('attendance.manage');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
$answer = function (array $data): never {
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
};
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    $answer(['user' => (int) $_SESSION['user_id'], 'csrf' => csrfToken()]);
}

try {
    $item = json_decode((string) file_get_contents('php://input', false, null, 0, 2097152), true);
    if (!is_array($item) || !validateCsrf($item['csrf'] ?? null)) {
        throw new RuntimeException('Invalid request. Please refresh and try again.');
    }
    $centerId = (int) ($item['center_id'] ?? 0);
    $date = is_string($item['date'] ?? null) ? $item['date'] : '';
    $type = ($item['type'] ?? '') === 'Weekly' ? 'Weekly' : 'Friday';
    if ((int) ($item['user'] ?? 0) !== (int) $_SESSION['user_id'] || !centerInScope($centerId)) {
        throw new RuntimeException('You do not have permission to do this.');
    }
    if (!isValidDateString($date) || $date > date('Y-m-d', strtotime('+1 day'))) {
        throw new RuntimeException('Please enter a valid date.');
    }
    $sent = is_array($item['students'] ?? null) ? $item['students'] : [];
    $notes = mb_substr(trim(is_string($item['notes'] ?? null) ? $item['notes'] : ''), 0, 2000);

    $sessionId = findSession($centerId, $date, $type) ?: createSession([
        'center_id' => $centerId, 'year_id' => activeYearId(), 'teacher_id' => (int) $_SESSION['user_id'], 'session_date' => $date, 'type' => $type, 'notes' => null,
    ]);
    $session = getSessionById($sessionId);
    $statuses = [];
    foreach (getCenterStudents($centerId) as $student) {
        $id = (int) $student['id'];
        if (!is_array($sent[$id] ?? null)) {
            continue; // added after the list was stored on the phone
        }
        $statuses[$id] = !empty($sent[$id]['p']) ? 'Present' : 'Absent';
        foreach (hasPermission('offerings.manage') ? ['m' => 'Pranami', 'r' => 'Rice'] : [] as $key => $kind) {
            $value = $sent[$id][$key] ?? 0;
            if (is_numeric($value) && $value > 0 && $value <= 999999) {
                saveClassOffering($session, $id, $kind, round((float) $value, 2));
            }
        }
    }
    saveAttendance($sessionId, $statuses);
    if ($notes !== '') {
        getDbConnection()->prepare('UPDATE sessions SET notes = ? WHERE id = ?')->execute([$notes, $sessionId]);
    }
    if (hasPermission('fees.manage') && is_array($item['expenses'] ?? null)) {
        saveExpenseRows(['id' => $centerId, 'isSchool' => true], $date, (string) ($item['key'] ?? ''), array_filter($item['expenses'], 'is_array'));
    }
    logActivity('Saved attendance taken without internet on ' . $date, 'attendance');
    $answer(['ok' => true]);
} catch (PDOException $e) {
    error_log('Gitaloy sync: ' . $e->getMessage());
    $answer(['ok' => false, 'error' => t('Please check the information and try again.')]);
} catch (RuntimeException $e) {
    $answer(['ok' => false, 'error' => t($e->getMessage())]);
}
