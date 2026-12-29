<?php
require_once __DIR__ . '/auth.php';

function getDivisions(): array
{
    $pdo = getDbConnection();
    return $pdo->query(
        'SELECT dv.*,
                (SELECT COUNT(*) FROM districts d WHERE d.division_id = dv.id) AS district_count
         FROM divisions dv ORDER BY dv.name'
    )->fetchAll();
}

function getDistricts(?int $divisionId = null): array
{
    $pdo = getDbConnection();
    if ($divisionId !== null) {
        $stmt = $pdo->prepare(
            'SELECT d.*,
                    (SELECT COUNT(*) FROM upazilas u WHERE u.district_id = d.id) AS upazila_count
             FROM districts d WHERE d.division_id = ? ORDER BY d.name'
        );
        $stmt->execute([$divisionId]);
        return $stmt->fetchAll();
    }
    return $pdo->query(
        'SELECT d.*,
                (SELECT COUNT(*) FROM upazilas u WHERE u.district_id = d.id) AS upazila_count
         FROM districts d ORDER BY d.name'
    )->fetchAll();
}

function getUpazilas(?int $districtId = null): array
{
    $pdo = getDbConnection();
    if ($districtId !== null) {
        $stmt = $pdo->prepare(
            'SELECT u.*,
                    (SELECT COUNT(*) FROM villages v WHERE v.upazila_id = u.id) AS village_count
             FROM upazilas u WHERE u.district_id = ? ORDER BY u.name'
        );
        $stmt->execute([$districtId]);
        return $stmt->fetchAll();
    }
    return $pdo->query(
        'SELECT u.*,
                (SELECT COUNT(*) FROM villages v WHERE v.upazila_id = u.id) AS village_count
         FROM upazilas u ORDER BY u.name'
    )->fetchAll();
}

function getVillages(?int $upazilaId = null): array
{
    $pdo = getDbConnection();
    if ($upazilaId !== null) {
        $stmt = $pdo->prepare('SELECT * FROM villages WHERE upazila_id = ? ORDER BY name');
        $stmt->execute([$upazilaId]);
        return $stmt->fetchAll();
    }
    return $pdo->query('SELECT * FROM villages ORDER BY name')->fetchAll();
}

function getCenters(?int $villageId = null): array
{
    $pdo = getDbConnection();
    if ($villageId !== null) {
        $stmt = $pdo->prepare('SELECT * FROM centers WHERE village_id = ? ORDER BY name');
        $stmt->execute([$villageId]);
        return $stmt->fetchAll();
    }
    return $pdo->query('SELECT * FROM centers ORDER BY name')->fetchAll();
}

