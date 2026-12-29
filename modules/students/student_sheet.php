<?php
/** Students as an Excel or CSV file: the same columns come out and go back in. */
require_once __DIR__ . '/student_db.php';
require_once __DIR__ . '/../../includes/spreadsheet.php';

const STUDENT_IMPORT_LIMIT = 2000;

/** [key => [heading, other headings that mean the same]] */
const STUDENT_COLUMNS = [
    'student_id' => ['Student ID', ['id', 'student_id']],
    'name' => ['Name', ['student_name', 'studentname']],
    'guardian_name' => ['Guardian name', ['guardian', 'parent_name', 'parentname', 'father_name']],
    'guardian_phone' => ['Guardian phone', ['guardianphone', 'phone', 'guardian_mobile', 'mobile']],
    'dob' => ['Date of birth', ['dob', 'birth_date', 'birthdate']],
    'gender' => ['Gender', ['sex']],
    'center' => ['School', ['center', 'centre', 'center_name', 'school_name', 'study_center']],
    'village' => ['Village', ['village_name', 'villagename']],
    'para' => ['Para', ['neighbourhood', 'neighborhood']],
    'class' => ['Class', ['class_name', 'classname', 'grade']],
    'admission_date' => ['Admission date', ['admissiondate', 'admission']],
    'status' => ['Status', []],
];

/** Same letters, same key: "Guardian Name *" => guardian_name; Bangla letters written in two ways also match. */
function sheetKey(string $text): string
{
    $text = strtr(mb_strtolower(trim($text)), ["\u{09DF}" => "\u{09AF}\u{09BC}", "\u{09DC}" => "\u{09A1}\u{09BC}", "\u{09DD}" => "\u{09A2}\u{09BC}", "\u{200B}" => '', "\u{FEFF}" => '']);
    $text = preg_replace('/\([^)]*\)|\*/', '', $text);
    return trim(preg_replace('/[\s_\-]+/u', '_', $text), '_ ');
}

/** The Bangla of an interface text, whatever language the user has chosen. */
function banglaOf(string $text): string
{
    static $bn = null;
    $bn ??= require dirname(__DIR__, 2) . '/lang/bn.php';
    return $bn[$text] ?? $text;
}

/** The first option whose English, Bangla or other name was typed; null when none matches. */
function sheetChoice(string $typed, array $options): ?string
{
    foreach ($options as $value => $names) {
        foreach ([$value, ...$names] as $name) {
            if (in_array(sheetKey($typed), [sheetKey($name), sheetKey(banglaOf($name))], true)) {
                return $value;
            }
        }
    }
    return null;
}

/** Finds a class by name among the shared ones and the school's own, or adds it to the school. */
function classIdFor(int $centerId, string $name): ?int
{
    $name = mb_substr(trim(preg_replace('/\s+/u', ' ', $name)), 0, 100);
    $key = fn(string $text): string => sheetKey(latinDigits(str_replace(['(', ')'], ' ', $text)));
    if ($centerId <= 0 || $key($name) === '') {
        return null;
    }
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT id, name FROM classes WHERE center_id IS NULL OR center_id = ? ORDER BY center_id, id');
    $stmt->execute([$centerId]);
    foreach ($stmt->fetchAll() as $class) {
        if (in_array($key($name), [$key($class['name']), $key(banglaOf($class['name']))], true)) {
            return (int) $class['id'];
        }
    }
    $pdo->prepare('INSERT INTO classes (name, center_id) VALUES (?, ?)')->execute([$name, $centerId]);
    return (int) $pdo->lastInsertId();
}

/** The class chosen in a student form, or written there after "Write another class". */
function postedClassId(int $centerId): ?int
{
    $chosen = $_POST['class_id'] ?? '';
    if ($chosen === 'new') {
        return classIdFor($centerId, postText('class_name', 100));
    }
    $stmt = getDbConnection()->prepare('SELECT id, name, center_id FROM classes WHERE id = ?');
    $stmt->execute([is_string($chosen) ? (int) $chosen : 0]);
    $class = $stmt->fetch();
    if (!$class || ($class['center_id'] && !centerInScope((int) $class['center_id']))) {
        return null;
    }
    return !$class['center_id'] || (int) $class['center_id'] === $centerId ? (int) $class['id'] : classIdFor($centerId, $class['name']);
}

