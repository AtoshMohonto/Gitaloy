<?php
/**
 * Database install and upgrade. Runs once per SCHEMA_VERSION, never on a normal
 * page view. To change the database: edit database_schema.sql, add the matching
 * step below for databases that already exist, and raise SCHEMA_VERSION.
 */
const SCHEMA_VERSION = 6;

function runMigrations(PDO $pdo): void
{
    // Only one visitor may upgrade at a time.
    if ((int) $pdo->query("SELECT GET_LOCK(CONCAT(DATABASE(), '_migrate'), 30)")->fetchColumn() !== 1) {
        throw new RuntimeException('The database is being updated. Please try again in a minute.');
    }

    try {
        $from = installedSchemaVersion($pdo);
        if ($from >= SCHEMA_VERSION) {
            return;
        }

        $hadRoles = tableExists($pdo, 'role_permissions')
            && (int) $pdo->query('SELECT COUNT(*) FROM role_permissions')->fetchColumn() > 0;

        // Older tables get their new columns first; brand-new ones come from the schema file.
        if (tableExists($pdo, 'users')) {
            if ($from < 2) {
                migrateToVersion2($pdo);
            }
            migrateToVersion3($pdo);
            migrateToVersion4($pdo);
            if (tableExists($pdo, 'centers')) { // version 5: rules of a school, and what it does not use
                addColumnIfMissing($pdo, 'centers', 'hidden_options', 'VARCHAR(255) DEFAULT NULL');
                addColumnIfMissing($pdo, 'centers', 'rules', 'TEXT DEFAULT NULL');
                $pdo->exec("ALTER TABLE centers MODIFY class_day VARCHAR(100) DEFAULT 'Friday'"); // version 6: several days a week
            }
            if (tableExists($pdo, 'sessions')) {
                addColumnIfMissing($pdo, 'sessions', 'food', 'VARCHAR(255) DEFAULT NULL');
            }
            if (tableExists($pdo, 'classes')) { // version 6: classes a school wrote itself, homework apart from tests
                addColumnIfMissing($pdo, 'classes', 'center_id', 'INT DEFAULT NULL');
            }
            if (tableExists($pdo, 'tasks')) {
                addColumnIfMissing($pdo, 'tasks', 'kind', "VARCHAR(20) NOT NULL DEFAULT 'Homework'");
            }
            if (tableExists($pdo, 'task_results')) { // no marks written is not the same as 0 marks
                $pdo->exec('ALTER TABLE task_results MODIFY obtained_marks DECIMAL(5,2) DEFAULT NULL');
            }
        }
        $sql = file_get_contents(dirname(__DIR__) . '/database_schema.sql');
        if ($sql === false) {
            throw new RuntimeException('database_schema.sql is missing.');
        }
        $sql = preg_replace('/^--.*$/m', '', $sql);
        foreach (array_filter(array_map('trim', explode(";\n", str_replace("\r\n", "\n", $sql)))) as $statement) {
            $pdo->exec(rtrim($statement, ';'));
        }

        grantDefaultPermissions($pdo, $hadRoles, $from);
        seedDefaults($pdo);

        $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES ("schema_version", ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)')
            ->execute([(string) SCHEMA_VERSION]);
    } finally {
        $pdo->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '_migrate'))");
    }
}

function installedSchemaVersion(PDO $pdo): int
{
    try {
        return (int) $pdo->query('SELECT svalue FROM settings WHERE skey = "schema_version"')->fetchColumn();
    } catch (PDOException $e) {
        return 0; // no settings table yet
    }
}

function tableExists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$table]);
    return $stmt->fetchColumn() !== false;
}

function addColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): void
{
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $stmt->execute([$table, $column]);
    if ($stmt->fetchColumn() === false) {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}

function addIndexIfMissing(PDO $pdo, string $table, string $index, string $columns): void
{
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1');
    $stmt->execute([$table, $index]);
    if ($stmt->fetchColumn() === false) {
        $pdo->exec("ALTER TABLE `$table` ADD INDEX `$index` ($columns)");
    }
}

/** Version 1 (before December 2026) had no organizations, offerings or inspections. */
function migrateToVersion2(PDO $pdo): void
{
    $columns = [
        ['divisions', 'name_en', 'VARCHAR(100) DEFAULT NULL'],
        ['divisions', 'code', 'VARCHAR(10) DEFAULT NULL'],
        ['districts', 'name_en', 'VARCHAR(100) DEFAULT NULL'],
        ['upazilas', 'name_en', 'VARCHAR(100) DEFAULT NULL'],
        ['classes', 'age_min', 'INT DEFAULT NULL'],
        ['classes', 'age_max', 'INT DEFAULT NULL'],
        ['centers', 'organization_id', 'INT DEFAULT NULL'],
        ['centers', 'para', 'VARCHAR(100) DEFAULT NULL'],
        ['centers', 'class_day', "VARCHAR(20) DEFAULT 'Friday'"],
        ['centers', 'class_time', 'VARCHAR(50) DEFAULT NULL'],
        ['centers', 'admission_fee', 'DECIMAL(10,2) DEFAULT NULL'],
        ['centers', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1'],
        ['users', 'photo', 'VARCHAR(255) DEFAULT NULL'],
        ['users', 'organization_id', 'INT DEFAULT NULL'],
        ['users', 'must_change_password', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ['users', 'request_note', 'VARCHAR(500) DEFAULT NULL'],
        ['students', 'photo', 'VARCHAR(255) DEFAULT NULL'],
        ['students', 'xp_total', 'INT NOT NULL DEFAULT 0'],
        ['students', 'para', 'VARCHAR(100) DEFAULT NULL'],
        ['syllabuses', 'organization_id', 'INT DEFAULT NULL'],
        ['syllabuses', 'center_id', 'INT DEFAULT NULL'],
        ['tasks', 'organization_id', 'INT DEFAULT NULL'],
        ['tasks', 'center_id', 'INT DEFAULT NULL'],
        ['distribution_plans', 'organization_id', 'INT DEFAULT NULL'],
    ];
    foreach ($columns as [$table, $column, $definition]) {
        if (tableExists($pdo, $table)) {
            addColumnIfMissing($pdo, $table, $column, $definition);
        }
    }
    $pdo->exec("ALTER TABLE fees MODIFY period_type ENUM('Friday','Monthly','Admission') NOT NULL DEFAULT 'Admission'");

    $indexes = [
        ['users', 'idx_users_username', 'username'],
        ['users', 'idx_users_email', 'email'],
        ['users', 'idx_users_org', 'organization_id'],
        ['users', 'idx_users_center', 'center_id'],
        ['centers', 'idx_centers_org', 'organization_id'],
        ['students', 'idx_students_center_status', 'center_id, status'],
        ['sessions', 'idx_sessions_center_date', 'center_id, session_date'],
        ['attendance', 'idx_attendance_totals', 'session_id, student_id, status'], // totals without reading the table
        ['fees', 'idx_fees_year_status', 'year_id, status'],
        ['expenses', 'idx_expenses_year', 'year_id, expense_date'],
        ['activity_log', 'idx_activity_created', 'created_at'],
        ['content_blocks', 'idx_blocks_section', 'section, is_active, sort_order'],
    ];
    foreach ($indexes as [$table, $index, $cols]) {
        if (tableExists($pdo, $table)) {
            addIndexIfMissing($pdo, $table, $index, $cols);
        }
    }

    // Accounts still using a published default password must choose a new one.
    $stmt = $pdo->query('SELECT id, password FROM users WHERE must_change_password = 0');
    $flag = $pdo->prepare('UPDATE users SET must_change_password = 1 WHERE id = ?');
    foreach ($stmt->fetchAll() as $row) {
        if (password_verify('admin123', $row['password']) || password_verify('gitaloy123', $row['password'])) {
            $flag->execute([$row['id']]);
        }
    }
}

/** Version 3: donors, money of organizations, verses known by heart, instruments, easy approval. */
function migrateToVersion3(PDO $pdo): void
{
    addColumnIfMissing($pdo, 'users', 'request_data', 'TEXT DEFAULT NULL');
    if (tableExists($pdo, 'expenses')) {
        addColumnIfMissing($pdo, 'expenses', 'organization_id', 'INT DEFAULT NULL');
        addColumnIfMissing($pdo, 'expenses', 'save_key', 'VARCHAR(80) DEFAULT NULL UNIQUE');
        addIndexIfMissing($pdo, 'expenses', 'idx_expenses_center_date', 'center_id, expense_date');
        addIndexIfMissing($pdo, 'expenses', 'idx_expenses_org_date', 'organization_id, expense_date');
    }
}

/** Version 4: messages between teachers and organizers, principles, fuller syllabus. */
function migrateToVersion4(PDO $pdo): void
{
    addColumnIfMissing($pdo, 'users', 'chat_open', 'TINYINT(1) NOT NULL DEFAULT 0');
    if (tableExists($pdo, 'organizations')) {
        addColumnIfMissing($pdo, 'organizations', 'principles', 'TEXT DEFAULT NULL');
    }
    if (tableExists($pdo, 'syllabuses')) {
        foreach (['kind' => 'VARCHAR(100)', 'book' => 'VARCHAR(255)', 'homework' => 'TEXT', 'method' => 'TEXT', 'copied_from' => 'INT'] as $column => $type) {
            addColumnIfMissing($pdo, 'syllabuses', $column, "$type DEFAULT NULL");
        }
    }
}

/** Each step only adds what is new in it, so choices made on the roles page stay as they are. */
function grantDefaultPermissions(PDO $pdo, bool $hadRoles, int $from): void
{
    $fourth = array_fill_keys([1, 2, 3, 4, 5, 7, 8], [42]);
    $third = [
        1 => range(35, 41),
        2 => range(35, 41),
        3 => range(35, 41),
        4 => [36, 37, 38, 40],
        5 => range(35, 41),
        7 => range(35, 41),
        8 => [38, 40],
    ];
    $second = [
        1 => range(30, 34),
        2 => [30, 31, 32, 33, 34],
        3 => [30, 31, 32, 33, 34],
        4 => [31, 32],
        5 => [31, 32, 33],
        7 => array_merge(range(1, 17), [25, 26, 27, 28], range(30, 34)),
        8 => [1, 2, 5, 7, 9, 11, 13, 14, 16, 25, 27, 31, 33, 34],
    ];
    $first = [
        1 => range(1, 29),
        2 => array_merge(range(1, 17), [25, 26, 27, 28]),
        3 => array_merge(range(1, 17), [25, 26, 27, 28]),
        4 => array_merge(range(1, 13), [16, 17, 25, 27]),
        5 => array_merge(range(1, 13), [16, 25, 26, 27, 28]),
        6 => [1, 25, 27, 29],
    ];
    $stmt = $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
    foreach (array_filter([$hadRoles ? null : $first, $from < 2 ? $second : null, $from < 3 ? $third : null, $from < 4 ? $fourth : null]) as $set) {
        foreach ($set as $roleId => $ids) {
            foreach ($ids as $id) {
                $stmt->execute([$roleId, $id]);
            }
        }
    }
}

function tableIsEmpty(PDO $pdo, string $table): bool
{
    return $pdo->query("SELECT 1 FROM `$table` LIMIT 1")->fetchColumn() === false;
}

function seedDefaults(PDO $pdo): void
{
    if ($pdo->query('SELECT 1 FROM users WHERE role_id = 1 LIMIT 1')->fetchColumn() === false) {
        $pdo->prepare('INSERT INTO users (name, username, email, password, role_id, must_change_password) VALUES (?, ?, ?, ?, 1, 1)')
            ->execute(['System Admin', 'admin', 'admin@gitaloy.com', password_hash('admin123', PASSWORD_DEFAULT)]);
    }

    // Move to calendar year 2027 only when nothing has been recorded yet.
    if (tableIsEmpty($pdo, 'academic_years') || (tableIsEmpty($pdo, 'sessions') && tableIsEmpty($pdo, 'fees')
        && $pdo->query("SELECT 1 FROM academic_years WHERE name = '2027'")->fetchColumn() === false)) {
        $pdo->exec('UPDATE academic_years SET is_active = 0');
        $pdo->exec("INSERT INTO academic_years (name, start_date, end_date, is_active) VALUES ('2027', '2027-01-01', '2027-12-31', 1)");
    }

    if (tableIsEmpty($pdo, 'fee_heads')) {
        $pdo->exec("INSERT INTO fee_heads (name) VALUES ('ভর্তি ফি'), ('মাসিক ফি'), ('শিক্ষা উপকরণ')");
    } elseif ($pdo->query("SELECT 1 FROM fee_heads WHERE name IN ('ভর্তি ফি', 'Admission Fee')")->fetchColumn() === false) {
        $pdo->exec("INSERT INTO fee_heads (name) VALUES ('ভর্তি ফি')");
    }
    if (tableIsEmpty($pdo, 'distribution_items')) {
        $pdo->exec("INSERT INTO distribution_items (name, unit) VALUES ('গীতা বই', 'কপি'), ('খাতা', 'টি'), ('কলম', 'টি'), ('পেন্সিল', 'টি'), ('ফটোকপি শিট', 'কপি'), ('ব্যাগ', 'টি')");
    }
    if (tableIsEmpty($pdo, 'classes')) {
        $pdo->exec("INSERT INTO classes (name) VALUES ('Class 1'), ('Class 2'), ('Class 3'), ('Class 4'), ('Class 5')");
    }
    if (tableIsEmpty($pdo, 'subjects')) {
        $pdo->exec("INSERT INTO subjects (name) VALUES ('গীতা পাঠ'), ('শ্লোক মুখস্থ'), ('নৈতিক শিক্ষা'), ('ভজন-কীর্তন'), ('হারমোনিয়াম'), ('তবলা')");
    }
    if (tableIsEmpty($pdo, 'divisions')) {
        seedGeography($pdo);
    }
}

/** Fills in every division, district and upazila; teachers only add their village. */
function seedGeography(PDO $pdo): void
{
    $geo = require dirname(__DIR__) . '/data/bd_geo.php';
    $division = $pdo->prepare('INSERT INTO divisions (code, name, name_en) VALUES (?, ?, ?)');
    $district = $pdo->prepare('INSERT INTO districts (division_id, name, name_en) VALUES (?, ?, ?)');
    $upazila = $pdo->prepare('INSERT INTO upazilas (district_id, name, name_en) VALUES (?, ?, ?)');
    $pdo->beginTransaction();
    try {
        foreach ($geo as $code => [$name, $nameEn, $districts]) {
            $division->execute([$code, $name, $nameEn]);
            $divisionId = (int) $pdo->lastInsertId();
            foreach ($districts as [$dName, $dNameEn, $upazilas]) {
                $district->execute([$divisionId, $dName, $dNameEn]);
                $districtId = (int) $pdo->lastInsertId();
                foreach ($upazilas as [$uName, $uNameEn]) {
                    $upazila->execute([$districtId, $uName, $uNameEn]);
                }
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