/** Classes for everyone, then those the user's own schools wrote themselves (with the school's name, except for its teacher). */
function getClasses(): array
{
    $rows = getDbConnection()->query('SELECT cl.*, c.name AS center_name FROM classes cl LEFT JOIN centers c ON c.id = cl.center_id
        WHERE cl.center_id IS NULL OR ' . centerScopeSql('cl.center_id') . ' ORDER BY cl.center_id IS NOT NULL, cl.name')->fetchAll();
    foreach ($rows as &$row) {
        if ($row['center_id'] && !isTeacher()) {
            $row['name'] .= ' — ' . $row['center_name'];
        }
    }
    return $rows;
}

function getSubjects(): array
{
    $pdo = getDbConnection();
    return $pdo->query('SELECT * FROM subjects ORDER BY name')->fetchAll();
}

function getAcademicYears(): array
{
    $pdo = getDbConnection();
    return $pdo->query('SELECT * FROM academic_years ORDER BY is_active DESC, id DESC')->fetchAll();
}

function getFeeHeads(): array
{
    $pdo = getDbConnection();
    return $pdo->query('SELECT * FROM fee_heads ORDER BY name')->fetchAll();
}

function getDistributionItems(): array
{
    $pdo = getDbConnection();
    return $pdo->query('SELECT * FROM distribution_items ORDER BY name')->fetchAll();
}

function getTeachers(): array
{
    $pdo = getDbConnection();
    return $pdo->query('SELECT * FROM users WHERE role_id = ' . ROLE_TEACHER . ' ORDER BY name')->fetchAll();
}

/**
 * Ids of the Gita schools (centers) the signed-in user may see; null = all.
 *
 * Admin: all. Teacher: own school. Everyone else: the schools of their
 * organization and/or their division or district. When both are set, both must
 * match. Without either, nothing is visible.
 */
function scopedCenterIds(): ?array
{
    static $cache = [];
    $role = (int) ($_SESSION['role_id'] ?? 0);
    if ($role === ROLE_ADMIN) {
        return null;
    }
    $user = currentUser();
    $userId = (int) ($user['id'] ?? 0);
    if (array_key_exists($userId, $cache)) {
        return $cache[$userId];
    }
    if ($role === ROLE_TEACHER) {
        return $cache[$userId] = !empty($user['center_id']) ? [(int) $user['center_id']] : [];
    }

    $where = [];
    if ($role !== ROLE_STUDENT) {
        if (!empty($user['organization_id'])) {
            $where[] = 'c.organization_id = ' . (int) $user['organization_id'];
        }
        if (!empty($user['scope_id']) && $user['scope_type'] === 'district') {
            $where[] = 'd.id = ' . (int) $user['scope_id'];
        } elseif (!empty($user['scope_id']) && $user['scope_type'] === 'division') {
            $where[] = 'd.division_id = ' . (int) $user['scope_id'];
        }
    }
    if (!$where) {
        return $cache[$userId] = [];
    }
    $ids = getDbConnection()->query(
        'SELECT c.id FROM centers c
         LEFT JOIN villages v ON v.id = c.village_id
         LEFT JOIN upazilas up ON up.id = v.upazila_id
         LEFT JOIN districts d ON d.id = up.district_id
         WHERE ' . implode(' AND ', $where)
    )->fetchAll(PDO::FETCH_COLUMN);
    return $cache[$userId] = array_map('intval', $ids);
}

/** SQL condition limiting a column that holds a center id to the user's schools. */
function centerScopeSql(string $column): string
{
    $ids = scopedCenterIds();
    if ($ids === null) {
        return ' 1=1 ';
    }
    return $ids ? " $column IN (" . implode(',', $ids) . ') ' : ' 0 ';
}

/** True when the given center is inside the current user's area. */
function centerInScope(int $centerId): bool
{
    $ids = scopedCenterIds();
    return $centerId > 0 && ($ids === null || in_array($centerId, $ids, true));
}

/** True when the student studies at a center inside the current user's area. */
function studentInScope(int $studentId): bool
{
    $stmt = getDbConnection()->prepare('SELECT center_id FROM students WHERE id = ?');
    $stmt->execute([$studentId]);
    return centerInScope((int) $stmt->fetchColumn());
}

/** A teacher whose school has no organization looks after the school's own details too. */
function isIndependentTeacher(): bool
{
    return isTeacher() && !empty(currentUser()['center_id']) && currentOrganizationId() === 0;
}

/** The organization the user works for; a teacher's comes from the school. */
function currentOrganizationId(): int
{
    static $id = null;
    if ($id === null) {
        $user = currentUser();
        $id = (int) ($user['organization_id'] ?? 0);
        if ($id === 0 && !empty($user['center_id'])) {
            $stmt = getDbConnection()->prepare('SELECT organization_id FROM centers WHERE id = ?');
            $stmt->execute([(int) $user['center_id']]);
            $id = (int) $stmt->fetchColumn();
        }
    }
    return $id;
}

function currentOrganizationName(): string
{
    $id = currentOrganizationId();
    return $id > 0 ? (string) getDbConnection()->query("SELECT name FROM organizations WHERE id = $id")->fetchColumn() : '';
}

/**
 * Condition for syllabuses and tasks. A row belongs to one school (center_id),
 * to a whole organization (organization_id), or to everyone (both empty).
 * $forEdit is stricter: teachers may read shared rows but change only their own school's.
 */
function sharedScopeSql(string $alias, bool $forEdit = false): string
{
    if (isAdmin()) {
        return ' 1=1 ';
    }
    $own = "($alias.center_id IS NOT NULL AND " . centerScopeSql("$alias.center_id") . ')';
    $org = currentOrganizationId();
    $orgRow = $org > 0 ? " OR ($alias.center_id IS NULL AND $alias.organization_id = $org)" : '';
    if ($forEdit) {
        return ' (' . $own . (isTeacher() || isInspector() ? '' : $orgRow) . ') ';
    }
    return " ($own$orgRow OR ($alias.center_id IS NULL AND $alias.organization_id IS NULL)) ";
}

/** [center_id, organization_id] to store on a new syllabus or task. */
function sharedScopeForNew(int $chosenCenterId): array
{
    if (isTeacher()) {
        $chosenCenterId = (int) (currentUser()['center_id'] ?? 0);
        if ($chosenCenterId <= 0) {
            throw new RuntimeException(t('Your account is not linked to a school yet. Please contact your organization.'));
        }
    }
    if ($chosenCenterId > 0) {
        if (!centerInScope($chosenCenterId)) {
            throw new RuntimeException(t('Please choose a school in your area.'));
        }
        return [$chosenCenterId, null];
    }
    if (isAdmin()) {
        return [null, null];
    }
    if (currentOrganizationId() > 0) {
        return [null, currentOrganizationId()];
    }
    throw new RuntimeException(t('Please choose a school in your area.'));
}

/** Schools for dropdowns, limited to the user's area. */
function getScopedCenters(): array
{
    return getDbConnection()->query(
        'SELECT c.*, v.name AS village_name, o.name AS organization_name
         FROM centers c
         LEFT JOIN villages v ON v.id = c.village_id
         LEFT JOIN organizations o ON o.id = c.organization_id
         WHERE ' . centerScopeSql('c.id') . ' ORDER BY c.name'
    )->fetchAll();
}

function getStudentScopeFilter(string $studentAlias = 's'): string
{
    return centerScopeSql($studentAlias . '.center_id');
}

/**
 * Place names of the student's own village (v, up, d, dv).
 */
function getStudentScopeJoins(): string
{
    return 'LEFT JOIN villages v ON v.id = s.village_id
            LEFT JOIN upazilas up ON up.id = v.upazila_id
            LEFT JOIN districts d ON d.id = up.district_id
            LEFT JOIN divisions dv ON dv.id = d.division_id';
}

function getCenterScopeFilter(string $centerAlias = 'c'): string
{
    return centerScopeSql($centerAlias . '.id');
}

/** Stops a POST when the role may only look. */
function requirePostPermission(string $key): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !hasPermission($key)) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        exit(t('You do not have permission to do this.'));
    }
}

