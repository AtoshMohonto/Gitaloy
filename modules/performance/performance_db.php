<?php
/** How each Gita school is doing between two dates, one small query per subject. */
require_once __DIR__ . '/../../includes/helpers.php';

/**
 * [center id => row] for every school in the user's area, or only $centerId.
 * Money is filled in only for people who may see it.
 */
function schoolPerformance(string $from, string $to, int $centerId = 0): array
{
    $pdo = getDbConnection();
    $only = fn(string $column): string => centerScopeSql($column) . ($centerId ? " AND $column = $centerId" : '');
    $between = fn(string $column): string => "$column BETWEEN " . $pdo->quote($from) . ' AND ' . $pdo->quote($to);

    $rows = [];
    $schools = $pdo->query('SELECT c.id, c.name, c.organization_id, c.is_active, o.name AS organization_name, v.name AS village_name,
            (SELECT GROUP_CONCAT(u.name SEPARATOR ", ") FROM users u WHERE u.center_id = c.id AND u.role_id = ' . ROLE_TEACHER . ' AND u.is_active = 1) AS teachers
        FROM centers c LEFT JOIN organizations o ON o.id = c.organization_id LEFT JOIN villages v ON v.id = c.village_id WHERE ' . $only('c.id') . ' ORDER BY c.name');
    foreach ($schools as $row) {
        $rows[(int) $row['id']] = $row + ['students' => 0, 'classes' => 0, 'last_class' => null, 'present' => 0, 'marked' => 0, 'verses' => 0, 'new_verses' => 0,
            'learners' => 0, 'rating' => null, 'visits' => 0, 'open_issues' => 0, 'income' => 0.0, 'spent' => 0.0];
    }
    $merge = function (string $sql) use ($pdo, &$rows): void {
        foreach ($pdo->query($sql) as $found) {
            $id = (int) $found['center_id'];
            if (isset($rows[$id])) {
                foreach ($found as $key => $value) {
                    $rows[$id][$key] = in_array($key, ['income', 'spent'], true) ? $rows[$id][$key] + (float) $value : $value;
                }
            }
        }
    };
    $merge("SELECT center_id, COUNT(*) AS students FROM students WHERE status = 'Active' AND " . $only('center_id') . ' GROUP BY center_id');
    $merge('SELECT center_id, COUNT(*) AS classes, MAX(session_date) AS last_class FROM sessions WHERE ' . $between('session_date') . ' AND ' . $only('center_id') . ' GROUP BY center_id');
    $merge("SELECT ss.center_id, SUM(a.status = 'Present') AS present, COUNT(*) AS marked FROM attendance a JOIN sessions ss ON ss.id = a.session_id
        WHERE " . $between('ss.session_date') . ' AND ' . $only('ss.center_id') . ' GROUP BY ss.center_id');
    $merge("SELECT s.center_id, COUNT(*) AS verses, COUNT(DISTINCT sv.student_id) AS learners, SUM(" . $between('sv.known_on') . ") AS new_verses
        FROM student_verses sv JOIN students s ON s.id = sv.student_id WHERE s.status = 'Active' AND " . $only('s.center_id') . ' GROUP BY s.center_id');
    if (hasPermission('inspections.view')) {
        $merge("SELECT center_id, AVG(rating) AS rating, COUNT(*) AS visits, SUM(status = 'Open') AS open_issues FROM inspections WHERE " . $between('visited_on') . ' AND ' . $only('center_id') . ' GROUP BY center_id');
    }
    if (hasPermission('donations.view')) {
        $merge('SELECT center_id, SUM(amount) AS income FROM offerings WHERE ' . $between('offered_on') . ' AND ' . $only('center_id') . ' GROUP BY center_id');
        $merge('SELECT center_id, SUM(amount) AS income FROM donations WHERE center_id IS NOT NULL AND ' . $between('donated_on') . ' AND ' . $only('center_id') . ' GROUP BY center_id');
        $merge('SELECT s.center_id, SUM(f.paid_amount) AS income FROM fees f JOIN students s ON s.id = f.student_id WHERE f.paid_amount > 0 AND ' . $between('DATE(COALESCE(f.paid_at, f.created_at))') . ' AND ' . $only('s.center_id') . ' GROUP BY s.center_id');
        $merge('SELECT center_id, SUM(amount) AS spent FROM expenses WHERE center_id IS NOT NULL AND ' . $between('expense_date') . ' AND ' . $only('center_id') . ' GROUP BY center_id');
    }
    return array_map('withRates', $rows);
}

/** Adds the percentages and averages that are compared. */
function withRates(array $row): array
{
    $row['attendance'] = $row['marked'] > 0 ? $row['present'] / $row['marked'] * 100 : null;
    $row['verses_each'] = $row['students'] > 0 ? $row['verses'] / $row['students'] : null;
    return $row;
}

/** Adds the schools of each organization together; schools without one form their own line (id 0). */
function organizationPerformance(array $schools): array
{
    $groups = [];
    foreach ($schools as $school) {
        $id = (int) $school['organization_id'];
        $group = &$groups[$id];
        $group ??= ['id' => $id, 'name' => $school['organization_name'], 'schools' => 0, 'quiet' => 0, 'students' => 0, 'classes' => 0, 'last_class' => null, 'present' => 0, 'marked' => 0,
            'verses' => 0, 'new_verses' => 0, 'learners' => 0, 'rating' => null, 'visits' => 0, 'open_issues' => 0, 'income' => 0.0, 'spent' => 0.0, 'rating_sum' => 0.0];
        $group['schools']++;
        $group['quiet'] += $school['classes'] > 0 ? 0 : 1;
        foreach (['students', 'classes', 'present', 'marked', 'verses', 'new_verses', 'learners', 'visits', 'open_issues', 'income', 'spent'] as $key) {
            $group[$key] += $school[$key];
        }
        $group['rating_sum'] += (float) $school['rating'] * (int) $school['visits'];
        $group['rating'] = $group['visits'] > 0 ? $group['rating_sum'] / $group['visits'] : null;
        $group['last_class'] = max((string) $group['last_class'], (string) $school['last_class']) ?: null;
        unset($group);
    }
    return array_map('withRates', $groups);
}

/** Sort choices: [key => [label, column, highest first]]. */
const PERFORMANCE_SORTS = [
    'attendance' => ['Attendance', 'attendance'],
    'verses' => ['Verses for each student', 'verses_each'],
    'classes' => ['Classes held', 'classes'],
    'students' => ['Students', 'students'],
];

function sortPerformance(array &$rows, string $sort, bool $lowestFirst): void
{
    $column = PERFORMANCE_SORTS[$sort][1];
    uasort($rows, function ($a, $b) use ($column, $lowestFirst) {
        $order = ($b[$column] ?? -1) <=> ($a[$column] ?? -1);
        return ($lowestFirst ? -$order : $order) ?: strcmp((string) $a['name'], (string) $b['name']);
    });
}

/** Attendance of one school month by month: ['2027-01' => ['present', 'marked', 'classes']]. */
function monthlyAttendance(int $centerId, string $from, string $to): array
{
    $stmt = getDbConnection()->prepare("SELECT DATE_FORMAT(ss.session_date, '%Y-%m') AS m, SUM(a.status = 'Present') AS present, COUNT(a.id) AS marked, COUNT(DISTINCT ss.id) AS classes
        FROM sessions ss LEFT JOIN attendance a ON a.session_id = ss.id WHERE ss.center_id = ? AND ss.session_date BETWEEN ? AND ? GROUP BY m ORDER BY m");
    $stmt->execute([$centerId, $from, $to]);
    return $stmt->fetchAll(PDO::FETCH_UNIQUE);
}

/** [from, to, key] for "this month", "last 3 months" or "this year". */
function performancePeriod(string $key): array
{
    return match ($key) {
        'month' => [date('Y-m-01'), date('Y-m-d'), 'month'],
        'year' => [date('Y-01-01'), date('Y-m-d'), 'year'],
        default => [date('Y-m-d', strtotime('-3 months')), date('Y-m-d'), 'quarter'],
    };
}
const PERFORMANCE_PERIODS = ['month' => 'This month', 'quarter' => 'Last 3 months', 'year' => 'This year'];

/** Orders and groups of the student ranking. */
const RANKING_SORTS = ['score' => 'Everything together', 'attendance' => 'Attendance', 'homework' => 'Homework', 'marks' => 'Marks', 'verses' => 'New verses'];
const RANKING_GROUPS = ['all' => 'All', 'good' => 'Regular and good', 'regular' => 'Regular', 'help' => 'Needs help'];

/**
 * Active students in the user's area (or of one school) with a score out of 100:
 * attendance 40, homework 20, marks 20, new verses 20 (compared with the best of the same school).
 * Parts without anything recorded, or switched off by the school, do not count for or against.
 */
function studentScores(string $from, string $to, int $centerId = 0): array
{
    $pdo = getDbConnection();
    $between = 'BETWEEN ' . $pdo->quote($from) . ' AND ' . $pdo->quote($to);
    $only = fn(string $column): string => centerScopeSql($column) . ($centerId ? " AND $column = $centerId" : '');
    $byStudent = fn(string $sql): array => $pdo->query($sql)->fetchAll(PDO::FETCH_UNIQUE);

    $attendance = $byStudent("SELECT a.student_id, SUM(a.status = 'Present') AS present, COUNT(*) AS total FROM attendance a JOIN sessions ss ON ss.id = a.session_id
        WHERE ss.session_date $between AND " . $only('ss.center_id') . ' GROUP BY a.student_id');
    $work = $byStudent("SELECT tr.student_id, SUM(t.kind = 'Homework') AS given, SUM(t.kind = 'Homework' AND tr.completed = 1) AS done, SUM(tr.obtained_marks) AS got, SUM(IF(tr.obtained_marks IS NULL, 0, t.total_marks)) AS possible
        FROM task_results tr JOIN tasks t ON t.id = tr.task_id JOIN students s ON s.id = tr.student_id WHERE DATE(t.created_at) $between AND " . $only('s.center_id') . ' GROUP BY tr.student_id');
    $verses = $pdo->query("SELECT sv.student_id, COUNT(*) FROM student_verses sv JOIN students s ON s.id = sv.student_id
        WHERE sv.known_on $between AND " . $only('s.center_id') . ' GROUP BY sv.student_id')->fetchAll(PDO::FETCH_KEY_PAIR);
    $rows = $pdo->query("SELECT s.id, s.name, s.student_id, s.para, s.center_id, c.name AS center_name, c.hidden_options FROM students s JOIN centers c ON c.id = s.center_id
        WHERE s.status = 'Active' AND " . $only('s.center_id'))->fetchAll();

    $best = [];
    foreach ($rows as $row) {
        $best[$row['center_id']] = max($best[$row['center_id']] ?? 0, (int) ($verses[$row['id']] ?? 0));
    }
    foreach ($rows as &$row) {
        $uses = fn(string $option): bool => !in_array($option, explode(',', (string) $row['hidden_options']), true);
        $came = $attendance[$row['id']] ?? ['present' => 0, 'total' => 0];
        $did = $work[$row['id']] ?? ['given' => 0, 'done' => 0, 'got' => 0, 'possible' => 0];
        $row['classes'] = (int) $came['total'];
        $row['attendance'] = $came['total'] > 0 ? $came['present'] / $came['total'] * 100 : null;
        $row['homework'] = $uses('homework') && $did['given'] > 0 ? $did['done'] / $did['given'] * 100 : null;
        $row['marks'] = $uses('tasks') && $did['possible'] > 0 ? $did['got'] / $did['possible'] * 100 : null;
        $row['verses'] = $uses('verses') ? (int) ($verses[$row['id']] ?? 0) : null;
        $parts = [[40, $row['attendance']], [20, $row['homework']], [20, $row['marks']], [20, $row['verses'] !== null && $best[$row['center_id']] > 0 ? $row['verses'] / $best[$row['center_id']] * 100 : null]];
        $parts = array_filter($parts, fn($part) => $part[1] !== null);
        $row['score'] = $parts ? array_sum(array_map(fn($part) => $part[0] * $part[1], $parts)) / array_sum(array_column($parts, 0)) : null;
    }
    return $rows;
}

/** Puts the best first and gives each student a place; equal results share a place. */
function rankStudents(array $rows, string $sort = 'score'): array
{
    $value = fn(array $row): ?float => $row[$sort] === null ? null : round((float) $row[$sort], 1);
    usort($rows, fn($a, $b) => (($value($b) ?? -1) <=> ($value($a) ?? -1)) ?: (($b['score'] ?? -1) <=> ($a['score'] ?? -1)) ?: ($b['classes'] <=> $a['classes']) ?: strcmp($a['name'], $b['name']) ?: ($a['id'] <=> $b['id']));
    foreach ($rows as $i => &$row) {
        $same = $i > 0 && $value($rows[$i - 1]) === $value($row);
        $row['rank'] = $value($row) === null ? null : ($same ? $rows[$i - 1]['rank'] : $i + 1);
    }
    return $rows;
}

function inRankingGroup(array $row, string $group): bool
{
    $regular = $row['classes'] >= 3 && $row['attendance'] >= 80;
    return match ($group) {
        'regular' => $regular,
        'good' => $regular && $row['score'] >= 75,
        'help' => ($row['attendance'] !== null && $row['attendance'] < 50) || ($row['score'] !== null && $row['score'] < 40),
        default => true,
    };
}

/** One line with a bar, used for attendance and verses. */
function performanceBar(string $label, ?float $percent, string $value): void
{
    echo '<div class="mt-2 flex items-center gap-3 text-sm"><span class="w-24 shrink-0 text-slate-600">' . htmlspecialchars($label) . '</span><span class="h-2 flex-1 rounded bg-slate-100"><span class="block h-2 rounded bg-emerald-600" style="width:'
        . round(min(100, (float) $percent), 1) . '%"></span></span><span class="w-20 shrink-0 text-right font-semibold">' . htmlspecialchars($value) . '</span></div>';
}
