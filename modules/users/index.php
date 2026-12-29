<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/user_db.php';

requirePermission('users.manage');
$pdo = getDbConnection();

[$success, $error] = handlePost(function (string $action) use ($pdo): string {
    $id = (int) ($_POST['id'] ?? 0);
    $target = $id > 0 ? getManagedUser($id) : null;
    if ($id > 0 && (!$target || $id === (int) $_SESSION['user_id'])) {
        throw new RuntimeException('You do not have permission to do this.');
    }
    if ($action === 'save') {
        if ($target && in_array((int) $target['role_id'], [ROLE_ADMIN, ROLE_STUDENT], true)) {
            throw new RuntimeException('You do not have permission to do this.');
        }
        $data = userDataFromPost($id);
        if ($target) {
            updateUser($id, $data);
            logActivity('Updated account: ' . $data['name'], 'users');
            return 'Account saved.';
        }
        $data['password'] = newTemporaryPassword();
        createUser($data);
        logActivity('Created account: ' . $data['name'], 'users');
        return t('Login ready. Username: %s, password: %s. Write it down now; it is shown only once.', $data['username'] ?: $data['email'], $data['password']);
    }
    if (!$target || (int) $target['role_id'] === ROLE_ADMIN) {
        throw new RuntimeException('You do not have permission to do this.');
    }
    if ($action === 'reset') {
        $plain = newTemporaryPassword();
        setUserPassword($id, $plain);
        logActivity('Reset password for: ' . $target['name'], 'users');
        return t('Login ready. Username: %s, password: %s. Write it down now; it is shown only once.', $target['username'] ?: $target['email'], $plain);
    }
    if ($action === 'approve' || ($action === 'toggle' && !$target['is_active'])) {
        approveUser($target, ['name' => postText('place_name'), 'center_id' => (int) ($_POST['center_id'] ?? 0), 'organization_id' => (int) ($_POST['organization_id'] ?? 0)]);
        logActivity('Approved account: ' . $target['name'], 'users');
        return t('%s can sign in now.', $target['name']);
    }
    if ($action === 'toggle') {
        $pdo->prepare('UPDATE users SET is_active = 0 WHERE id = ?')->execute([$id]);
        logActivity('Changed account status: ' . $target['name'], 'users');
        return 'Account status changed.';
    }
    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
        logActivity('Deleted account: ' . $target['name'], 'users');
        return 'Account deleted.';
    }
    throw new RuntimeException('Please check the information and try again.');
});

$edit = isset($_GET['edit']) ? getManagedUser((int) $_GET['edit']) : null;
if ($edit && in_array((int) $edit['role_id'], [ROLE_ADMIN, ROLE_STUDENT], true)) {
    $edit = null;
}
$v = $edit ?? ['id' => 0, 'name' => '', 'username' => '', 'email' => '', 'phone' => '', 'role_id' => ROLE_TEACHER, 'organization_id' => null,
    'scope_type' => null, 'scope_id' => null, 'center_id' => null, 'is_active' => 1, 'request_note' => null];
if ($error !== null && ($_POST['action'] ?? '') === 'save') { // keep what was typed
    foreach (['id', 'name', 'username', 'email', 'phone', 'role_id', 'organization_id', 'center_id'] as $key) {
        $v[$key] = is_string($_POST[$key] ?? null) ? $_POST[$key] : $v[$key];
    }
    [$v['scope_type'], $v['scope_id']] = array_pad(explode(':', (string) ($_POST['area'] ?? '')), 2, null);
}

$search = trim((string) ($_GET['q'] ?? ''));
$filterRole = (int) ($_GET['role_id'] ?? 0);
$pending = isset($_GET['pending']);
$users = getManagedUsers($search, $filterRole, $pending);
$roles = assignableRoles();
$centers = getScopedCenters();
$organizations = isAdmin() ? $pdo->query('SELECT id, name FROM organizations ORDER BY name')->fetchAll() : [];
$showArea = count($roles) > 1;
$url = appBaseUrl() . '/modules/users/index.php';

