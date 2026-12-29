<?php
/** Homework and tests: given to a school, an organization or everyone; checked student by student. */
require_once __DIR__ . '/../../includes/helpers.php';

/** Kinds of work and the school option that switches each one off. */
const TASK_KINDS = ['Homework' => 'homework', 'Test' => 'tasks'];

/** Kinds the user's own school uses. */
function usedTaskKinds(): array
{
    return array_keys(array_filter(TASK_KINDS, fn(string $option): bool => schoolUses($option)));
}

/** Newest first, each with how many students did it (done), did not (missed) and are still to be checked (left). */
function getTasks(array $filters = []): array
{
    $pdo = getDbConnection();
    $sql = 'SELECT t.*, cl.name AS class_name, su.name AS subject_name, u.name AS teacher_name, c.name AS center_name, ' . sharedScopeSql('t', true) . ' AS can_edit
            FROM tasks t
            LEFT JOIN classes cl ON cl.id = t.class_id
            LEFT JOIN subjects su ON su.id = t.subject_id
            LEFT JOIN users u ON u.id = t.teacher_id
            LEFT JOIN centers c ON c.id = t.center_id
            WHERE ' . sharedScopeSql('t');
    $params = [];
    foreach (['class_id', 'year_id', 'kind'] as $column) {
        if (!empty($filters[$column])) {
            $sql .= " AND t.$column = ?";
            $params[] = $filters[$column];
        }
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY t.id DESC LIMIT 100');
    $stmt->execute($params);
    $tasks = $stmt->fetchAll();
    if (!$tasks) {
        return [];
    }

    $ids = implode(',', array_map('intval', array_column($tasks, 'id')));
    $checked = $pdo->query("SELECT tr.task_id, SUM(tr.completed) AS done, COUNT(*) AS checked FROM task_results tr JOIN students s ON s.id = tr.student_id
        WHERE tr.task_id IN ($ids) AND s.status = 'Active' AND " . getStudentScopeFilter('s') . ' GROUP BY tr.task_id')->fetchAll(PDO::FETCH_UNIQUE);
    $groups = $pdo->query("SELECT s.center_id, c.organization_id, s.class_id, COUNT(*) AS students FROM students s JOIN centers c ON c.id = s.center_id
        WHERE s.status = 'Active' AND " . getStudentScopeFilter('s') . ' GROUP BY s.center_id, c.organization_id, s.class_id')->fetchAll();
    foreach ($tasks as &$task) {
        $expected = 0;
        foreach ($groups as $group) {
            $sameSchool = $task['center_id'] ? $group['center_id'] == $task['center_id'] : (!$task['organization_id'] || $group['organization_id'] == $task['organization_id']);
            $expected += $sameSchool && (!$task['class_id'] || $group['class_id'] == $task['class_id']) ? (int) $group['students'] : 0;
        }
        $task['done'] = (int) ($checked[$task['id']]['done'] ?? 0);
        $task['missed'] = (int) ($checked[$task['id']]['checked'] ?? 0) - $task['done'];
        $task['left'] = max(0, $expected - $task['done'] - $task['missed']);
    }
    return $tasks;
}

function createTask(array $data): int
{
    $columns = ['kind', 'class_id', 'subject_id', 'year_id', 'teacher_id', 'title', 'description', 'due_date', 'total_marks', 'center_id', 'organization_id'];
    $pdo = getDbConnection();
    $pdo->prepare('INSERT INTO tasks (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')')
        ->execute(array_map(fn(string $column) => $data[$column], $columns));
    return (int) $pdo->lastInsertId();
}

function deleteTask(int $id): bool
{
    $stmt = getDbConnection()->prepare('DELETE t FROM tasks t WHERE t.id = ? AND ' . sharedScopeSql('t', true));
    $stmt->execute([$id]);
    return $stmt->rowCount() > 0;
}

function getTaskById(int $id): ?array
{
    $stmt = getDbConnection()->prepare('SELECT t.*, cl.name AS class_name, su.name AS subject_name FROM tasks t
        LEFT JOIN classes cl ON cl.id = t.class_id LEFT JOIN subjects su ON su.id = t.subject_id WHERE t.id = ? AND ' . sharedScopeSql('t'));
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/** Students of one school who got the work, with their result; completed is null until it is checked. */
function getTaskStudents(array $task, int $centerId): array
{
    $class = $task['class_id'] ? ' AND s.class_id = ' . (int) $task['class_id'] : '';
    $stmt = getDbConnection()->prepare("SELECT s.id, s.name, s.student_id, s.para, tr.completed, tr.obtained_marks, tr.remarks
        FROM students s LEFT JOIN task_results tr ON tr.student_id = s.id AND tr.task_id = ?
        WHERE s.center_id = ? AND ((s.status = 'Active'$class) OR tr.id IS NOT NULL) AND " . getStudentScopeFilter('s') . ' ORDER BY s.name, s.id');
    $stmt->execute([(int) $task['id'], $centerId]);
    return $stmt->fetchAll();
}

/** The date changes only when the result does, so saving a page again does not move old work into this week. */
function saveTaskResult(int $taskId, int $studentId, ?float $obtained, bool $completed, ?string $remarks): bool
{
    return getDbConnection()->prepare(
        'INSERT INTO task_results (task_id, student_id, obtained_marks, completed, remarks, marked_at)
         VALUES (?, ?, ?, ?, ?, NOW())
         ON DUPLICATE KEY UPDATE marked_at = IF(completed = VALUES(completed) AND obtained_marks <=> VALUES(obtained_marks), marked_at, NOW()),
            obtained_marks = VALUES(obtained_marks), completed = VALUES(completed), remarks = VALUES(remarks)'
    )->execute([$taskId, $studentId, $obtained, $completed ? 1 : 0, $remarks]);
}

function deleteTaskResult(int $taskId, int $studentId): bool
{
    return getDbConnection()->prepare('DELETE FROM task_results WHERE task_id = ? AND student_id = ?')->execute([$taskId, $studentId]);
}

/** Work given to one student this year, newest first; completed is null until the teacher checks it. */
function getStudentTasks(array $student, int $limit): array
{
    $kinds = array_filter(TASK_KINDS, fn(string $option): bool => schoolUses($option, (int) $student['center_id']));
    if (!$kinds) {
        return [];
    }
    $stmt = getDbConnection()->prepare("SELECT t.id, t.kind, t.title, t.description, t.due_date, t.total_marks, su.name AS subject_name, tr.completed, tr.obtained_marks, tr.remarks
        FROM tasks t LEFT JOIN subjects su ON su.id = t.subject_id LEFT JOIN task_results tr ON tr.task_id = t.id AND tr.student_id = ?
        WHERE t.kind IN ('" . implode("','", array_keys($kinds)) . "') AND (tr.id IS NOT NULL OR (t.year_id = ? AND (t.class_id IS NULL OR t.class_id = ?)
            AND (t.center_id = ? OR (t.center_id IS NULL AND (t.organization_id IS NULL OR t.organization_id = (SELECT organization_id FROM centers WHERE id = ?))))))
        ORDER BY t.id DESC LIMIT " . $limit);
    $stmt->execute([(int) $student['id'], activeYearId(), (int) $student['class_id'], (int) $student['center_id'], (int) $student['center_id']]);
    return $stmt->fetchAll();
}

/** The list of a student's homework and tests, used on the student's own pages and on the profile. */
function studentTaskList(array $tasks): void
{
    if (!$tasks) {
        echo '<p class="mt-3 text-sm text-slate-500">' . t('No homework or test yet.') . '</p>';
        return;
    }
    echo '<ul class="mt-2 divide-y divide-slate-100">';
    foreach ($tasks as $task) {
        [$label, $color] = match ($task['completed'] === null ? null : (int) $task['completed']) {
            null => [t('Not checked yet'), 'bg-slate-100 text-slate-700'],
            1 => [t('Done'), 'bg-emerald-50 text-emerald-800'],
            default => [t('Not done'), 'bg-rose-50 text-rose-700'],
        };
        $marks = $task['obtained_marks'] !== null && $task['total_marks'] > 0 ? num((float) $task['obtained_marks']) . '/' . num($task['total_marks']) : '';
        $details = array_filter([t($task['kind']), $task['due_date'] ? t('For %s', dateText($task['due_date'])) : '', $marks, $task['remarks']]);
        echo '<li class="flex items-start justify-between gap-3 py-3"><span class="min-w-0"><b class="block text-slate-900">' . htmlspecialchars($task['title']) . '</b>'
            . ($task['description'] ? '<span class="block whitespace-pre-line text-sm text-slate-700">' . htmlspecialchars($task['description']) . '</span>' : '')
            . '<span class="block text-sm text-slate-600">' . htmlspecialchars(implode(' · ', $details)) . '</span></span>'
            . '<span class="shrink-0 rounded-full px-3 py-1 text-xs font-semibold ' . $color . '">' . $label . '</span></li>';
    }
    echo '</ul>';
}