function getCenterScopeJoins(string $centerAlias = 'c'): string
{
    return 'LEFT JOIN villages v ON v.id = ' . $centerAlias . '.village_id
            LEFT JOIN upazilas up ON up.id = v.upazila_id
            LEFT JOIN districts d ON d.id = up.district_id
            LEFT JOIN divisions dv ON dv.id = d.division_id';
}

function geoLabels(?array $student): array
{
    if (empty($student['village_id'])) {
        return ['', '', '', ''];
    }
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'SELECT v.name AS village, up.name AS upazila, d.name AS district, dv.name AS division
         FROM villages v
         LEFT JOIN upazilas up ON up.id = v.upazila_id
         LEFT JOIN districts d ON d.id = up.district_id
         LEFT JOIN divisions dv ON dv.id = d.division_id
         WHERE v.id = ?'
    );
    $stmt->execute([$student['village_id']]);
    $row = $stmt->fetch() ?: [];
    return [
        $row['village'] ?? '',
        $row['upazila'] ?? '',
        $row['district'] ?? '',
        $row['division'] ?? '',
    ];
}

function getSettings(bool $reload = false): array
{
    static $settings = null;
    if ($settings === null || $reload) {
        $settings = getDbConnection()->query('SELECT skey, svalue FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $settings;
}

function saveSetting(string $key, ?string $value): void
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'INSERT INTO settings (skey, svalue) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)'
    );
    $stmt->execute([$key, $value]);
    getSettings(true);
}

/** A setting the admin filled in, or the default when it is missing or empty. */
function setting(string $key, string $default = ''): string
{
    $value = trim((string) (getSettings()[$key] ?? ''));
    return $value !== '' ? $value : $default;
}

function appName(): string
{
    return setting('app_name', tr('গীতালয়', 'Gitaloy'));
}

/** First letter for the round avatar; safe for Bangla names. */
function initial(?string $name): string
{
    return mb_strtoupper(mb_substr(trim((string) $name), 0, 1, 'UTF-8'), 'UTF-8');
}

/** ০১৭১২ => 01712 */
function latinDigits(?string $text): string
{
    return strtr((string) $text, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range('0', '9')));
}

