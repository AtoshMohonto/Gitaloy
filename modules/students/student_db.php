<?php
require_once __DIR__ . '/../../includes/helpers.php';

function getStudents(array $filters = [], ?string $columns = null, int $limit = 0, int $offset = 0): array
{
    $pdo = getDbConnection();
    $scope = getStudentScopeFilter();
    $joins = getStudentScopeJoins();

    $select = $columns ?? 's.*, c.name AS center_name, cl.name AS class_name,
                   v.name AS village_name, up.name AS upazila_name,
                   d.name AS district_name, dv.name AS division_name';

    $sql = "SELECT $select
            FROM students s
            LEFT JOIN centers c ON c.id = s.center_id
            LEFT JOIN classes cl ON cl.id = s.class_id
            $joins
            WHERE $scope";

    $params = [];

    if (!empty($filters['keyword'])) {
        $sql .= ' AND (s.name LIKE ? OR s.student_id LIKE ? OR s.guardian_name LIKE ? OR s.guardian_phone LIKE ?)';
        $like = '%' . $filters['keyword'] . '%';
        array_push($params, $like, $like, $like, $like);
    }
    if (!empty($filters['division_id'])) {
        $sql .= ' AND dv.id = ?';
        $params[] = (int) $filters['division_id'];
    }
    if (!empty($filters['district_id'])) {
        $sql .= ' AND d.id = ?';
        $params[] = (int) $filters['district_id'];
    }
    if (!empty($filters['upazila_id'])) {
        $sql .= ' AND up.id = ?';
        $params[] = (int) $filters['upazila_id'];
    }
    if (!empty($filters['village_id'])) {
        $sql .= ' AND s.village_id = ?';
        $params[] = (int) $filters['village_id'];
    }
    if (!empty($filters['center_id'])) {
        $sql .= ' AND s.center_id = ?';
        $params[] = (int) $filters['center_id'];
    }
    if (!empty($filters['class_id'])) {
        $sql .= ' AND s.class_id = ?';
        $params[] = (int) $filters['class_id'];
    }
    if (!empty($filters['para'])) {
        $sql .= ' AND s.para = ?';
        $params[] = $filters['para'];
    }
    if (!empty($filters['status'])) {
        $sql .= ' AND s.status = ?';
        $params[] = $filters['status'];
    }

    $sql .= ' ORDER BY s.id ASC';
    if ($limit > 0) {
        $sql .= ' LIMIT ' . $limit . ' OFFSET ' . max(0, $offset);
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getStudentById(int $id): ?array
{
    $pdo = getDbConnection();
    // Students may open their own record and nobody else's.
    $scope = isStudent() ? 's.user_id = ' . (int) ($_SESSION['user_id'] ?? 0) : getStudentScopeFilter();
    $joins = getStudentScopeJoins();
    $stmt = $pdo->prepare("SELECT s.*, c.name AS center_name, cl.name AS class_name,
                                  v.name AS village_name, up.name AS upazila_name,
                                  d.name AS district_name, dv.name AS division_name,
                                  u.username AS login_username
                           FROM students s
                           LEFT JOIN centers c ON c.id = s.center_id
                           LEFT JOIN classes cl ON cl.id = s.class_id
                           LEFT JOIN users u ON u.id = s.user_id
                           $joins
                           WHERE s.id = ? AND $scope");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function getStudentByUserId(int $userId): ?array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT s.*, c.name AS center_name, cl.name AS class_name
         FROM students s
         LEFT JOIN centers c ON c.id = s.center_id
         LEFT JOIN classes cl ON cl.id = s.class_id
         WHERE s.user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function nextStudentId(): string
{
    $pdo = getDbConnection();
    $last = (int) $pdo->query("SELECT MAX(CAST(SUBSTRING(student_id, 5) AS UNSIGNED)) FROM students WHERE student_id LIKE 'GIT-%'")->fetchColumn();
    return 'GIT-' . str_pad((string) ($last + 1), 5, '0', STR_PAD_LEFT);
}

/** The student whose ID was typed: "GIT-00012", "git 12", "১২" or "12"; 0 when it is not an ID in the user's schools. */
function findStudentByCode(string $typed): int
{
    if (!preg_match('/^(GIT[\s-]*)?(\d{1,9})$/', strtoupper(latinDigits(trim($typed))), $m) || ($m[1] === '' && $m[2][0] === '0' && strlen($m[2]) !== 5)) {
        return 0; // a name, or part of a phone number
    }
    $stmt = getDbConnection()->prepare('SELECT s.id FROM students s WHERE s.student_id = ? AND ' . getStudentScopeFilter('s'));
    $stmt->execute(['GIT-' . str_pad((string) (int) $m[2], 5, '0', STR_PAD_LEFT)]);
    return (int) $stmt->fetchColumn();
}

function studentUsernameExists(string $username, ?int $excludeUserId = null): bool
{
    $pdo = getDbConnection();
    if ($excludeUserId === null) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
        $stmt->execute([$username]);
    } else {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id <> ?');
        $stmt->execute([$username, $excludeUserId]);
    }
    return $stmt->fetch() !== false;
}

/** Two teachers may save at the same moment; the second one then takes the next free ID. */
function createStudent(array &$data): int
{
    for ($try = 1; ; $try++) {
        try {
            return insertStudent($data);
        } catch (PDOException $e) {
            if ($try >= 5 || ($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
            $data['student_id'] = nextStudentId();
        }
    }
}

/** Finds the village by name in the school's upazila, or adds it there. */
function villageIdFor(int $centerId, string $name): ?int
{
    if ($name === '') {
        return null;
    }
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT v.upazila_id FROM centers c JOIN villages v ON v.id = c.village_id WHERE c.id = ?');
    $stmt->execute([$centerId]);
    $upazilaId = (int) $stmt->fetchColumn();
    if ($upazilaId === 0) {
        return null; // the school has no place yet
    }
    $stmt = $pdo->prepare('SELECT id FROM villages WHERE upazila_id = ? AND name = ? LIMIT 1');
    $stmt->execute([$upazilaId, $name]);
    $id = (int) $stmt->fetchColumn();
    if ($id === 0) {
        $pdo->prepare('INSERT INTO villages (upazila_id, name) VALUES (?, ?)')->execute([$upazilaId, $name]);
        $id = (int) $pdo->lastInsertId();
    }
    return $id;
}

function insertStudent(array $data): int
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'INSERT INTO students (student_id, name, guardian_name, guardian_phone, dob, gender, village_id, center_id, class_id, admission_date, status, photo, para)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $data['student_id'],
        $data['name'],
        $data['guardian_name'],
        $data['guardian_phone'],
        $data['dob'],
        $data['gender'],
        $data['village_id'],
        $data['center_id'],
        $data['class_id'],
        $data['admission_date'],
        $data['status'],
        $data['photo'] ?? null,
        $data['para'] ?? null,
    ]);
    return (int) $pdo->lastInsertId();
}

const MANY_STUDENTS = 60;

/**
 * Adds several students who share a school, and maybe a para, village or class.
 * $rows: [['name' =>, 'guardian_phone' =>], ...]; rows without a name are left out.
 * Returns [number added, names that were already there].
 */
function createManyStudents(array $rows, array $shared): array
{
    $pdo = getDbConnection();
    $same = $pdo->prepare('SELECT 1 FROM students WHERE center_id = ? AND name = ? AND COALESCE(guardian_phone, "") = ? LIMIT 1');
    $added = 0;
    $known = [];
    $pdo->beginTransaction();
    try {
        foreach (array_slice($rows, 0, MANY_STUDENTS) as $row) {
            if ($row['name'] === '') {
                continue;
            }
            $same->execute([$shared['center_id'], $row['name'], $row['guardian_phone']]);
            if ($same->fetchColumn() !== false) {
                $known[] = $row['name'];
                continue;
            }
            $student = $shared + ['student_id' => nextStudentId(), 'name' => $row['name'], 'guardian_phone' => $row['guardian_phone'] ?: null,
                'guardian_name' => null, 'dob' => null, 'gender' => null, 'admission_date' => date('Y-m-d'), 'status' => 'Active'];
            createStudent($student);
            $added++;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return [$added, $known];
}

function updateStudent(int $id, array $data): bool
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'UPDATE students SET name = ?, guardian_name = ?, guardian_phone = ?, dob = ?, gender = ?,
                village_id = ?, center_id = ?, class_id = ?, admission_date = ?, status = ?, photo = ?, para = ?
         WHERE id = ?'
    );
    return $stmt->execute([
        $data['name'],
        $data['guardian_name'],
        $data['guardian_phone'],
        $data['dob'],
        $data['gender'],
        $data['village_id'],
        $data['center_id'],
        $data['class_id'],
        $data['admission_date'],
        $data['status'],
        $data['photo'] ?? null,
        $data['para'] ?? null,
        $id,
    ]);
}

function deleteStudent(int $id): bool
{
    $pdo = getDbConnection();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT user_id, photo FROM students WHERE id = ?');
        $stmt->execute([$id]);
        [$userId, $photo] = $stmt->fetch(PDO::FETCH_NUM) ?: [null, null];
        $files = array_column(getStudentDocuments($id), 'file_path');
        $files[] = $photo;
        $pdo->prepare('DELETE FROM students WHERE id = ?')->execute([$id]);
        if ($userId) {
            $pdo->prepare('DELETE FROM users WHERE id = ? AND role_id = ' . ROLE_STUDENT)->execute([$userId]);
        }
        $pdo->commit();
        array_map('removeUpload', $files);
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function createStudentLogin(int $studentId, string $username, string $plainPassword, string $name): int
{
    $pdo = getDbConnection();
    $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('INSERT INTO users (name, username, password, role_id, is_active, must_change_password) VALUES (?, ?, ?, ' . ROLE_STUDENT . ', 1, 1)');
    $stmt->execute([$name, $username, $hash]);
    $userId = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE students SET user_id = ? WHERE id = ?')->execute([$userId, $studentId]);
    return $userId;
}

/** Paras already used in the user's schools, for the suggestion list on forms. */
function getParas(): array
{
    return getDbConnection()->query(
        "SELECT DISTINCT s.para FROM students s WHERE s.para IS NOT NULL AND s.para <> '' AND " . getStudentScopeFilter('s') . ' ORDER BY s.para LIMIT 300'
    )->fetchAll(PDO::FETCH_COLUMN);
}

function getStudentDocuments(int $studentId): array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT * FROM student_documents WHERE student_id = ? ORDER BY id');
    $stmt->execute([$studentId]);
    return $stmt->fetchAll();
}

function addStudentDocument(int $studentId, string $filePath): bool
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('INSERT INTO student_documents (student_id, file_path) VALUES (?, ?)');
    return $stmt->execute([$studentId, $filePath]);
}

function deleteStudentDocument(int $docId, int $studentId): void
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT file_path FROM student_documents WHERE id = ? AND student_id = ?');
    $stmt->execute([$docId, $studentId]);
    $path = $stmt->fetchColumn();
    if ($path !== false) {
        $pdo->prepare('DELETE FROM student_documents WHERE id = ?')->execute([$docId]);
        removeUpload($path);
    }
}

