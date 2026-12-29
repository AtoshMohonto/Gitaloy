<?php
/**
 * What the schools teach: Gita, songs, prayers, instruments and so on.
 * The admin writes for everyone, an organization for all its schools, a teacher for
 * the own school. A teacher can also make an own copy of a lesson that came from
 * above; the copy then replaces it in that school only.
 */
require_once __DIR__ . '/../../includes/helpers.php';

const LESSON_STATES = ['planned' => 'To be taught', 'now' => 'Being taught now', 'done' => 'Finished', 'skip' => 'Not taught here'];
/** Suggestions for the "Kind" box; anything else can be written too. */
const LESSON_KINDS = ['Srimad Bhagavad Gita', 'Gita song', 'Bhajan and kirtan', 'Prayer and mantra', 'Moral lesson', 'Harmonium', 'Tabla and mridanga'];

/** The one school whose lesson states are shown and changed, or 0 when several schools are in view. */
function lessonSchool(): int
{
    return isTeacher() ? (int) (currentUser()['center_id'] ?? 0) : 0;
}

/** @param array{id?:int,kind?:string,year_id?:int|string,class_id?:int|string} $filters */
function getSyllabuses(array $filters = []): array
{
    $school = lessonSchool();
    $sql = "SELECT sy.*, COALESCE(sy.kind, su.name) AS kind_name, cl.name AS class_name, ay.name AS year_name, c.name AS center_name, o.name AS organization_name,
                   COALESCE(p.state, 'planned') AS state,
                   (SELECT COUNT(*) FROM syllabus_progress x WHERE x.syllabus_id = sy.id AND x.state = 'now' AND " . centerScopeSql('x.center_id') . ") AS schools_now,
                   (SELECT COUNT(*) FROM syllabus_progress x WHERE x.syllabus_id = sy.id AND x.state = 'done' AND " . centerScopeSql('x.center_id') . ') AS schools_done,
                   ' . sharedScopeSql('sy', true) . " AS can_edit
            FROM syllabuses sy
            LEFT JOIN classes cl ON cl.id = sy.class_id
            LEFT JOIN subjects su ON su.id = sy.subject_id
            LEFT JOIN academic_years ay ON ay.id = sy.year_id
            LEFT JOIN centers c ON c.id = sy.center_id
            LEFT JOIN organizations o ON o.id = sy.organization_id
            LEFT JOIN syllabus_progress p ON p.syllabus_id = sy.id AND p.center_id = $school
            WHERE " . sharedScopeSql('sy')
        . ($school ? " AND NOT EXISTS (SELECT 1 FROM syllabuses mine WHERE mine.copied_from = sy.id AND mine.center_id = $school)" : '');
    $params = [];
    foreach (['id' => 'sy.id', 'year_id' => 'sy.year_id', 'class_id' => 'sy.class_id', 'kind' => 'COALESCE(sy.kind, su.name)'] as $key => $column) {
        if (!empty($filters[$key])) {
            $sql .= " AND $column = ?";
            $params[] = $filters[$key];
        }
    }
    $stmt = getDbConnection()->prepare($sql . " ORDER BY FIELD(COALESCE(p.state, 'planned'), 'now', 'planned', 'done', 'skip'), kind_name, sy.term, sy.id LIMIT 500");
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Kinds already in use plus the suggestions. */
function lessonKinds(): array
{
    $used = getDbConnection()->query('SELECT DISTINCT COALESCE(sy.kind, su.name) FROM syllabuses sy LEFT JOIN subjects su ON su.id = sy.subject_id WHERE ' . sharedScopeSql('sy'))->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_unique(array_filter([...array_map('t', LESSON_KINDS), ...array_column(getSubjects(), 'name'), ...$used])));
}

const LESSON_COLUMNS = ['title', 'kind', 'description', 'book', 'homework', 'method', 'term', 'class_id', 'year_id'];

function createSyllabus(array $data, ?int $centerId, ?int $organizationId, ?int $copiedFrom = null): int
{
    $pdo = getDbConnection();
    $pdo->prepare('INSERT INTO syllabuses (' . implode(', ', LESSON_COLUMNS) . ', center_id, organization_id, copied_from) VALUES (' . str_repeat('?, ', count(LESSON_COLUMNS)) . '?, ?, ?)')
        ->execute([...array_map(fn($column) => $data[$column] ?? null, LESSON_COLUMNS), $centerId, $organizationId, $copiedFrom]);
    return (int) $pdo->lastInsertId();
}

function updateSyllabus(int $id, array $data): void
{
    getDbConnection()->prepare('UPDATE syllabuses sy SET subject_id = NULL, ' . implode(', ', array_map(fn($column) => "$column = ?", LESSON_COLUMNS)) . ' WHERE sy.id = ? AND ' . sharedScopeSql('sy', true))
        ->execute([...array_map(fn($column) => $data[$column] ?? null, LESSON_COLUMNS), $id]);
}

function deleteSyllabus(int $id): bool
{
    $stmt = getDbConnection()->prepare('DELETE sy FROM syllabuses sy WHERE sy.id = ? AND ' . sharedScopeSql('sy', true));
    $stmt->execute([$id]);
    return $stmt->rowCount() > 0;
}

/** Makes the teacher's own copy of a lesson from the organization or the admin. */
function adaptSyllabus(int $id): int
{
    $school = lessonSchool();
    $lesson = $school ? (getSyllabuses(['id' => $id])[0] ?? null) : null;
    if (!$lesson || $lesson['center_id'] !== null) {
        throw new RuntimeException('This lesson was not found.');
    }
    $lesson['kind'] = $lesson['kind_name'];
    $copy = createSyllabus($lesson, $school, null, $id);
    getDbConnection()->prepare('UPDATE syllabus_progress SET syllabus_id = ? WHERE syllabus_id = ? AND center_id = ?')->execute([$copy, $id, $school]);
    return $copy;
}

function setLessonState(int $id, string $state): void
{
    $school = lessonSchool();
    if (!$school || !isset(LESSON_STATES[$state]) || !getSyllabuses(['id' => $id])) {
        throw new RuntimeException('This lesson was not found.');
    }
    getDbConnection()->prepare('INSERT INTO syllabus_progress (syllabus_id, center_id, state) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE state = VALUES(state)')->execute([$id, $school, $state]);
}