/** A Bangladeshi mobile number as 8801XXXXXXXXX for WhatsApp and SMS links, or '' when it is not one. */
function mobileNumber(?string $phone): string
{
    $digits = preg_replace('/\D/', '', latinDigits($phone));
    return preg_match('/^(?:00)?(?:880|88)?0?(1[3-9]\d{8})$/', $digits, $m) ? '880' . $m[1] : '';
}

/** Parts a school may switch off: key => [name, what it is]. Everything is on until then. */
const SCHOOL_OPTIONS = [
    'pranami' => ['Pranami', 'Money the children give in class'],
    'rice' => ['Rice', 'Rice the children bring, for example for prasad'],
    'prasad' => ['Prasad or food', 'What was given to eat after class'],
    'donations' => ['Donations and donors', 'Money from donors, every week or month'],
    'expenses' => ['Expenses', 'What was spent each Friday or month'],
    'fees' => ['Fees', 'Admission and monthly fees'],
    'verses' => ['Gita verses', 'Who knows which verse by heart'],
    'syllabus' => ['Syllabus', 'What is taught, books and homework'],
    'homework' => ['Homework', 'Give work and tick who did it'],
    'tasks' => ['Tests and marks', 'When tests are taken or marks are given'],
    'weekly' => ['Weekly result', 'Attendance, new verses and marks of each week'],
    'learning' => ['Step-by-step learning', 'Lessons students do on the phone'],
    'instruments' => ['Instruments', 'List of harmonium, tabla and others'],
    'messages' => ['News to guardians', 'WhatsApp and SMS to guardians'],
];

/** Rules of a school in its own words. */
function schoolRules(int $centerId): string
{
    $stmt = getDbConnection()->prepare('SELECT rules FROM centers WHERE id = ?');
    $stmt->execute([$centerId]);
    return trim((string) $stmt->fetchColumn());
}

/** Keys of SCHOOL_OPTIONS that a school switched off. */
function schoolHidden(int $centerId, bool $reload = false): array
{
    static $cache = [];
    if ($reload || !isset($cache[$centerId])) {
        $stmt = getDbConnection()->prepare('SELECT hidden_options FROM centers WHERE id = ?');
        $stmt->execute([$centerId]);
        $cache[$centerId] = array_filter(explode(',', (string) $stmt->fetchColumn()));
    }
    return $cache[$centerId];
}

/**
 * Whether a part is shown for a school. Without a school: the own school of a teacher or student;
 * people with several schools see every part. It only tidies the pages; permissions are separate.
 */
function schoolUses(string $option, ?int $centerId = null): bool
{
    static $own = null;
    if ($centerId === null) {
        if (!isTeacher() && !isStudent()) {
            return true;
        }
        $centerId = $own ??= isTeacher() ? (int) (currentUser()['center_id'] ?? 0)
            : (int) getDbConnection()->query('SELECT center_id FROM students WHERE user_id = ' . (int) $_SESSION['user_id'] . ' LIMIT 1')->fetchColumn();
    }
    return $centerId === 0 || !in_array($option, schoolHidden($centerId), true);
}

/** wa.me address of a number (Bangladeshi, or any country when written with +) or of a WhatsApp link; '' when it is neither. */
function whatsappUrl(string $contact, string $text = ''): string
{
    $contact = trim($contact);
    if (preg_match('~^https?://(?:www\.)?(?:wa\.me|api\.whatsapp\.com|chat\.whatsapp\.com|whatsapp\.com)/~i', $contact)) {
        $isNumber = preg_match('~wa\.me/\+?(\d{8,15})~i', $contact, $m) === 1;
        if (!$isNumber) {
            return $contact;
        }
        $number = $m[1];
    } else {
        $number = mobileNumber($contact) ?: (preg_match('/^\+\d{8,15}$/', $plus = preg_replace('/[^\d+]/', '', latinDigits($contact))) ? substr($plus, 1) : '');
    }
    return $number === '' ? '' : 'https://wa.me/' . $number . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}

/** WhatsApp of the site admin, with a text ready to send. */
function adminWhatsapp(string $text = ''): string
{
    foreach (['contact_whatsapp', 'social_whatsapp', 'contact_phone'] as $key) {
        if (($url = whatsappUrl(setting($key), $text)) !== '') {
            return $url;
        }
    }
    return '';
}