function studentStats(): array
{
    $pdo = getDbConnection();
    $scope = getStudentScopeFilter();

    $sql = "SELECT COUNT(*) AS total,
                   COALESCE(SUM(status = 'Active'), 0) AS active,
                   COUNT(DISTINCT s.center_id) AS centers,
                   COUNT(DISTINCT s.class_id) AS classes
            FROM students s WHERE $scope";
    return $pdo->query($sql)->fetch() ?: [];
}

function getStudentAttendanceSummary(int $studentId, ?int $yearId = null): array
{
    $pdo = getDbConnection();
    $params = [$studentId];
    $yearFilter = '';
    if ($yearId) {
        $yearFilter = ' AND ss.year_id = ?';
        $params[] = $yearId;
    }
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(a.status = 'Present'), 0) AS present
         FROM attendance a
         JOIN sessions ss ON ss.id = a.session_id
         WHERE a.student_id = ?$yearFilter"
    );
    $stmt->execute($params);
    $row = $stmt->fetch() ?: ['total' => 0, 'present' => 0];
    $row['rate'] = ((int) $row['total'] > 0) ? round(((int) $row['present'] / (int) $row['total']) * 100, 1) : 0;
    return $row;
}

function getStudentMarksSummary(int $studentId, ?int $yearId = null): array
{
    $pdo = getDbConnection();
    $params = [$studentId];
    $yearFilter = '';
    if ($yearId) {
        $yearFilter = ' AND t.year_id = ?';
        $params[] = $yearId;
    }
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS tasks,
                COALESCE(SUM(tr.completed), 0) AS completed,
                COALESCE(SUM(tr.obtained_marks), 0) AS obtained,
                COALESCE(SUM(IF(tr.obtained_marks IS NULL, 0, t.total_marks)), 0) AS possible
         FROM task_results tr
         JOIN tasks t ON t.id = tr.task_id
         WHERE tr.student_id = ?$yearFilter"
    );
    $stmt->execute($params);
    $row = $stmt->fetch() ?: ['tasks' => 0, 'completed' => 0, 'obtained' => 0, 'possible' => 0];
    $row['avg'] = ((int) $row['tasks'] > 0) ? round((float) $row['obtained'] / (int) $row['tasks'], 1) : 0;
    $row['pct'] = ((float) $row['possible'] > 0) ? round(((float) $row['obtained'] / (float) $row['possible']) * 100, 1) : 0;
    return $row;
}

function getStudentFeeSummary(int $studentId, ?int $yearId = null): array
{
    $pdo = getDbConnection();
    $params = [$studentId];
    $yearFilter = '';
    if ($yearId) {
        $yearFilter = ' AND year_id = ?';
        $params[] = $yearId;
    }
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(amount), 0) AS billed,
                COALESCE(SUM(paid_amount), 0) AS paid,
                COUNT(*) AS records
         FROM fees WHERE student_id = ?$yearFilter"
    );
    $stmt->execute($params);
    $row = $stmt->fetch() ?: ['billed' => 0, 'paid' => 0, 'records' => 0];
    $row['due'] = round((float) $row['billed'] - (float) $row['paid'], 2);
    return $row;
}
