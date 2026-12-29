<?php
/** Gita schools: add, edit, close. Admin sees all; an organization sees its own. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/../../admin/admin_db.php';

requireAuth();
$ownOnly = !hasPermission('centers.manage') && isIndependentTeacher(); // may change the own school, not add or delete
if (!$ownOnly) {
    requirePermission('centers.manage');
}
$pdo = getDbConnection();
$days = ['Friday', 'Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'];

[$success, $error] = handlePost(function (string $action) use ($pdo, $days, $ownOnly): string {
    $id = (int) ($_POST['id'] ?? 0);
    if (($id > 0 && !centerInScope($id)) || ($ownOnly && ($id === 0 || $action !== 'save'))) {
        throw new RuntimeException('You do not have permission to do this.');
    }
    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM centers WHERE id = ?')->execute([$id]);
        logActivity('Deleted school #' . $id, 'centers');
        return 'School deleted.';
    }

    $name = postText('name');
    $upazilaId = (int) ($_POST['upazila_id'] ?? 0);
    $villageName = postText('village', 100);
    if ($name === '' || $upazilaId <= 0 || $villageName === '') {
        throw new RuntimeException('School name, upazila and village are required.');
    }
    $stmt = $pdo->prepare('SELECT d.id AS district_id, d.division_id FROM upazilas up JOIN districts d ON d.id = up.district_id WHERE up.id = ?');
    $stmt->execute([$upazilaId]);
    $place = $stmt->fetch();
    if (!$place) {
        throw new RuntimeException('Please choose a valid upazila.');
    }
    $user = currentUser();
    if (!isAdmin() && !empty($user['scope_id'])) {
        $inArea = $user['scope_type'] === 'district' ? (int) $place['district_id'] : (int) $place['division_id'];
        if ($inArea !== (int) $user['scope_id']) {
            throw new RuntimeException('This place is outside your area.');
        }
    }

    // The village is typed by name; an existing one is reused.
    $stmt = $pdo->prepare('SELECT id FROM villages WHERE upazila_id = ? AND name = ? LIMIT 1');
    $stmt->execute([$upazilaId, $villageName]);
    $villageId = (int) $stmt->fetchColumn() ?: addVillage($upazilaId, $villageName);

    $organizationId = isAdmin() ? ((int) ($_POST['organization_id'] ?? 0) ?: null) : (currentOrganizationId() ?: null);
    if (!isAdmin() && $id > 0 && $organizationId === null) {
        $stmt = $pdo->prepare('SELECT organization_id FROM centers WHERE id = ?'); // area managers cannot detach a school
        $stmt->execute([$id]);
        $organizationId = $stmt->fetchColumn() ?: null;
    }
    $day = in_array($_POST['class_day'] ?? '', $days, true) ? $_POST['class_day'] : 'Friday';
    $values = [$name, $organizationId, $villageId, postText('para', 100) ?: null, $day, postText('class_time', 50) ?: null,
        postAmount('admission_fee'), postText('description', 1000) ?: null, isset($_POST['is_active']) ? 1 : 0];
    if ($id > 0) {
        $pdo->prepare('UPDATE centers SET name = ?, organization_id = ?, village_id = ?, para = ?, class_day = ?, class_time = ?, admission_fee = ?, description = ?, is_active = ? WHERE id = ?')
            ->execute([...$values, $id]);
        logActivity('Updated school: ' . $name, 'centers');
    } else {
        $pdo->prepare('INSERT INTO centers (name, organization_id, village_id, para, class_day, class_time, admission_fee, description, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute($values);
        logActivity('Added school: ' . $name, 'centers');
    }
    return 'School saved.';
});

$edit = null;
if ($ownOnly) {
    $_GET['edit'] = (int) currentUser()['center_id'];
}
if (isset($_GET['edit']) && centerInScope((int) $_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT c.*, v.name AS village_name, v.upazila_id, up.district_id, d.division_id
        FROM centers c LEFT JOIN villages v ON v.id = c.village_id LEFT JOIN upazilas up ON up.id = v.upazila_id LEFT JOIN districts d ON d.id = up.district_id WHERE c.id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $edit = $stmt->fetch() ?: null;
}
$v = $edit ?? ['id' => 0, 'name' => '', 'organization_id' => (int) ($_GET['organization_id'] ?? 0), 'village_name' => '', 'upazila_id' => 0, 'district_id' => 0,
    'division_id' => 0, 'para' => '', 'class_day' => 'Friday', 'class_time' => '', 'admission_fee' => null, 'description' => '', 'is_active' => 1];

$organizations = isAdmin() ? $pdo->query('SELECT id, name FROM organizations ORDER BY name')->fetchAll() : [];
$filterOrg = isAdmin() ? (int) ($_GET['organization_id'] ?? 0) : 0;
$rows = $pdo->query(
    "SELECT c.*, o.name AS organization_name, v.name AS village_name, up.name AS upazila_name, d.name AS district_name,
            (SELECT COUNT(*) FROM students s WHERE s.center_id = c.id AND s.status = 'Active') AS students,
            (SELECT GROUP_CONCAT(u.name SEPARATOR ', ') FROM users u WHERE u.center_id = c.id AND u.role_id = " . ROLE_TEACHER . ' AND u.is_active = 1) AS teachers,
            (SELECT MAX(ss.session_date) FROM sessions ss WHERE ss.center_id = c.id) AS last_class
     FROM centers c
     LEFT JOIN organizations o ON o.id = c.organization_id
     LEFT JOIN villages v ON v.id = c.village_id
     LEFT JOIN upazilas up ON up.id = v.upazila_id
     LEFT JOIN districts d ON d.id = up.district_id
     WHERE ' . centerScopeSql('c.id') . ($filterOrg ? ' AND c.organization_id = ' . $filterOrg : '') . '
     ORDER BY c.is_active DESC, c.name'
)->fetchAll();

pageStart(t('Gita schools'), t('Schools'), t('Every place where children gather for Gita class.'));
alerts($success, $error);
?>
<section class="<?= UI_CARD ?>" id="form">
    <h2 class="text-lg font-bold text-slate-900"><?= $edit ? t('Edit school') : t('Add school') ?></h2>
    <form method="post" action="<?= appBaseUrl() ?>/modules/centers/index.php" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-place-form>
        <?= csrfField() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
        <label class="block text-sm font-medium"><?= t('School name *') ?><input name="name" required maxlength="150" value="<?= e($v['name']) ?>" placeholder="<?= t('e.g. Purba Para Gita School') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <?php if ($organizations): ?>
            <label class="block text-sm font-medium"><?= t('Organization') ?><select name="organization_id" class="mt-1 <?= UI_INPUT ?>"><?= options($organizations, $v['organization_id'], t('Independent school')) ?></select></label>
        <?php endif; ?>
        <label class="block text-sm font-medium"><?= t('Division *') ?><select data-place="division" required class="mt-1 <?= UI_INPUT ?>"><?= options(getDivisions(), $v['division_id'], t('Select')) ?></select></label>
        <label class="block text-sm font-medium"><?= t('District *') ?><select data-place="district" required class="mt-1 <?= UI_INPUT ?>"><?= options($v['division_id'] ? getDistricts((int) $v['division_id']) : [], $v['district_id'], t('Select')) ?></select></label>
        <label class="block text-sm font-medium"><?= t('Upazila *') ?><select name="upazila_id" data-place="upazila" required class="mt-1 <?= UI_INPUT ?>"><?= options($v['district_id'] ? getUpazilas((int) $v['district_id']) : [], $v['upazila_id'], t('Select')) ?></select></label>
        <label class="block text-sm font-medium"><?= t('Village *') ?><input name="village" required maxlength="100" value="<?= e($v['village_name']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Para / place') ?><input name="para" maxlength="100" value="<?= e($v['para']) ?>" placeholder="<?= t('e.g. Kali Mandir ground') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Class day') ?><select name="class_day" class="mt-1 <?= UI_INPUT ?>">
            <?php foreach ($days as $day): ?><option value="<?= $day ?>" <?= $v['class_day'] === $day ? 'selected' : '' ?>><?= t($day) ?></option><?php endforeach; ?>
        </select></label>
        <label class="block text-sm font-medium"><?= t('Class time') ?><input name="class_time" maxlength="50" value="<?= e($v['class_time']) ?>" placeholder="<?= t('e.g. 9:00 - 11:00 am') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Admission fee (Tk, optional)') ?><input name="admission_fee" type="number" min="0" step="1" inputmode="decimal" value="<?= $v['admission_fee'] !== null ? (float) $v['admission_fee'] : '' ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium sm:col-span-2"><?= t('Description') ?><input name="description" maxlength="1000" value="<?= e($v['description']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="h-5 w-5" <?= $v['is_active'] ? 'checked' : '' ?>> <span><?= t('Running now') ?></span></label>
        <div class="flex gap-2 sm:col-span-2 lg:col-span-3">
            <button class="<?= UI_BTN ?>"><?= t('Save school') ?></button>
            <?php if ($edit && !$ownOnly): ?><a href="<?= appBaseUrl() ?>/modules/centers/index.php" class="<?= UI_BTN_LIGHT ?>"><?= t('Cancel') ?></a><?php endif; ?>
        </div>
    </form>
</section>

<?php if (!$ownOnly): ?>
<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Gita schools') ?> (<?= num(count($rows)) ?>)</h2>
    <?php if (!$rows): ?><p class="mt-3 text-sm text-slate-500"><?= t('No school yet. Add the first one above.') ?></p><?php endif; ?>
    <div class="mt-4 grid gap-3 md:grid-cols-2">
        <?php foreach ($rows as $row): ?>
            <article class="rounded-xl border border-emerald-100 p-4">
                <div class="flex items-start justify-between gap-2">
                    <h3 class="font-bold text-slate-900"><?= e($row['name']) ?></h3>
                    <?php if (!$row['is_active']): ?><span class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600"><?= t('Closed') ?></span><?php endif; ?>
                </div>
                <p class="text-sm text-slate-600"><?= e(implode(', ', array_filter([$row['para'], $row['village_name'], $row['upazila_name'], $row['district_name']]))) ?></p>
                <p class="text-sm text-slate-600"><?= e($row['organization_name'] ?: t('Independent school')) ?></p>
                <p class="mt-2 text-sm text-slate-700"><?= t('%s students', num($row['students'])) ?> · <?= e($row['teachers'] ?: t('No teacher yet')) ?></p>
                <p class="text-xs text-slate-500"><?= t('Last class: %s', $row['last_class'] ? dateText($row['last_class']) : '—') ?></p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <a href="?edit=<?= (int) $row['id'] ?>#form" class="<?= UI_BTN_LIGHT ?>"><?= t('Edit') ?></a>
                    <a href="<?= appBaseUrl() ?>/modules/students/index.php?center_id=<?= (int) $row['id'] ?>" class="<?= UI_BTN_LIGHT ?>"><?= t('Students') ?></a>
                    <a href="<?= appBaseUrl() ?>/modules/centers/options.php?id=<?= (int) $row['id'] ?>" class="<?= UI_BTN_LIGHT ?>"><?= t('Rules and options') ?></a>
                    <form method="post" onsubmit="return confirm(<?= tj('Delete this school? This works only when it has no students or classes.') ?>);">
                        <?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                        <button class="<?= UI_BTN_DANGER ?>"><?= t('Delete') ?></button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
<?php pageEnd(); ?>