/** Chat bubble with a phone, as people know it from WhatsApp (Lucide has no such icon). */
function whatsappIcon(string $class = 'h-5 w-5'): string
{
    return '<svg class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/><path transform="translate(6.6 6.6) scale(.45)" fill="currentColor" stroke="none" d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>';
}

/** Social media the admin can add; the key of the setting is social_ + name. name => [label, icon, example] */
const SOCIAL_LINKS = [
    'facebook' => ['Facebook', 'facebook', 'https://facebook.com/...'],
    'youtube' => ['YouTube', 'youtube', 'https://youtube.com/@...'],
    'instagram' => ['Instagram', 'instagram', 'https://instagram.com/...'],
    'telegram' => ['Telegram', 'send', 'https://t.me/...'],
    'tiktok' => ['TikTok', 'music-2', 'https://tiktok.com/@...'],
];

/** Money without needless decimals: 50, 1,250, 12.50 */
function money(float|string|null $amount): string
{
    $amount = (float) $amount;
    return num($amount, fmod($amount, 1.0) == 0.0 ? 0 : 2);
}

function dateText(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $time = strtotime($date);
    if (lang() !== 'bn') {
        return date('j M Y', $time);
    }
    $months = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
    return num(date('j', $time)) . ' ' . $months[(int) date('n', $time) - 1] . ' ' . num(date('Y', $time));
}

/** Friday, 1 January 2027 */
function dayText(string $date): string
{
    return t(date('l', strtotime($date))) . ', ' . dateText($date);
}

const WEEK_DAYS = ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

/** Class days of a school from centers.class_day ("Monday,Friday"); Friday when nothing is written. */
function classDays(?string $stored): array
{
    return array_values(array_intersect(WEEK_DAYS, explode(',', (string) $stored))) ?: ['Friday'];
}

function classDaysText(?string $stored): string
{
    return implode(', ', array_map('t', classDays($stored)));
}

/** The next date with a class, today included unless $afterToday. */
function nextClassDate(?string $stored, bool $afterToday = false): string
{
    for ($i = $afterToday ? 1 : 0; ; $i++) {
        $date = date('Y-m-d', strtotime("+$i days"));
        if (in_array(date('l', strtotime($date)), classDays($stored), true)) {
            return $date;
        }
    }
}

/** "January 2027" from "2027-01" */
function monthText(string $month): string
{
    return preg_replace('/^\S+\s/u', '', dateText($month . '-01'));
}

function isValidDateString(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

/** Deletes a file the app stored under uploads/; ignores anything else. */
function removeUpload(?string $path): void
{
    if ($path && preg_match('~^uploads/[A-Za-z0-9_./-]+$~', $path) && !str_contains($path, '..')) {
        @unlink(dirname(__DIR__) . '/' . $path);
    }
}

/** Easy-to-read one-time password; the user must change it after signing in. */
function newTemporaryPassword(): string
{
    $letters = 'abcdefghjkmnpqrstuvwxyz';
    $word = '';
    for ($i = 0; $i < 4; $i++) {
        $word .= $letters[random_int(0, strlen($letters) - 1)];
    }
    return $word . random_int(1000, 9999);
}

/** Admission fee for a school: its own amount, else its organization's, else the site default. */
function admissionFeeFor(int $centerId): float
{
    $stmt = getDbConnection()->prepare(
        'SELECT COALESCE(c.admission_fee, o.admission_fee) FROM centers c
         LEFT JOIN organizations o ON o.id = c.organization_id WHERE c.id = ?'
    );
    $stmt->execute([$centerId]);
    $fee = $stmt->fetchColumn();
    return $fee !== false && $fee !== null ? (float) $fee : (float) setting('admission_fee', '0');
}

function expenseCategories(): array
{
    return ['Harmonium', 'Tabla', 'Sound system', 'Notebooks & pens', 'Photocopy', 'Books', 'Prasad & snacks', 'Transport', 'Teacher honorarium', 'Rent & electricity', 'Festival', 'Other'];
}

function getAllRoles(): array
{
    $pdo = getDbConnection();
    return $pdo->query(
        'SELECT r.*,
                (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS perm_count,
                (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS user_count
         FROM roles r ORDER BY r.id'
    )->fetchAll();
}

function getRoleById(int $id): ?array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT * FROM roles WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function createRole(string $name, string $description): int
{
    $pdo = getDbConnection();
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '_', $name), '_'));
    $slug = $slug !== '' ? $slug : 'role_' . time();
    $stmt = $pdo->prepare('INSERT INTO roles (name, slug, description, is_system) VALUES (?, ?, ?, 0)');
    $stmt->execute([$name, $slug, $description]);
    return (int) $pdo->lastInsertId();
}