/** Heading row plus one row for each student that matches the filters. */
function studentSheet(array $filters): Generator
{
    yield [...array_map(fn($column) => t($column[0]), array_values(STUDENT_COLUMNS)), t('Classes attended'), t('Classes held'), t('Verses known')];
    $pdo = getDbConnection();
    $attendance = $pdo->query("SELECT a.student_id, SUM(a.status = 'Present') AS present, COUNT(*) AS total FROM attendance a JOIN sessions ss ON ss.id = a.session_id
        WHERE ss.year_id = " . activeYearId() . ' AND ' . centerScopeSql('ss.center_id') . ' GROUP BY a.student_id')->fetchAll(PDO::FETCH_UNIQUE);
    $verses = $pdo->query('SELECT sv.student_id, COUNT(*) FROM student_verses sv JOIN students s ON s.id = sv.student_id WHERE ' . getStudentScopeFilter('s') . ' GROUP BY sv.student_id')->fetchAll(PDO::FETCH_KEY_PAIR);
    for ($offset = 0; $students = getStudents($filters, null, 1000, $offset); $offset += 1000) {
        foreach ($students as $row) {
            yield [
                $row['student_id'], $row['name'], $row['guardian_name'], $row['guardian_phone'], $row['dob'], $row['gender'] ? t($row['gender']) : '',
                $row['center_name'], $row['village_name'], $row['para'], $row['class_name'] ? t($row['class_name']) : '', $row['admission_date'],
                t($row['status'] === 'Active' ? 'Active' : 'Left the school'),
                (int) ($attendance[$row['id']]['present'] ?? 0), (int) ($attendance[$row['id']]['total'] ?? 0), (int) ($verses[$row['id']] ?? 0),
            ];
        }
    }
}

/** Empty form with one example row. */
function studentTemplate(): array
{
    $example = ['student_id' => '', 'name' => tr('অর্ণব দাস', 'Arnab Das'), 'guardian_name' => tr('সুমিত্রা দাস', 'Sumitra Das'), 'guardian_phone' => '01700000000', 'dob' => '2015-12-25',
        'gender' => t('Male'), 'center' => getScopedCenters()[0]['name'] ?? '', 'village' => '', 'para' => tr('পূর্ব পাড়া', 'Purba Para'), 'class' => '', 'admission_date' => date('Y-m-d'), 'status' => t('Active')];
    return [array_map(fn($column) => t($column[0]), array_values(STUDENT_COLUMNS)), array_values(array_replace(array_fill_keys(array_keys(STUDENT_COLUMNS), ''), $example))];
}

/**
 * Adds or updates students from the rows of a sheet, inside the user's own schools only.
 * A row with a known student ID updates that student (empty cells change nothing);
 * any other row is a new student. The same child written again is skipped.
 * Returns ['added' => int, 'updated' => int, 'errors' => string[]].
 */
function importStudents(array $rows): array
{
    if (count($rows) < 2) {
        throw new RuntimeException('The file needs a heading row and at least one student under it.');
    }
    if (count($rows) - 1 > STUDENT_IMPORT_LIMIT) {
        throw new RuntimeException(t('At most %s students at a time. Please split the file.', num(STUDENT_IMPORT_LIMIT)));
    }
    $headings = array_map(fn($cell) => sheetKey((string) $cell), $rows[0]);
    $at = [];
    foreach (STUDENT_COLUMNS as $key => [$heading, $others]) {
        foreach ([$heading, banglaOf($heading), $key, ...$others] as $name) {
            $found = array_search(sheetKey($name), $headings, true);
            if ($found !== false) {
                $at[$key] = $found;
                break;
            }
        }
    }
    if (!isset($at['name'])) {
        throw new RuntimeException('The file has no “Name” column. Download the template to see the headings.');
    }

    $centers = [];
    foreach (getScopedCenters() as $center) {
        $centers[sheetKey($center['name'])][] = (int) $center['id'];
    }
    $onlyCenter = count($centers) === 1 && count(reset($centers)) === 1 ? reset($centers)[0] : 0;

    $pdo = getDbConnection();
    $byCode = $pdo->prepare('SELECT * FROM students WHERE student_id = ?');
    $sameChild = $pdo->prepare('SELECT 1 FROM students WHERE center_id = ? AND name = ? AND COALESCE(guardian_phone, "") = ? AND COALESCE(guardian_name, "") = ? LIMIT 1');
    $result = ['added' => 0, 'updated' => 0, 'errors' => []];
    $pdo->beginTransaction();
    try {
        foreach (array_slice($rows, 1) as $i => $row) {
            $cell = fn(string $key): string => trim((string) ($row[$at[$key] ?? -1] ?? ''));
            try {
                $code = strtoupper(latinDigits($cell('student_id')));
                $current = null;
                if ($code !== '') {
                    $byCode->execute([$code]);
                    $current = $byCode->fetch() ?: null;
                    if ($current && !centerInScope((int) $current['center_id'])) {
                        throw new RuntimeException(t('the ID %s belongs to a student of another school', $code));
                    }
                }
                $centerId = $current ? (int) $current['center_id'] : $onlyCenter;
                if ($cell('center') !== '') {
                    $matches = $centers[sheetKey($cell('center'))] ?? [];
                    if (!$matches) {
                        throw new RuntimeException(t('the school “%s” is not in your list', $cell('center')));
                    }
                    if (!in_array($centerId, $matches, true)) {
                        if (count($matches) > 1) {
                            throw new RuntimeException(t('more than one school is named “%s”', $cell('center')));
                        }
                        $centerId = $matches[0];
                    }
                }
                if ($centerId === 0) {
                    throw new RuntimeException(t('the school is missing'));
                }
                if (!$current && $cell('name') === '') {
                    throw new RuntimeException(t('the name is missing'));
                }

                $phone = latinDigits($cell('guardian_phone'));
                $phone = preg_match('/^1[3-9]\d{8}$/', $phone) ? '0' . $phone : $phone; // Excel drops the first 0
                $gender = $cell('gender') === '' ? null : sheetChoice($cell('gender'), ['Male' => ['m', 'boy', 'পুরুষ', 'ছেলে'], 'Female' => ['f', 'girl', 'মহিলা', 'মেয়ে']]);
                if ($gender === null && $cell('gender') !== '') {
                    throw new RuntimeException(t('“%s” is not a gender we know', $cell('gender')));
                }
                $status = $cell('status') === '' ? null : sheetChoice($cell('status'), ['Active' => ['a', '1'], 'Inactive' => ['Left the school', 'i', '0']]);
                if ($status === null && $cell('status') !== '') {
                    throw new RuntimeException(t('“%s” is not a status we know', $cell('status')));
                }
                $class = classIdFor($centerId, $cell('class')); // a class not in the list is added to the school

                $typed = array_filter([
                    'name' => mb_substr($cell('name'), 0, 100), 'guardian_name' => mb_substr($cell('guardian_name'), 0, 100), 'guardian_phone' => mb_substr($phone, 0, 30),
                    'dob' => sheetDate($cell('dob')), 'gender' => $gender, 'village_id' => $cell('village') !== '' ? villageIdFor($centerId, mb_substr($cell('village'), 0, 100)) : null,
                    'class_id' => $class, 'admission_date' => sheetDate($cell('admission_date')), 'status' => $status, 'para' => mb_substr($cell('para'), 0, 100),
                ], fn($value) => $value !== null && $value !== '');

                if ($current) {
                    updateStudent((int) $current['id'], [...$current, ...$typed, 'center_id' => $centerId]);
                    $result['updated']++;
                    continue;
                }
                $new = $typed + ['guardian_name' => null, 'guardian_phone' => null, 'dob' => null, 'gender' => null, 'village_id' => null, 'class_id' => null, 'admission_date' => date('Y-m-d'), 'status' => 'Active', 'para' => null];
                $sameChild->execute([$centerId, $new['name'], $new['guardian_phone'] ?? '', $new['guardian_name'] ?? '']);
                if ($sameChild->fetchColumn() !== false) {
                    throw new RuntimeException(t('%s is already there', $new['name']));
                }
                // An ID from another copy of the site is kept, so the file can be used again later.
                $new['student_id'] = preg_match('/^GIT-\d{1,9}$/', $code) ? $code : nextStudentId();
                $new['center_id'] = $centerId;
                createStudent($new);
                $result['added']++;
            } catch (RuntimeException $e) {
                if ($e instanceof PDOException) {
                    error_log('Gitaloy import: ' . $e->getMessage());
                }
                $result['errors'][] = t('Row %s: %s', num($i + 2), $e instanceof PDOException ? t('Please check the information and try again.') : $e->getMessage());
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $result;
}
