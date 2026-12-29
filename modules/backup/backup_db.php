<?php
/**
 * Full backup and restore. A backup is one ZIP file:
 *   data.jsonl  first line = header; then {"table", "columns"} lines, each followed by its rows as JSON lists;
 *               last line = {"end": true}
 *   uploads/... photos and documents
 * Restoring replaces everything on the site with what is in the file.
 */
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/zip.php';

/** A backup placed here with the hosting file manager can be restored without uploading it through the browser. */
const BACKUP_DROP_FILE = 'data/backup.zip';
const BACKUP_FILE_PATTERN = '~^uploads/(?:(?:photos|documents)/)?[A-Za-z0-9][A-Za-z0-9_-]*\.(?:jpe?g|png|webp|gif|pdf)$~';

/** Private messages stay out of backups, or they would live longer than their one month. */
const CHAT_TABLES = ['chat_threads', 'chat_members', 'chat_messages'];

/** Every table of the app, parents before children. Sign-in attempts are not worth keeping. */
function backupTables(): array
{
    preg_match_all('/CREATE TABLE IF NOT EXISTS (\w+)/', (string) file_get_contents(dirname(__DIR__, 2) . '/database_schema.sql'), $m);
    return array_values(array_diff($m[1], ['login_attempts', ...CHAT_TABLES]));
}

/** Column names of a table as they are in this database. */
function tableColumns(string $table): array
{
    return getDbConnection()->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
}

function uploadedFiles(): array
{
    $root = dirname(__DIR__, 2);
    $files = [];
    foreach (['uploads', 'uploads/photos', 'uploads/documents'] as $dir) {
        foreach (is_dir("$root/$dir") ? scandir("$root/$dir") : [] as $name) {
            if (preg_match(BACKUP_FILE_PATTERN, "$dir/$name") && is_file("$root/$dir/$name")) {
                $files[] = "$dir/$name";
            }
        }
    }
    return $files;
}

function writeBackup(string $path, bool $withFiles): void
{
    $zip = new ZipWriter($path);
    $zip->add('data.jsonl', backupLines());
    foreach ($withFiles ? uploadedFiles() : [] as $file) {
        $zip->addFile($file, dirname(__DIR__, 2) . '/' . $file);
    }
    $zip->close();
}