function updateRole(int $id, string $name, string $description): bool
{
    $role = getRoleById($id);
    if ($role === null || (int) $role['is_system'] === 1) {
        return false;
    }
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('UPDATE roles SET name = ?, description = ? WHERE id = ?');
    $stmt->execute([$name, $description, $id]);
    return true;
}

function deleteRole(int $id): bool
{
    $role = getRoleById($id);
    if ($role === null || (int) $role['is_system'] === 1) {
        return false;
    }
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role_id = ?');
    $stmt->execute([$id]);
    if ((int) $stmt->fetchColumn() > 0) {
        return false;
    }
    $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM roles WHERE id = ?')->execute([$id]);
    return true;
}

function getAllPermissions(): array
{
    $pdo = getDbConnection();
    return $pdo->query('SELECT * FROM permissions ORDER BY pgroup, sort, id')->fetchAll();
}

function rolePermissionIds(int $roleId): array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT permission_id FROM role_permissions WHERE role_id = ?');
    $stmt->execute([$roleId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function saveRolePermissions(int $roleId, array $permissionIds): void
{
    $pdo = getDbConnection();
    $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$roleId]);
    $stmt = $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
    foreach (array_unique(array_map('intval', $permissionIds)) as $permissionId) {
        $stmt->execute([$roleId, $permissionId]);
    }
}

function hasPermission(string $key, ?int $roleId = null): bool
{
    static $cache = [];
    $roleId = $roleId ?? (int) ($_SESSION['role_id'] ?? 0);
    if ($roleId === ROLE_ADMIN) {
        return true;
    }
    if ($roleId <= 0) {
        return false;
    }
    if (!isset($cache[$roleId])) { // all permissions of the role in one query
        $stmt = getDbConnection()->prepare('SELECT p.pkey FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ?');
        $stmt->execute([$roleId]);
        $cache[$roleId] = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
    }
    return isset($cache[$roleId][$key]);
}

function hasAnyPermission(array $keys): bool
{
    foreach ($keys as $key) {
        if (hasPermission($key)) {
            return true;
        }
    }
    return false;
}

function requirePermission(string $key): void
{
    requireAuth(); // signed in, still active, own password set
    if (!hasPermission($key)) {
        header('Location: ' . appBaseUrl() . '/modules/dashboard/index.php');
        exit;
    }
}

/**
 * Content blocks power the repeatable sections on the public landing page
 * (stats/counters, programs/causes, gallery photos, updates, testimonials).
 * Each section can hold any number of items, added/edited/removed from
 * Admin -> Frontend Content -> Content Blocks without touching code.
 */
function getContentBlocks(string $section, bool $onlyActive = false): array
{
    $pdo = getDbConnection();
    $sql = 'SELECT * FROM content_blocks WHERE section = ?';
    if ($onlyActive) {
        $sql .= ' AND is_active = 1';
    }
    $sql .= ' ORDER BY sort_order ASC, id ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$section]);
    return $stmt->fetchAll();
}

function getContentBlockById(int $id): ?array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT * FROM content_blocks WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function nextContentBlockOrder(string $section): int
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM content_blocks WHERE section = ?');
    $stmt->execute([$section]);
    return (int) $stmt->fetchColumn();
}

function createContentBlock(array $data): int
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'INSERT INTO content_blocks (section, title, subtitle, body, icon, image, stat_value, link_url, sort_order, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
    );
    $stmt->execute([
        $data['section'],
        ($data['title'] ?? '') !== '' ? $data['title'] : null,
        ($data['subtitle'] ?? '') !== '' ? $data['subtitle'] : null,
        ($data['body'] ?? '') !== '' ? $data['body'] : null,
        ($data['icon'] ?? '') !== '' ? $data['icon'] : null,
        $data['image'] ?? null,
        ($data['stat_value'] ?? '') !== '' ? $data['stat_value'] : null,
        ($data['link_url'] ?? '') !== '' ? $data['link_url'] : null,
        (int) ($data['sort_order'] ?? nextContentBlockOrder($data['section'])),
    ]);
    return (int) $pdo->lastInsertId();
}

