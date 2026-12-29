<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/student_sheet.php';
require_once __DIR__ . '/../fees/fee_db.php';

requirePermission('students.view');

if (is_string($_GET['q'] ?? null) && $found = findStudentByCode($_GET['q'])) { // a student ID opens the profile at once
    header('Location: ' . appBaseUrl() . '/modules/students/view.php?id=' . $found);
    exit;
}

$pdo = getDbConnection();
$success = null;
$error = null;
$importErrors = [];
$next = null; // school, class, para and village of the student just added, for the next one

// Scoped center list for forms
$centerFilter = getCenterScopeFilter();
$centerJoins = getCenterScopeJoins();
$stmt = $pdo->query("SELECT c.id, c.name, v.name AS village_name
                     FROM centers c $centerJoins WHERE $centerFilter ORDER BY c.name");
$scopedCenters = $stmt->fetchAll();

$isTeacher = isTeacher();
$teacherCenterId = $isTeacher ? (int) (currentUser()['center_id'] ?? 0) : null;
$canManage = hasPermission('students.manage');
$canDelete = hasPermission('students.delete');


$formData = [
    'id' => 0,
    'name' => '',
    'guardian_name' => '',
    'guardian_phone' => '',
    'dob' => '',
    'gender' => '',
    'village' => '', 'center_id' => $teacherCenterId ?: '',
    'class_id' => '',
    'admission_date' => date('Y-m-d'),
    'status' => 'Active',
    'para' => '',
];

if (isset($_GET['add']) || isset($_GET['many'])) { // the next student usually comes from the same para or class
    $formData['center_id'] = $teacherCenterId ?: ((int) ($_GET['center_id'] ?? 0) ?: '');
    $formData['class_id'] = (int) ($_GET['class_id'] ?? 0) ?: '';
    foreach (['para', 'village'] as $key) {
        $formData[$key] = is_string($_GET[$key] ?? null) ? mb_substr(trim($_GET[$key]), 0, 100) : '';
    }
}

$editStudent = null;
if (isset($_GET['edit']) && $canManage) {
    $editStudent = getStudentById((int) $_GET['edit']);
    if ($editStudent) {
        $formData = [
            'id' => (int) $editStudent['id'],
            'name' => $editStudent['name'],
            'guardian_name' => $editStudent['guardian_name'],
            'guardian_phone' => $editStudent['guardian_phone'],
            'dob' => $editStudent['dob'],
            'gender' => $editStudent['gender'],
            'village' => $editStudent['village_name'],
            'center_id' => $editStudent['center_id'],
            'class_id' => $editStudent['class_id'],
            'admission_date' => $editStudent['admission_date'],
            'status' => $editStudent['status'],
            'para' => $editStudent['para'],
        ];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!validateCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request. Please refresh and try again.';
    } elseif (!$canManage && !($action === 'delete' && $canDelete)) {
        $error = 'You do not have permission to do this.';
    } else {
        if ($action === 'create' || $action === 'update') {
        $formData['id'] = (int) ($_POST['id'] ?? 0);
        $formData['name'] = trim($_POST['name'] ?? '');
        $formData['guardian_name'] = trim($_POST['guardian_name'] ?? '');
        $formData['guardian_phone'] = trim($_POST['guardian_phone'] ?? '');
        $formData['dob'] = trim($_POST['dob'] ?? '');
        $formData['gender'] = trim($_POST['gender'] ?? '');
        $formData['village'] = postText('village', 100);
        $formData['center_id'] = trim($_POST['center_id'] ?? '');
        $formData['class_id'] = trim($_POST['class_id'] ?? '');
        $formData['admission_date'] = trim($_POST['admission_date'] ?? '');
        $formData['status'] = ($_POST['status'] ?? '') === 'Inactive' ? 'Inactive' : 'Active';
        $formData['para'] = trim($_POST['para'] ?? '');
        $current = $action === 'update' ? getStudentById($formData['id']) : null;

        $errors = [];
        if ($action === 'update' && !$current) {
            $errors[] = 'You do not have permission to do this.';
        }
        foreach (['dob', 'admission_date'] as $dateKey) {
            if ($formData[$dateKey] !== '' && !isValidDateString($formData[$dateKey])) {
                $errors[] = 'Please enter a valid date.';
            }
        }
        if (!in_array($formData['gender'], ['', 'Male', 'Female'], true)) {
            $formData['gender'] = '';
        }
        if ($formData['name'] === '') {
            $errors[] = 'Student name is required.';
        }
        if ($formData['center_id'] === '') {
            $errors[] = 'Center is required.';
        }
        if ($formData['center_id'] !== '' && !centerInScope((int) $formData['center_id'])) {
            $errors[] = 'You can only assign students to your own center.';
        }

        if (count($errors) === 0) {
            $data = [
                'name' => $formData['name'],
                'guardian_name' => $formData['guardian_name'] !== '' ? $formData['guardian_name'] : null,
                'guardian_phone' => $formData['guardian_phone'] !== '' ? $formData['guardian_phone'] : null,
                'dob' => $formData['dob'] !== '' ? $formData['dob'] : null,
                'gender' => $formData['gender'] !== '' ? $formData['gender'] : null,
                'village_id' => villageIdFor((int) $formData['center_id'], $formData['village']),
                'center_id' => (int) $formData['center_id'],
                'class_id' => postedClassId((int) $formData['center_id']),
                'admission_date' => $formData['admission_date'] !== '' ? $formData['admission_date'] : null,
                'status' => $formData['status'],
                'para' => $formData['para'] !== '' ? $formData['para'] : null,
                'photo' => $current['photo'] ?? null, // kept unless replaced below
            ];

            if (isset($_POST['remove_photo']) && $action === 'update') {
                $data['photo'] = null;
            } elseif (!empty($_FILES['photo']['name'])) {
                try {
                    $data['photo'] = handlePhotoUpload($_FILES['photo']);
                } catch (RuntimeException $e) {
                    $errors[] = $e->getMessage();
                }
            }

            try {
                if ($errors) {
                    throw new RuntimeException(implode(' ', array_map('t', $errors)));
                }
                if ($action === 'update') {
                    updateStudent((int) $formData['id'], $data);
                    $success = 'Student updated successfully.';
                    logActivity('Updated student: ' . $data['name'], 'students');
                } else {
                    $data['student_id'] = nextStudentId();
                    $newId = createStudent($data);
                    $success = t('Student added successfully. Student ID: %s', $data['student_id']);
                    $admissionFee = (float) ($_POST['admission_fee'] ?? 0);
                    if ($admissionFee > 0 && hasPermission('fees.manage')) {
                        createAdmissionFee($newId, $admissionFee, (float) ($_POST['admission_paid'] ?? 0));
                        $success .= ' ' . t('Admission fee recorded.');
                    }
                    logActivity('Added student: ' . $data['name'] . ' (' . $data['student_id'] . ')', 'students');
                    $next = array_intersect_key(['class_id' => $data['class_id']] + $formData, array_flip(['center_id', 'class_id', 'para', 'village']));
                }
                $editStudent = null;
                $formData = array_merge($formData, [
                    'id' => 0, 'name' => '', 'guardian_name' => '', 'guardian_phone' => '',
                    'dob' => '', 'gender' => '', 'village' => '', 'class_id' => '',
                    'admission_date' => date('Y-m-d'), 'status' => 'Active', 'para' => '',
                    'center_id' => $teacherCenterId ?: '',
                ]);
            } catch (Throwable $e) {
                $error = t('Could not save the student: %s', $e instanceof PDOException ? t('Please check the information and try again.') : $e->getMessage());
            }
        } else {
            $error = implode(' ', array_map('t', $errors));
        }
    }

    if ($action === 'create_many') {
        $formData = array_merge($formData, ['center_id' => (int) ($_POST['center_id'] ?? 0), 'class_id' => is_string($_POST['class_id'] ?? null) ? $_POST['class_id'] : '', 'para' => postText('para', 100), 'village' => postText('village', 100)]);
        try {
            if (!centerInScope($formData['center_id'])) {
                throw new RuntimeException('You can only assign students to your own center.');
            }
            $rows = [];
            foreach ((array) ($_POST['names'] ?? []) as $i => $name) {
                $phone = $_POST['phones'][$i] ?? '';
                $rows[] = ['name' => is_string($name) ? mb_substr(trim($name), 0, 100) : '', 'guardian_phone' => is_string($phone) ? mb_substr(trim($phone), 0, 30) : ''];
            }
            $classId = array_filter(array_column($rows, 'name')) ? postedClassId($formData['center_id']) : null;
            [$added, $known] = createManyStudents($rows, [
                'center_id' => $formData['center_id'], 'class_id' => $classId, 'para' => $formData['para'] ?: null,
                'village_id' => villageIdFor($formData['center_id'], $formData['village']),
            ]);
            $already = $known ? t('Already there, so not added again: %s', implode(', ', $known)) : '';
            if ($added === 0) {
                throw new RuntimeException($already ?: 'Please write at least one name.');
            }
            $success = trim(t('%s students added.', num($added)) . ' ' . $already);
            logActivity("Added $added students together", 'students');
            $next = array_intersect_key(['class_id' => $classId] + $formData, array_flip(['center_id', 'class_id', 'para', 'village']));
        } catch (Throwable $e) {
            $error = $e instanceof PDOException ? 'Please check the information and try again.' : $e->getMessage();
        }
    }

    if ($action === 'delete') {
        $deleteId = (int) ($_POST['student_id'] ?? 0);
        try {
            if (!$canDelete || !studentInScope($deleteId)) {
                throw new RuntimeException(t('You do not have permission to do this.'));
            }
            deleteStudent($deleteId);
            $success = 'Student deleted.';
            logActivity('Deleted student #' . $deleteId, 'students');
        } catch (Throwable $e) {
            $error = $e instanceof PDOException ? 'Please check the information and try again.' : $e->getMessage();
        }
    }

    if ($action === 'gen_login') {
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $student = getStudentById($studentId);
        if ($student) {
            $username = $student['student_id'];
            if (studentUsernameExists($username, $student['user_id'] ?? null)) {
                $error = 'A login already exists for this student.';
            } else {
                $plain = newTemporaryPassword();
                createStudentLogin($studentId, $username, $plain, $student['name']);
                $success = t('Login ready. Username: %s, password: %s. Write it down now; it is shown only once.', $username, $plain);
                logActivity('Created login for student: ' . $username, 'students');
            }
        }
    }

    if ($action === 'reset_pass') {
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $student = getStudentById($studentId);
        if ($student && !empty($student['user_id'])) {
            $plain = newTemporaryPassword();
            $pdo->prepare('UPDATE users SET password = ?, must_change_password = 1 WHERE id = ? AND role_id = ' . ROLE_STUDENT)->execute([password_hash($plain, PASSWORD_DEFAULT), $student['user_id']]);
            $success = t('Login ready. Username: %s, password: %s. Write it down now; it is shown only once.', $student['student_id'], $plain);
            logActivity('Reset password for student: ' . $student['student_id'], 'students');
        }
    }

    if ($action === 'import_csv') {
        if (!$canManage) {
            $error = 'You do not have permission to import students.';
        } else {
            try {
                set_time_limit(300);
                $report = importStudents(readSpreadsheetUpload($_FILES['csv_file'] ?? []));
                $importErrors = $report['errors'];
                if ($report['added'] + $report['updated'] > 0) {
                    $success = t('%s students added, %s updated.', num($report['added']), num($report['updated']))
                        . ($importErrors ? ' ' . t('%s rows were skipped.', num(count($importErrors))) : '');
                    logActivity("Imported students: {$report['added']} added, {$report['updated']} updated", 'students');
                } else {
                    $error = 'No student was added. See the reasons below.';
                }
            } catch (Throwable $e) {
                $error = $e instanceof PDOException ? 'Please check the information and try again.' : $e->getMessage();
            }
        }
    }
    }
}

$filters = [
    'keyword' => trim((string) ($_GET['q'] ?? '')),
    'center_id' => (int) ($_GET['center_id'] ?? 0) ?: '',
    'class_id' => (int) ($_GET['class_id'] ?? 0) ?: '',
    'para' => trim((string) ($_GET['para'] ?? '')),
    'status' => in_array($_GET['status'] ?? '', ['Active', 'Inactive'], true) ? $_GET['status'] : '',
];
$perPage = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$students = getStudents(array_filter($filters, fn($v) => $v !== ''), null, $perPage + 1, ($page - 1) * $perPage);
$hasNextPage = count($students) > $perPage;
$students = array_slice($students, 0, $perPage);
$paras = getParas();
$classes = getClasses();
$url = appBaseUrl() . '/modules/students/index.php';
$pageUrl = fn(int $to): string => $url . '?' . e(http_build_query(array_filter(['q' => $filters['keyword'], 'center_id' => $filters['center_id'], 'class_id' => $filters['class_id'], 'para' => $filters['para'], 'status' => $filters['status'], 'page' => $to])));
$showForm = $canManage && (isset($_GET['add']) || $editStudent || ($error !== null && in_array($_POST['action'] ?? '', ['create', 'update'], true)));
$showMany = $canManage && !$showForm && (isset($_GET['many']) || ($error !== null && ($_POST['action'] ?? '') === 'create_many'));
$editing = (int) $formData['id'] > 0;
$villages = $showForm || $showMany ? $pdo->query(
    'SELECT DISTINCT v2.name FROM centers c JOIN villages v ON v.id = c.village_id JOIN villages v2 ON v2.upazila_id = v.upazila_id
     WHERE ' . centerScopeSql('c.id') . ' ORDER BY v2.name LIMIT 300'
)->fetchAll(PDO::FETCH_COLUMN) : [];
$suggestedFee = $showForm && !$editing && hasPermission('fees.manage')
    ? admissionFeeFor((int) ($formData['center_id'] ?: ($scopedCenters[0]['id'] ?? 0))) : 0.0;

$nextUrl = fn(string $mode): string => $url . '?' . e(http_build_query([$mode => 1] + array_filter($next ?? []))) . '#student-form';
$schoolField = function () use ($scopedCenters, &$formData): void {
    if (count($scopedCenters) === 1) {
        echo '<input type="hidden" name="center_id" value="' . (int) $scopedCenters[0]['id'] . '">';
        return;
    }
    echo '<label class="block text-sm font-medium">' . t('School *') . '<select name="center_id" required class="mt-1 ' . UI_INPUT . '">' . options($scopedCenters, $formData['center_id'], t('Select')) . '</select></label>';
};
$classField = function () use ($classes, &$formData): void {
    $writing = $formData['class_id'] === 'new';
    echo '<div class="text-sm font-medium"><label class="block">' . t('Class (optional)') . '<select name="class_id" data-write class="mt-1 ' . UI_INPUT . '">'
        . options(array_map(fn($class) => ['id' => $class['id'], 'name' => t($class['name'])], $classes), $formData['class_id'], '—')
        . '<option value="new"' . ($writing ? ' selected' : '') . '>' . t('Write another class…') . '</option></select></label>'
        . '<input name="class_name" maxlength="100" value="' . ($writing ? e(postText('class_name', 100)) : '') . '" placeholder="' . t('e.g. Class 6, Nursery') . '" aria-label="' . t('Name of the class') . '" class="mt-2 ' . UI_INPUT . '"' . ($writing ? '' : ' hidden') . '></div>';
};

pageStart(t('Students'));
alerts($success, $error);
?>
<?php if ($canManage && !$editing): ?>
    <div class="flex flex-wrap gap-2">
        <a href="<?= $nextUrl('add') ?>" class="<?= $showMany ? UI_BTN_LIGHT : UI_BTN ?>"><i data-lucide="user-plus" class="h-5 w-5"></i><?= $next ? t('Add more students') : t('Add student') ?></a>
        <a href="<?= $nextUrl('many') ?>" class="<?= $showMany ? UI_BTN : UI_BTN_LIGHT ?>"><i data-lucide="users" class="h-5 w-5"></i><?= t('Add many together') ?></a>
    </div>
<?php endif; ?>

<?php if (($showForm || $showMany) && !$scopedCenters): ?>
    <p class="<?= UI_CARD ?> text-sm text-slate-600"><?= t('There is no school yet, so a student cannot be added.') ?></p>
<?php elseif ($showMany): ?>
    <section id="student-form" class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Add many together') ?></h2>
        <form method="post" action="<?= $url ?>" class="mt-4 space-y-4">
            <?= csrfField() ?><input type="hidden" name="action" value="create_many">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <?php $schoolField(); ?>
                <label class="block text-sm font-medium"><?= t('Para') ?><input name="para" maxlength="100" list="para-list" value="<?= e($formData['para']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <label class="block text-sm font-medium"><?= t('Village') ?><input name="village" maxlength="100" list="village-list" value="<?= e($formData['village']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <?php $classField(); ?>
            </div>
            <div>
                <div class="grid grid-cols-2 gap-2 text-sm font-medium" aria-hidden="true"><span><?= t('Student name') ?></span><span><?= t('Guardian phone') ?></span></div>
                <div data-lines class="mt-1 space-y-2">
                    <?php $typed = $error !== null ? array_values((array) ($_POST['names'] ?? [])) : []; ?>
                    <?php for ($i = 0; $i < max(6, min(MANY_STUDENTS, count($typed))); $i++): ?>
                        <div class="grid grid-cols-2 gap-2"><input name="names[]" maxlength="100" value="<?= e(is_string($typed[$i] ?? null) ? $typed[$i] : '') ?>" aria-label="<?= t('Student name') ?>" class="<?= UI_INPUT ?>"><input name="phones[]" type="tel" maxlength="30" value="<?= e($typed && is_string($_POST['phones'][$i] ?? null) ? $_POST['phones'][$i] : '') ?>" aria-label="<?= t('Guardian phone') ?>" class="<?= UI_INPUT ?>"></div>
                    <?php endfor; ?>
                </div>
                <button type="button" data-add-line="<?= MANY_STUDENTS ?>" class="mt-2 <?= UI_BTN_LIGHT ?>"><i data-lucide="plus" class="h-4 w-4"></i><?= t('One more line') ?></button>
            </div>
            <div class="flex gap-2"><button class="<?= UI_BTN ?>"><?= t('Save all') ?></button><a href="<?= $url ?>" class="<?= UI_BTN_LIGHT ?>"><?= t('Cancel') ?></a></div>
        </form>
    </section>
<?php elseif ($showForm): ?>
    <section id="student-form" class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= $editing ? t('Edit student') : t('Add student') ?></h2>
        <form method="post" action="<?= $url ?>" enctype="multipart/form-data" class="mt-4 space-y-4">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
            <input type="hidden" name="id" value="<?= (int) $formData['id'] ?>">
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block text-sm font-medium"><?= t('Student name *') ?><input name="name" required maxlength="100" value="<?= e($formData['name']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <?php $schoolField(); ?>
                <label class="block text-sm font-medium"><?= t('Guardian name') ?><input name="guardian_name" maxlength="100" value="<?= e($formData['guardian_name']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <label class="block text-sm font-medium"><?= t('Guardian phone') ?><input name="guardian_phone" type="tel" maxlength="30" value="<?= e($formData['guardian_phone']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <label class="block text-sm font-medium"><?= t('Para') ?><input name="para" maxlength="100" list="para-list" value="<?= e($formData['para']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <?php if (!$editing && hasPermission('fees.manage') && schoolUses('fees') && $suggestedFee > 0): ?>
                    <label class="block text-sm font-medium"><?= t('Admission fee (Tk)') ?><input type="number" name="admission_fee" min="0" step="1" inputmode="decimal" value="<?= $suggestedFee ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                    <label class="block text-sm font-medium"><?= t('Paid now (Tk)') ?><input type="number" name="admission_paid" min="0" step="1" inputmode="decimal" class="mt-1 <?= UI_INPUT ?>"></label>
                <?php endif; ?>
            </div>
            <details <?= $editing ? 'open' : '' ?>>
                <summary class="inline-flex min-h-[44px] cursor-pointer items-center text-sm font-semibold text-emerald-800"><?= t('More details') ?></summary>
                <div class="mt-2 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <label class="block text-sm font-medium"><?= t('Village') ?><input name="village" maxlength="100" list="village-list" value="<?= e($formData['village']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                    <?php $classField(); ?>
                    <label class="block text-sm font-medium"><?= t('Boy or girl') ?><select name="gender" class="mt-1 <?= UI_INPUT ?>"><option value="">—</option><option value="Male" <?= $formData['gender'] === 'Male' ? 'selected' : '' ?>><?= t('Boy') ?></option><option value="Female" <?= $formData['gender'] === 'Female' ? 'selected' : '' ?>><?= t('Girl') ?></option></select></label>
                    <label class="block text-sm font-medium"><?= t('Date of birth') ?><input type="date" name="dob" max="<?= date('Y-m-d') ?>" value="<?= e($formData['dob']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                    <label class="block text-sm font-medium"><?= t('Admission date') ?><input type="date" name="admission_date" value="<?= e($formData['admission_date']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                    <?php if ($editing): ?>
                        <label class="block text-sm font-medium"><?= t('Status') ?><select name="status" class="mt-1 <?= UI_INPUT ?>"><option value="Active" <?= $formData['status'] === 'Active' ? 'selected' : '' ?>><?= t('Active') ?></option><option value="Inactive" <?= $formData['status'] === 'Inactive' ? 'selected' : '' ?>><?= t('Left the school') ?></option></select></label>
                    <?php endif; ?>
                    <?php if (!$editing && hasPermission('fees.manage') && schoolUses('fees') && $suggestedFee <= 0): ?>
                        <label class="block text-sm font-medium"><?= t('Admission fee (Tk)') ?><input type="number" name="admission_fee" min="0" step="1" inputmode="decimal" class="mt-1 <?= UI_INPUT ?>"></label>
                        <label class="block text-sm font-medium"><?= t('Paid now (Tk)') ?><input type="number" name="admission_paid" min="0" step="1" inputmode="decimal" class="mt-1 <?= UI_INPUT ?>"></label>
                    <?php endif; ?>
                    <div class="text-sm font-medium"><label class="block"><?= t('Photo (JPG, optional)') ?><input type="file" name="photo" accept="image/jpeg,.jpg,.jpeg" class="mt-1 block w-full py-2 text-sm"></label>
                        <?php if (!empty($editStudent['photo'])): ?><label class="mt-1 flex items-center gap-2 font-normal"><input type="checkbox" name="remove_photo" value="1" class="h-5 w-5"> <span><?= t('Remove current photo') ?></span></label><?php endif; ?>
                    </div>
                </div>
            </details>
            <div class="flex gap-2"><button class="<?= UI_BTN ?>"><?= t('Save') ?></button><a href="<?= $url ?>" class="<?= UI_BTN_LIGHT ?>"><?= t('Cancel') ?></a></div>
        </form>
    </section>
<?php endif; ?>
<?php if ($showForm || $showMany): ?>
    <datalist id="para-list"><?php foreach ($paras as $para): ?><option value="<?= e($para) ?>"><?php endforeach; ?></datalist>
    <datalist id="village-list"><?php foreach ($villages as $village): ?><option value="<?= e($village) ?>"><?php endforeach; ?></datalist>
<?php endif; ?>

<?php if (!$showForm && !$showMany): ?>
<section class="<?= UI_CARD ?>">
    <form method="get" action="<?= $url ?>">
        <div class="flex gap-2">
            <input type="search" id="find" name="q" value="<?= e($filters['keyword']) ?>" placeholder="<?= t('Student ID, name or phone') ?>" aria-label="<?= t('Search') ?>" class="scroll-mt-24 <?= UI_INPUT ?>">
            <button class="shrink-0 <?= UI_BTN_LIGHT ?>"><?= t('Search') ?></button>
        </div>
        <details class="mt-1" <?= $filters['center_id'] || $filters['class_id'] || $filters['para'] !== '' || $filters['status'] !== '' ? 'open' : '' ?>>
            <summary class="inline-flex min-h-[44px] cursor-pointer items-center text-sm font-semibold text-emerald-800"><?= t('More filters') ?></summary>
            <div class="grid grid-cols-2 gap-2 lg:grid-cols-4">
                <?php if (count($scopedCenters) > 1): ?><select name="center_id" aria-label="<?= t('School') ?>" class="<?= UI_INPUT ?>"><?= options($scopedCenters, $filters['center_id'], t('All schools')) ?></select><?php endif; ?>
                <select name="para" aria-label="<?= t('Para') ?>" class="<?= UI_INPUT ?>"><option value=""><?= t('All paras') ?></option><?php foreach ($paras as $para): ?><option <?= $filters['para'] === $para ? 'selected' : '' ?>><?= e($para) ?></option><?php endforeach; ?></select>
                <select name="class_id" aria-label="<?= t('Class') ?>" class="<?= UI_INPUT ?>"><option value=""><?= t('All classes') ?></option><?php foreach ($classes as $class): ?><option value="<?= (int) $class['id'] ?>" <?= $filters['class_id'] === (int) $class['id'] ? 'selected' : '' ?>><?= e(t($class['name'])) ?></option><?php endforeach; ?></select>
                <select name="status" aria-label="<?= t('Status') ?>" class="<?= UI_INPUT ?>"><option value=""><?= t('Any status') ?></option><option value="Active" <?= $filters['status'] === 'Active' ? 'selected' : '' ?>><?= t('Active') ?></option><option value="Inactive" <?= $filters['status'] === 'Inactive' ? 'selected' : '' ?>><?= t('Left the school') ?></option></select>
            </div>
        </details>
    </form>
    <?php if (!$students): ?><p class="mt-5 text-sm text-slate-500"><?= t('No students found.') ?></p><?php endif; ?>
    <ul class="mt-4 divide-y divide-slate-100">
        <?php foreach ($students as $student): ?>
            <?php $id = (int) $student['id']; ?>
            <li class="flex flex-wrap items-center gap-3 py-3">
                <a href="<?= appBaseUrl() ?>/modules/students/view.php?id=<?= $id ?>" class="flex min-w-0 flex-1 basis-64 items-center gap-3 rounded-lg hover:bg-emerald-50">
                    <?php if ($student['photo']): ?><img src="<?= appBaseUrl() ?>/<?= e($student['photo']) ?>" alt="" loading="lazy" class="h-11 w-11 shrink-0 rounded-full object-cover"><?php else: ?><span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-emerald-100 font-bold text-emerald-900"><?= e(initial($student['name'])) ?></span><?php endif; ?>
                    <span class="min-w-0"><span class="block truncate font-semibold text-slate-900"><?= e($student['name']) ?><?= $student['status'] === 'Inactive' ? ' <span class="text-xs font-normal text-slate-500">(' . t('Left the school') . ')</span>' : '' ?></span>
                    <span class="block truncate text-xs text-slate-600"><?= e(implode(' · ', array_filter([$student['student_id'], $student['class_name'] ? t($student['class_name']) : '', $student['para'], $student['village_name'], count($scopedCenters) > 1 ? $student['center_name'] : '']))) ?></span></span>
                </a>
                <span class="flex flex-wrap items-center gap-2">
                    <?php if ($student['guardian_phone']): ?><a href="tel:<?= e($student['guardian_phone']) ?>" class="<?= UI_BTN_LIGHT ?>" aria-label="<?= e(t('Call the guardian of %s', $student['name'])) ?>"><i data-lucide="phone" class="h-4 w-4"></i></a><?php endif; ?>
                    <?php if ($canManage): ?>
                        <a href="<?= $url ?>?edit=<?= $id ?>#student-form" class="<?= UI_BTN_LIGHT ?>"><?= t('Edit') ?></a>
                    <?php endif; ?>
                    <?php if ($canManage || $canDelete): ?><details class="relative"><summary class="grid h-11 w-11 cursor-pointer list-none place-items-center rounded-xl border border-emerald-200 text-emerald-900 hover:bg-emerald-50" aria-label="<?= e(t('More for %s', $student['name'])) ?>"><i data-lucide="ellipsis-vertical" class="h-5 w-5"></i></summary><div class="absolute right-0 z-20 mt-1 flex w-52 flex-col gap-2 rounded-xl border border-emerald-200 bg-white p-2 shadow-lg [&_button]:w-full">
                    <?php if ($canManage): ?>
                        <form method="post" action="<?= $url ?>" <?php if ($student['user_id']): ?>onsubmit="return confirm(<?= tj('Give this person a new password?') ?>);"<?php endif; ?>><?= csrfField() ?><input type="hidden" name="action" value="<?= $student['user_id'] ? 'reset_pass' : 'gen_login' ?>"><input type="hidden" name="student_id" value="<?= $id ?>"><button class="<?= UI_BTN_LIGHT ?>"><?= $student['user_id'] ? t('New password') : t('Create login') ?></button></form>
                    <?php endif; ?>
                    <?php if ($canDelete): ?><form method="post" action="<?= $url ?>" onsubmit="return confirm(<?= tj('Delete this student with all attendance, marks and fees?') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="student_id" value="<?= $id ?>"><button class="<?= UI_BTN_DANGER ?>"><?= t('Delete') ?></button></form><?php endif; ?>
                    </div></details><?php endif; ?>
                </span>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if ($page > 1 || $hasNextPage): ?>
        <nav class="mt-4 flex justify-between gap-2" aria-label="<?= t('Pages') ?>"><?php if ($page > 1): ?><a class="<?= UI_BTN_LIGHT ?>" href="<?= $pageUrl($page - 1) ?>"><?= t('Previous') ?></a><?php else: ?><span></span><?php endif; ?><?php if ($hasNextPage): ?><a class="<?= UI_BTN_LIGHT ?>" href="<?= $pageUrl($page + 1) ?>"><?= t('Next') ?></a><?php endif; ?></nav>
    <?php endif; ?>
</section>

<details class="<?= UI_CARD ?>" id="sheet" <?= ($_POST['action'] ?? '') === 'import_csv' ? 'open' : '' ?>>
    <summary class="flex min-h-[44px] cursor-pointer items-center text-lg font-bold text-slate-900"><?= t('Excel and CSV') ?></summary>
    <?php $sheetUrl = appBaseUrl() . '/modules/students/export.php?' . e(http_build_query(array_filter(['q' => $filters['keyword'], 'center_id' => $filters['center_id'], 'class_id' => $filters['class_id'], 'para' => $filters['para'], 'status' => $filters['status']]))); ?>
    <div class="mt-3 flex flex-wrap gap-2">
        <a href="<?= $sheetUrl ?>" class="<?= UI_BTN ?>"><i data-lucide="download" class="h-4 w-4"></i><?= t('Download Excel') ?></a>
        <a href="<?= $sheetUrl ?>&amp;format=csv" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="download" class="h-4 w-4"></i><?= t('Download CSV') ?></a>
    </div>
    <?php if ($canManage && $scopedCenters): ?>
        <h3 class="mt-6 font-bold text-slate-900"><?= t('Add or update many students from a file') ?></h3>
        <ul class="mt-1 list-disc space-y-1 pl-5 text-sm text-slate-600">
            <li><?= t('A student whose ID is already here is updated; an empty box changes nothing. A row without an ID becomes a new student.') ?></li>
            <li><?= t('Write dates as 2015-12-25. At most %s students at a time.', num(STUDENT_IMPORT_LIMIT)) ?></li>
        </ul>
        <a href="<?= appBaseUrl() ?>/modules/students/export.php?template=1" class="mt-3 <?= UI_BTN_LIGHT ?>"><i data-lucide="file-text" class="h-4 w-4"></i><?= t('Download template') ?></a>
        <form method="post" action="<?= $url ?>#sheet" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-end gap-3"><?= csrfField() ?><input type="hidden" name="action" value="import_csv"><label class="text-sm font-medium"><?= t('Excel or CSV file') ?><input type="file" name="csv_file" accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required class="mt-1 block py-2 text-sm"></label><button class="<?= UI_BTN ?>"><?= t('Upload') ?></button></form>
        <?php if ($importErrors): ?><ul class="mt-4 list-disc space-y-1 rounded-xl bg-amber-50 p-4 pl-8 text-sm text-amber-900"><?php foreach (array_slice($importErrors, 0, 50) as $line): ?><li><?= e($line) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php endif; ?>
</details>
<?php endif; ?>
<?php pageEnd(); ?>
