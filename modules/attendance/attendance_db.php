<?php
require_once __DIR__ . '/../../includes/helpers.php';

function getSessions(array $filters = []): array
{
    $pdo = getDbConnection();
    $sessionFilter = centerScopeSql('ss.center_id');

    $sql = "SELECT ss.*, c.name AS center_name, u.name AS teacher_name,
                   (SELECT COUNT(*) FROM attendance a WHERE a.session_id = ss.id) AS marked_count,
                   (SELECT COUNT(*) FROM attendance a WHERE a.session_id = ss.id AND a.status = 'Present') AS present_count
            FROM sessions ss
            LEFT JOIN centers c ON c.id = ss.center_id
            LEFT JOIN users u ON u.id = ss.teacher_id
            WHERE $sessionFilter";

    $params = [];
    if (!empty($filters['center_id'])) {
        $sql .= ' AND ss.center_id = ?';
        $params[] = (int) $filters['center_id'];
    }
    if (!empty($filters['year_id'])) {
        $sql .= ' AND ss.year_id = ?';
        $params[] = (int) $filters['year_id'];
    }
    if (!empty($filters['from'])) {
        $sql .= ' AND ss.session_date >= ?';
        $params[] = $filters['from'];
    }
    if (!empty($filters['to'])) {
        $sql .= ' AND ss.session_date <= ?';
        $params[] = $filters['to'];
    }

    $sql .= ' ORDER BY ss.session_date DESC, ss.id DESC LIMIT 200';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getSessionById(int $id): ?array
{
    $pdo = getDbConnection();
    $sessionFilter = centerScopeSql('ss.center_id');
    $stmt = $pdo->prepare("SELECT ss.*, c.name AS center_name, c.village_id
                           FROM sessions ss
                           LEFT JOIN centers c ON c.id = ss.center_id
                           WHERE ss.id = ? AND $sessionFilter");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function createSession(array $data): int
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('INSERT INTO sessions (center_id, year_id, teacher_id, session_date, type, notes) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $data['center_id'],
        $data['year_id'],
        $data['teacher_id'],
        $data['session_date'],
        date('N', strtotime($data['session_date'])) === '5' ? 'Friday' : 'Weekly',
        $data['notes'],
    ]);
    return (int) $pdo->lastInsertId();
}

/** The class a school held on a date; 0 when there is none. */
function findSession(int $centerId, string $date): int
{
    $stmt = getDbConnection()->prepare('SELECT id FROM sessions WHERE center_id = ? AND session_date = ? ORDER BY id LIMIT 1');
    $stmt->execute([$centerId, $date]);
    return (int) $stmt->fetchColumn();
}

function deleteSession(int $id): void
{
    $pdo = getDbConnection();
    $pdo->prepare('DELETE FROM sessions WHERE id = ?')->execute([$id]);
}

function getCenterStudents(int $centerId, ?int $classId = null): array
{
    $pdo = getDbConnection();
    $sql = 'SELECT s.*, cl.name AS class_name
            FROM students s
            LEFT JOIN classes cl ON cl.id = s.class_id
            WHERE s.center_id = ? AND s.status = "Active"';
    $params = [$centerId];
    if ($classId) {
        $sql .= ' AND s.class_id = ?';
        $params[] = $classId;
    }
    $sql .= ' ORDER BY s.name';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getAttendanceForSession(int $sessionId): array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT student_id, status FROM attendance WHERE session_id = ?');
    $stmt->execute([$sessionId]);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[(int) $row['student_id']] = $row['status'];
    }
    return $map;
}

/** Saves Present/Absent for students of this session's own center; other ids are ignored. */
function saveAttendance(int $sessionId, array $statuses): void
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT s.id FROM students s JOIN sessions ss ON ss.center_id = s.center_id WHERE ss.id = ?');
    $stmt->execute([$sessionId]);
    $allowed = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
    $pdo->beginTransaction();
    try {
        $insert = $pdo->prepare('INSERT INTO attendance (session_id, student_id, status) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status)');
        foreach ($statuses as $studentId => $status) {
            if (isset($allowed[$studentId]) && ($status === 'Present' || $status === 'Absent')) {
                $insert->execute([$sessionId, (int) $studentId, $status]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function attendanceStats(?int $yearId = null): array
{
    $pdo = getDbConnection();
    $centerFilter = centerScopeSql('ss.center_id');
    $yearFilter = $yearId ? ' AND ss.year_id = ' . (int) $yearId : '';

    $stmt = $pdo->query(
        "SELECT COUNT(DISTINCT ss.id) AS sessions,
                COUNT(a.id) AS records,
                COALESCE(SUM(a.status = 'Present'), 0) AS present
         FROM sessions ss
         LEFT JOIN attendance a ON a.session_id = ss.id
         WHERE $centerFilter$yearFilter"
    );
    $row = $stmt->fetch() ?: ['sessions' => 0, 'records' => 0, 'present' => 0];
    $row['rate'] = ((int) $row['records'] > 0) ? round(((int) $row['present'] / (int) $row['records']) * 100, 1) : 0;
    return $row;
}