function updateContentBlock(int $id, array $data): bool
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'UPDATE content_blocks
         SET title = ?, subtitle = ?, body = ?, icon = ?, image = COALESCE(?, image), stat_value = ?, link_url = ?
         WHERE id = ?'
    );
    return $stmt->execute([
        ($data['title'] ?? '') !== '' ? $data['title'] : null,
        ($data['subtitle'] ?? '') !== '' ? $data['subtitle'] : null,
        ($data['body'] ?? '') !== '' ? $data['body'] : null,
        ($data['icon'] ?? '') !== '' ? $data['icon'] : null,
        $data['image'] ?? null,
        ($data['stat_value'] ?? '') !== '' ? $data['stat_value'] : null,
        ($data['link_url'] ?? '') !== '' ? $data['link_url'] : null,
        $id,
    ]);
}

function deleteContentBlock(int $id): bool
{
    $pdo = getDbConnection();
    return $pdo->prepare('DELETE FROM content_blocks WHERE id = ?')->execute([$id]);
}

function toggleContentBlock(int $id): bool
{
    $pdo = getDbConnection();
    return $pdo->prepare('UPDATE content_blocks SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
}

/**
 * Swaps sort_order with the previous/next item in the same section, so the
 * admin can reorder cards with simple up/down controls.
 */
function moveContentBlock(int $id, string $direction): bool
{
    $block = getContentBlockById($id);
    if ($block === null) {
        return false;
    }
    $list = getContentBlocks($block['section']);
    $index = null;
    foreach ($list as $i => $row) {
        if ((int) $row['id'] === $id) {
            $index = $i;
            break;
        }
    }
    if ($index === null) {
        return false;
    }
    $swapIndex = $direction === 'up' ? $index - 1 : $index + 1;
    if ($swapIndex < 0 || $swapIndex >= count($list)) {
        return false;
    }
    $a = $list[$index];
    $b = $list[$swapIndex];
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('UPDATE content_blocks SET sort_order = ? WHERE id = ?');
    $stmt->execute([(int) $b['sort_order'], (int) $a['id']]);
    $stmt->execute([(int) $a['sort_order'], (int) $b['id']]);
    return true;
}

/**
 * Saves an uploaded JPG photo and returns its relative path (e.g. "uploads/photos/abc.jpg").
 * Throws a RuntimeException with a friendly message when the file is not a valid JPG.
 */
function handlePhotoUpload(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Please choose a JPG photo to upload.');
    }
    if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new RuntimeException('Photo must be 5 MB or smaller.');
    }
    $info = @getimagesize($file['tmp_name']);
    if ($info === false || ($info['mime'] ?? '') !== 'image/jpeg') {
        throw new RuntimeException('Photo must be a JPG image.');
    }
    $dir = __DIR__ . '/../uploads/photos/';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_dir($dir)) {
        throw new RuntimeException('The uploads directory is not writable.');
    }
    $fileName = 'photo_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.jpg';
    if (!move_uploaded_file($file['tmp_name'], $dir . $fileName)) {
        throw new RuntimeException('The photo could not be saved.');
    }
    return 'uploads/photos/' . $fileName;
}

/**
 * Saves an uploaded JPG/PNG/WebP/GIF image for content blocks (gallery, updates,
 * testimonials) and returns its relative path. Throws a RuntimeException with a
 * friendly message on invalid input.
 */
function handleContentImageUpload(array $file, string $prefix = 'block'): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Please choose an image to upload.');
    }
    if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new RuntimeException('Image must be 5 MB or smaller.');
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $info = @getimagesize($file['tmp_name']);
    $mime = $info['mime'] ?? '';
    if ($info === false || !isset($allowed[$mime])) {
        throw new RuntimeException('Image must be a JPG, PNG, WebP or GIF.');
    }
    $dir = __DIR__ . '/../uploads/';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_dir($dir)) {
        throw new RuntimeException('The uploads directory is not writable.');
    }
    $fileName = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . $fileName)) {
        throw new RuntimeException('The image could not be saved.');
    }
    return 'uploads/' . $fileName;
}