/** @return Generator<string> */
function backupLines(): Generator
{
    $json = fn(mixed $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $pdo = getDbConnection();
    $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT'); // all tables from the same moment
    try {
        yield $json(['app' => 'gitaloy', 'schema' => SCHEMA_VERSION, 'created' => date('c')]);
        foreach (backupTables() as $table) {
            $columns = tableColumns($table);
            yield $json(['table' => $table, 'columns' => $columns]);
            $list = '`' . implode('`, `', $columns) . '`';
            $key = $columns[0] === 'id' ? 'id' : $list;
            for ($offset = 0, $last = 0; ; $offset += 5000) {
                // Tables with an id continue after the last one, which stays fast in large tables.
                $rows = $pdo->query("SELECT $list FROM `$table`" . ($key === 'id' ? " WHERE id > $last ORDER BY id LIMIT 5000" : " ORDER BY $key LIMIT 5000 OFFSET $offset"))->fetchAll(PDO::FETCH_NUM);
                $text = '';
                foreach ($rows as $row) {
                    $text .= $json($row);
                }
                yield $text;
                if (count($rows) < 5000) {
                    break;
                }
                $last = (int) end($rows)[0];
            }
        }
        yield $json(['end' => true]);
    } finally {
        $pdo->exec('ROLLBACK');
    }
}

/** @return Generator<mixed> every line of data.jsonl, decoded */
function readBackupLines(ZipReader $zip): Generator
{
    $rest = '';
    foreach ($zip->chunks('data.jsonl') as $chunk) {
        $lines = explode("\n", $rest . $chunk);
        $rest = (string) array_pop($lines);
        foreach ($lines as $line) {
            yield json_decode($line, true, 16, JSON_THROW_ON_ERROR);
        }
    }
    if ($rest !== '') {
        throw new RuntimeException('This file is damaged.');
    }
}

/**
 * Reads the whole file without changing anything. Returns
 * ['created' => string, 'schema' => int, 'rows' => [table => count], 'files' => int].
 */
function checkBackup(ZipReader $zip): array
{
    if (!$zip->has('data.jsonl')) {
        throw new RuntimeException('This is not a Gitaloy backup.');
    }
    $known = array_flip(backupTables());
    $info = null;
    $rows = [];
    $table = null;
    $width = 0;
    $ended = false;
    try {
        foreach (readBackupLines($zip) as $line) {
            if (!is_array($line) || $ended) {
                throw new RuntimeException('This file is damaged.');
            }
            if ($info === null) {
                if (($line['app'] ?? '') !== 'gitaloy') {
                    throw new RuntimeException('This is not a Gitaloy backup.');
                }
                if ((int) $line['schema'] > SCHEMA_VERSION) {
                    throw new RuntimeException('This backup comes from a newer version of Gitaloy. Update this site first.');
                }
                $info = ['created' => (string) $line['created'], 'schema' => (int) $line['schema']];
            } elseif (isset($line['table'])) {
                $table = (string) $line['table'];
                if (!isset($known[$table]) || isset($rows[$table]) || array_diff((array) $line['columns'], tableColumns($table))) {
                    throw new RuntimeException('This is not a Gitaloy backup.');
                }
                $rows[$table] = 0;
                $width = count($line['columns']);
            } elseif (isset($line['end'])) {
                $ended = true;
            } else {
                if ($table === null || count($line) !== $width) {
                    throw new RuntimeException('This file is damaged.');
                }
                $rows[$table]++;
            }
        }
    } catch (JsonException $e) {
        throw new RuntimeException('This file is damaged.');
    }
    if (!$ended || empty($rows['users']) || empty($rows['roles']) || empty($rows['settings'])) {
        throw new RuntimeException('This file is damaged.');
    }
    $files = count(array_filter($zip->names(), fn($name) => preg_match(BACKUP_FILE_PATTERN, $name) === 1));
    return $info + ['rows' => $rows, 'files' => $files];
}

/** Replaces all data with the backup. Either everything is restored or nothing changes. */
function restoreBackup(ZipReader $zip): array
{
    $info = checkBackup($zip);
    $pdo = getDbConnection();
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $pdo->beginTransaction();
    try {
        foreach ([...CHAT_TABLES, ...array_reverse(backupTables())] as $table) {
            $pdo->exec("DELETE FROM `$table`");
        }
        $table = null;
        $head = '';
        $batch = [];
        $flush = function () use (&$batch, &$head, $pdo): void {
            if ($batch) {
                $marks = '(' . implode(',', array_fill(0, count($batch[0]), '?')) . ')';
                $pdo->prepare($head . implode(',', array_fill(0, count($batch), $marks)))->execute(array_merge(...$batch));
                $batch = [];
            }
        };
        foreach (readBackupLines($zip) as $line) {
            if (isset($line['app']) || isset($line['end'])) {
                continue;
            }
            if (isset($line['table'])) {
                $flush();
                $head = 'INSERT INTO `' . $line['table'] . '` (`' . implode('`, `', $line['columns']) . '`) VALUES ';
                continue;
            }
            $batch[] = array_values($line);
            if (count($batch) >= 300) {
                $flush();
            }
        }
        $flush();
        if ($pdo->query('SELECT 1 FROM users WHERE role_id = ' . ROLE_ADMIN . ' AND is_active = 1 LIMIT 1')->fetchColumn() === false) {
            throw new RuntimeException('This backup has no admin account, so it was not restored.');
        }
        // The version of the backup stays, so the next page view runs any upgrade it still needs.
        $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES ("schema_version", ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)')->execute([(string) $info['schema']]);
        $pdo->exec("DELETE FROM settings WHERE skey = 'cache_home'");
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    $info['restored_files'] = 0;
    $root = dirname(__DIR__, 2);
    foreach ($zip->names() as $name) {
        if (preg_match(BACKUP_FILE_PATTERN, $name) !== 1) {
            continue;
        }
        if (!is_dir(dirname("$root/$name"))) {
            mkdir(dirname("$root/$name"), 0755, true);
        }
        $out = @fopen("$root/$name", 'wb');
        if (!$out) {
            continue;
        }
        foreach ($zip->chunks($name) as $chunk) {
            fwrite($out, $chunk);
        }
        fclose($out);
        $info['restored_files']++;
    }
    return $info;
}

/** The largest upload this server accepts, in bytes. */
function uploadLimit(): int
{
    $bytes = function (string $key): int {
        $value = trim((string) ini_get($key));
        $number = (int) $value;
        return match (strtoupper(substr($value, -1))) {
            'G' => $number * 1073741824, 'M' => $number * 1048576, 'K' => $number * 1024, default => $number,
        };
    };
    return min($bytes('upload_max_filesize'), $bytes('post_max_size') ?: PHP_INT_MAX);
}

/** Everything as readable Excel sheets; passwords are left out. */
function allSheets(): array
{
    $pdo = getDbConnection();
    $sheet = function (array $headings, string $sql) use ($pdo): Generator {
        yield array_map('t', $headings);
        $rows = $pdo->query($sql);
        while ($row = $rows->fetch(PDO::FETCH_NUM)) {
            yield $row;
        }
    };
    return [
        t('Organizations') => $sheet(['Name', 'Contact person', 'Phone', 'Email', 'Address'], 'SELECT name, contact_name, phone, email, address FROM organizations ORDER BY name'),
        t('Gita schools') => $sheet(['School', 'Organization', 'Division', 'District', 'Upazila', 'Village', 'Para', 'Class day', 'Class time'],
            'SELECT c.name, o.name, dv.name, d.name, up.name, v.name, c.para, c.class_day, c.class_time FROM centers c LEFT JOIN organizations o ON o.id = c.organization_id ' . getCenterScopeJoins('c') . ' ORDER BY c.name'),
        t('Accounts') => $sheet(['Name', 'Username', 'Phone', 'Role', 'School', 'Organization'],
            'SELECT u.name, u.username, u.phone, r.name, c.name, o.name FROM users u LEFT JOIN roles r ON r.id = u.role_id LEFT JOIN centers c ON c.id = u.center_id LEFT JOIN organizations o ON o.id = COALESCE(u.organization_id, c.organization_id) ORDER BY u.name'),
        t('Students') => studentSheet([]),
        t('Verses') => $sheet(['Student ID', 'Student', 'Chapter', 'Verse', 'Date'], 'SELECT s.student_id, s.name, sv.chapter, sv.verse, sv.known_on FROM student_verses sv JOIN students s ON s.id = sv.student_id ORDER BY s.student_id, sv.chapter, sv.verse'),
        t('Attendance') => $sheet(['Date', 'School', 'Student ID', 'Student', 'Status'], 'SELECT ss.session_date, c.name, s.student_id, s.name, a.status FROM attendance a JOIN sessions ss ON ss.id = a.session_id JOIN students s ON s.id = a.student_id JOIN centers c ON c.id = ss.center_id ORDER BY ss.session_date DESC, c.name, s.name LIMIT 500000'),
        t('Pranami & offerings') => $sheet(['Date', 'School', 'Student', 'Donor', 'Kind', 'Amount', 'Quantity', 'Note'], 'SELECT f.offered_on, c.name, s.name, f.donor_name, f.kind, f.amount, f.quantity, f.note FROM offerings f JOIN centers c ON c.id = f.center_id LEFT JOIN students s ON s.id = f.student_id ORDER BY f.offered_on DESC'),
        t('Donations') => $sheet(['Date', 'School', 'Organization', 'Donor', 'Kind', 'Amount', 'How', 'Note'], 'SELECT d.donated_on, c.name, o.name, d.donor_name, d.kind, d.amount, d.method, d.note FROM donations d LEFT JOIN centers c ON c.id = d.center_id LEFT JOIN organizations o ON o.id = d.organization_id ORDER BY d.donated_on DESC'),
        t('Donors') => $sheet(['Name', 'Phone', 'Address', 'School', 'Organization', 'Usual amount (Tk)'], 'SELECT dn.name, dn.phone, dn.address, c.name, o.name, dn.pledge FROM donors dn LEFT JOIN centers c ON c.id = dn.center_id LEFT JOIN organizations o ON o.id = dn.organization_id ORDER BY dn.name'),
        t('Expenses') => $sheet(['Date', 'School', 'Organization', 'For what', 'Details', 'Amount'], 'SELECT e.expense_date, c.name, o.name, e.category, e.description, e.amount FROM expenses e LEFT JOIN centers c ON c.id = e.center_id LEFT JOIN organizations o ON o.id = e.organization_id ORDER BY e.expense_date DESC'),
        t('Fees') => $sheet(['Student ID', 'Student', 'School', 'Kind', 'Amount', 'Paid', 'Status'], 'SELECT s.student_id, s.name, c.name, f.period_type, f.amount, f.paid_amount, f.status FROM fees f JOIN students s ON s.id = f.student_id JOIN centers c ON c.id = s.center_id ORDER BY s.student_id'),
        t('Instruments') => $sheet(['School', 'Name', 'Number', 'Condition', 'Price', 'Note'], 'SELECT c.name, i.name, i.quantity, i.state, i.price, i.note FROM instruments i JOIN centers c ON c.id = i.center_id ORDER BY c.name, i.name'),
    ];
}
