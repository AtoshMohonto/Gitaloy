<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';

requireRole(ROLE_ADMIN);
$pdo = getDbConnection();

[$success, $error] = handlePost(function (string $action) use ($pdo): string {
    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'delete') {
        $stmt = $pdo->prepare('SELECT (SELECT COUNT(*) FROM centers WHERE organization_id = ?) + (SELECT COUNT(*) FROM users WHERE organization_id = ?)');
        $stmt->execute([$id, $id]);
        if ((int) $stmt->fetchColumn() > 0) {
            throw new RuntimeException('This organization still has schools or users. Make it inactive instead.');
        }
        $pdo->prepare('DELETE FROM organizations WHERE id = ?')->execute([$id]);
        logActivity('Deleted organization #' . $id, 'organizations');
        return 'Organization deleted.';
    }
    $name = postText('name');
    if ($name === '') {
        throw new RuntimeException('Organization name is required.');
    }
    $values = [$name, postText('contact_name', 100) ?: null, postText('phone', 30) ?: null, postText('email') ?: null,
        postText('address', 255) ?: null, postAmount('admission_fee'), postText('notes', 2000) ?: null, postText('principles', 5000) ?: null, isset($_POST['is_active']) ? 1 : 0];
    if ($id > 0) {
        $pdo->prepare('UPDATE organizations SET name = ?, contact_name = ?, phone = ?, email = ?, address = ?, admission_fee = ?, notes = ?, principles = ?, is_active = ? WHERE id = ?')
            ->execute([...$values, $id]);
        logActivity('Updated organization: ' . $name, 'organizations');
        return 'Organization saved.';
    }
    $pdo->prepare('INSERT INTO organizations (name, contact_name, phone, email, address, admission_fee, notes, principles, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute($values);
    logActivity('Added organization: ' . $name, 'organizations');
    return 'Organization saved.';
});

$edit = ['id' => 0, 'name' => '', 'contact_name' => '', 'phone' => '', 'email' => '', 'address' => '', 'admission_fee' => null, 'notes' => '', 'principles' => '', 'is_active' => 1];
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM organizations WHERE id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $edit = $stmt->fetch() ?: $edit;
}
$rows = $pdo->query(
    "SELECT o.*,
            (SELECT COUNT(*) FROM centers c WHERE c.organization_id = o.id) AS schools,
            (SELECT COUNT(*) FROM students s JOIN centers c ON c.id = s.center_id WHERE c.organization_id = o.id AND s.status = 'Active') AS students,
            (SELECT COUNT(*) FROM users u JOIN centers c ON c.id = u.center_id WHERE c.organization_id = o.id AND u.role_id = " . ROLE_TEACHER . ") AS teachers
     FROM organizations o ORDER BY o.is_active DESC, o.name"
)->fetchAll();

pageStart(t('Organizations'), t('Administration'), t('Each organization runs its own Gita schools. Its head, inspectors and teachers see only their own schools.'));
alerts($success, $error);
?>
<section class="<?= UI_CARD ?>" id="form">
    <h2 class="text-lg font-bold text-slate-900"><?= $edit['id'] ? t('Edit organization') : t('Add organization') ?></h2>
    <form method="post" action="<?= appBaseUrl() ?>/modules/organizations/index.php" class="mt-4 grid gap-4 sm:grid-cols-2">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
        <label class="block text-sm font-medium"><?= t('Organization name *') ?><input name="name" required maxlength="150" value="<?= e($edit['name']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Contact person') ?><input name="contact_name" maxlength="100" value="<?= e($edit['contact_name']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Phone') ?><input name="phone" type="tel" maxlength="30" value="<?= e($edit['phone']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Email') ?><input name="email" type="email" maxlength="150" value="<?= e($edit['email']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Address') ?><input name="address" maxlength="255" value="<?= e($edit['address']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Admission fee (Tk, optional)') ?><input name="admission_fee" type="number" min="0" step="1" inputmode="decimal" value="<?= $edit['admission_fee'] !== null ? (float) $edit['admission_fee'] : '' ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium sm:col-span-2"><?= t('Notes') ?><textarea name="notes" rows="2" class="mt-1 <?= UI_INPUT ?>"><?= e($edit['notes']) ?></textarea></label>
        <label class="block text-sm font-medium sm:col-span-2"><?= t('Our principles') ?><textarea name="principles" rows="4" maxlength="5000" class="mt-1 <?= UI_INPUT ?>"><?= e($edit['principles']) ?></textarea></label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="h-5 w-5" <?= $edit['is_active'] ? 'checked' : '' ?>> <span><?= t('Active') ?></span></label>
        <div class="flex gap-2 sm:justify-end">
            <?php if ($edit['id']): ?><a href="<?= appBaseUrl() ?>/modules/organizations/index.php" class="<?= UI_BTN_LIGHT ?>"><?= t('Cancel') ?></a><?php endif; ?>
            <button class="<?= UI_BTN ?>"><?= t('Save') ?></button>
        </div>
    </form>
</section>

<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Organizations') ?> (<?= num(count($rows)) ?>)</h2>
    <?php if (!$rows): ?><p class="mt-3 text-sm text-slate-500"><?= t('No organization yet. Add the first one above.') ?></p><?php endif; ?>
    <div class="mt-4 grid gap-3 md:grid-cols-2">
        <?php foreach ($rows as $row): ?>
            <article class="rounded-xl border border-emerald-100 p-4">
                <div class="flex items-start justify-between gap-2">
                    <h3 class="font-bold text-slate-900"><?= e($row['name']) ?></h3>
                    <?php if (!$row['is_active']): ?><span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600"><?= t('Inactive') ?></span><?php endif; ?>
                </div>
                <p class="text-sm text-slate-600"><?= e(implode(' · ', array_filter([$row['contact_name'], $row['phone'], $row['address']]))) ?></p>
                <p class="mt-2 text-sm text-slate-700"><?= t('%s schools, %s teachers, %s students', num($row['schools']), num($row['teachers']), num($row['students'])) ?></p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <a href="?edit=<?= (int) $row['id'] ?>#form" class="<?= UI_BTN_LIGHT ?>"><?= t('Edit') ?></a>
                    <a href="<?= appBaseUrl() ?>/modules/centers/index.php?organization_id=<?= (int) $row['id'] ?>" class="<?= UI_BTN_LIGHT ?>"><?= t('Schools') ?></a>
                    <form method="post" onsubmit="return confirm(<?= tj('Delete this organization?') ?>);">
                        <?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                        <button class="<?= UI_BTN_DANGER ?>"><?= t('Delete') ?></button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php pageEnd(); ?>