pageStart(t('User accounts'), t('Accounts'), t('Give each person a role. They will see only their own organization, area or school.'));
if (isAdmin()) {
    require __DIR__ . '/../../admin/admin_nav.php';
}
alerts($success, $error);
$requests = pendingRequests();
require __DIR__ . '/pending_list.php';
?>
<section class="<?= UI_CARD ?>" id="form">
    <h2 class="text-lg font-bold text-slate-900"><?= $v['id'] ? t('Edit account') : t('New account') ?></h2>
    <?php if (!empty($v['request_note'])): ?>
        <p class="mt-3 whitespace-pre-line rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"><?= e($v['request_note']) ?></p>
    <?php endif; ?>
    <form method="post" action="<?= $url ?>" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
        <label class="block text-sm font-medium"><?= t('Full name *') ?><input name="name" required maxlength="100" value="<?= e($v['name']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Username (English)') ?><input name="username" maxlength="100" autocapitalize="none" value="<?= e($v['username']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Phone') ?><input name="phone" type="tel" maxlength="30" value="<?= e($v['phone']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Email (optional)') ?><input name="email" type="email" maxlength="150" value="<?= e($v['email']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Role *') ?><select name="role_id" required class="mt-1 <?= UI_INPUT ?>">
            <?php foreach ($roles as $role): ?><option value="<?= (int) $role['id'] ?>" <?= (int) $v['role_id'] === (int) $role['id'] ? 'selected' : '' ?>><?= e(t($role['name'])) ?></option><?php endforeach; ?>
        </select></label>
        <label class="block text-sm font-medium"><?= t('School (for teachers)') ?><select name="center_id" class="mt-1 <?= UI_INPUT ?>"><?= options($centers, $v['center_id'], t('Select')) ?><?php if (isAdmin()): ?><option value="new"><?= t('New independent school for this teacher') ?></option><?php endif; ?></select></label>
        <?php if ($organizations): ?>
            <label class="block text-sm font-medium"><?= t('Organization') ?><select name="organization_id" class="mt-1 <?= UI_INPUT ?>"><?= options($organizations, $v['organization_id'], t('None')) ?></select></label>
        <?php endif; ?>
        <?php if ($showArea): ?>
            <label class="block text-sm font-medium"><?= t('Area (for managers and inspectors)') ?><select name="area" class="mt-1 <?= UI_INPUT ?>">
                <option value=""><?= t('Whole organization') ?></option>
                <?php foreach (getDivisions() as $division): ?>
                    <optgroup label="<?= e($division['name']) ?>">
                        <option value="division:<?= (int) $division['id'] ?>" <?= $v['scope_type'] === 'division' && (int) $v['scope_id'] === (int) $division['id'] ? 'selected' : '' ?>><?= e($division['name']) ?> — <?= t('whole division') ?></option>
                        <?php foreach (getDistricts((int) $division['id']) as $district): ?>
                            <option value="district:<?= (int) $district['id'] ?>" <?= $v['scope_type'] === 'district' && (int) $v['scope_id'] === (int) $district['id'] ? 'selected' : '' ?>><?= e($district['name']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select></label>
        <?php endif; ?>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="h-5 w-5" <?= $v['is_active'] || $v['request_note'] ? 'checked' : '' ?>> <span><?= t('Can sign in') ?></span></label>
        <div class="flex gap-2 sm:col-span-2 lg:col-span-3">
            <button class="<?= UI_BTN ?>"><?= t('Save account') ?></button>
            <?php if ($v['id']): ?><a href="<?= $url ?>" class="<?= UI_BTN_LIGHT ?>"><?= t('Cancel') ?></a><?php endif; ?>
        </div>
    </form>
</section>

<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Accounts') ?> (<?= num(count($users)) ?>)</h2>
    <form method="get" class="mt-3 flex flex-wrap gap-2">
        <input aria-label="<?= t('Search') ?>" type="search" name="q" value="<?= e($search) ?>" placeholder="<?= t('Name, username or phone') ?>" class="<?= UI_INPUT ?> sm:!w-64">
        <select aria-label="<?= t('Role') ?>" name="role_id" class="<?= UI_INPUT ?> sm:!w-48">
            <option value=""><?= t('All roles') ?></option>
            <?php foreach (isAdmin() ? getAllRoles() : $roles as $role): ?><option value="<?= (int) $role['id'] ?>" <?= $filterRole === (int) $role['id'] ? 'selected' : '' ?>><?= e(t($role['name'])) ?></option><?php endforeach; ?>
        </select>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="pending" value="1" class="h-5 w-5" <?= $pending ? 'checked' : '' ?>> <span><?= t('Waiting for approval') ?></span></label>
        <button class="<?= UI_BTN_LIGHT ?>"><?= t('Search') ?></button>
    </form>
    <?php if (!$users): ?><p class="mt-4 text-sm text-slate-500"><?= t('No accounts found.') ?></p><?php endif; ?>
    <div class="mt-4 grid gap-3 md:grid-cols-2">
        <?php foreach ($users as $user): ?>
            <?php $self = (int) $user['id'] === (int) $_SESSION['user_id']; $locked = $self || (int) $user['role_id'] === ROLE_ADMIN; ?>
            <article class="rounded-xl border border-emerald-100 p-4">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h3 class="truncate font-bold text-slate-900"><?= e($user['name']) ?></h3>
                        <p class="truncate text-xs text-slate-500"><?= e($user['username'] ?: $user['email']) ?></p>
                    </div>
                    <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold <?= $user['is_active'] ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' ?>"><?= $user['is_active'] ? t('Active') : ($user['request_note'] ? t('Waiting for approval') : t('Disabled')) ?></span>
                </div>
                <p class="mt-1 text-sm font-semibold text-emerald-800"><?= e(t($user['role_name'])) ?></p>
                <p class="text-sm text-slate-600"><?= e(implode(' · ', array_filter([$user['organization_name'], $user['area_name'], $user['center_name'], $user['phone']]))) ?></p>
                <?php if (!$locked): ?>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <?php if ((int) $user['role_id'] !== ROLE_STUDENT): ?><a href="?edit=<?= (int) $user['id'] ?>#form" class="<?= UI_BTN_LIGHT ?>"><?= t('Edit') ?></a><?php endif; ?>
                        <form method="post" action="<?= $url ?>"><?= csrfField() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $user['id'] ?>"><button class="<?= UI_BTN_LIGHT ?>"><?= $user['is_active'] ? t('Disable') : t('Activate') ?></button></form>
                        <form method="post" action="<?= $url ?>" onsubmit="return confirm(<?= tj('Give this person a new password?') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= (int) $user['id'] ?>"><button class="<?= UI_BTN_LIGHT ?>"><?= t('New password') ?></button></form>
                        <form method="post" action="<?= $url ?>" onsubmit="return confirm(<?= tj('Delete this account?') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $user['id'] ?>"><button class="<?= UI_BTN_DANGER ?>"><?= t('Delete') ?></button></form>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php pageEnd(); ?>
