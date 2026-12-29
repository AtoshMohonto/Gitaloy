<?php
/** The organization of the signed-in person: name, contact and principles. Its head can change them. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';

requireAuth();
$pdo = getDbConnection();
$id = currentOrganizationId();
if ($id === 0) {
    header('Location: ' . appBaseUrl() . '/modules/dashboard/index.php');
    exit;
}
$canEdit = isOrgHead() && (int) (currentUser()['organization_id'] ?? 0) === $id;
[$success, $error] = handlePost(function () use ($pdo, $id, $canEdit): string {
    $name = postText('name');
    if (!$canEdit) {
        throw new RuntimeException('You do not have permission to do this.');
    }
    if ($name === '') {
        throw new RuntimeException('Organization name is required.');
    }
    $pdo->prepare('UPDATE organizations SET name = ?, contact_name = ?, phone = ?, email = ?, address = ?, principles = ? WHERE id = ?')
        ->execute([$name, postText('contact_name', 100) ?: null, postText('phone', 30) ?: null, postText('email') ?: null, postText('address', 255) ?: null, postText('principles', 5000) ?: null, $id]);
    logActivity('Updated organization: ' . $name, 'organizations');
    return 'Organization saved.';
});
$org = $pdo->query("SELECT * FROM organizations WHERE id = $id")->fetch();

pageStart($org['name'], t('My organization'), implode(' · ', array_filter([$org['contact_name'], $org['phone'], $org['address']])), 'max-w-4xl');
alerts($success, $error);
?>
<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Our principles') ?></h2>
    <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-700"><?= e($org['principles'] ?: t('Nothing written yet.')) ?></p>
</section>
<?php if ($canEdit): ?>
<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Name, contact and principles') ?></h2>
    <p class="mt-1 text-sm text-slate-600"><?= t('Your people see this name at the top of every page after they sign in.') ?></p>
    <form method="post" class="mt-4 grid gap-4 sm:grid-cols-2">
        <?= csrfField() ?><input type="hidden" name="action" value="save">
        <label class="block text-sm font-medium"><?= t('Organization name *') ?><input name="name" required maxlength="150" value="<?= e($org['name']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Contact person') ?><input name="contact_name" maxlength="100" value="<?= e($org['contact_name']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Phone') ?><input name="phone" type="tel" maxlength="30" value="<?= e($org['phone']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium"><?= t('Email') ?><input name="email" type="email" maxlength="150" value="<?= e($org['email']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium sm:col-span-2"><?= t('Address') ?><input name="address" maxlength="255" value="<?= e($org['address']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="block text-sm font-medium sm:col-span-2"><?= t('Our principles') ?><textarea name="principles" rows="8" maxlength="5000" placeholder="<?= t('One on each line') ?>" class="mt-1 <?= UI_INPUT ?>"><?= e($org['principles']) ?></textarea></label>
        <div><button class="<?= UI_BTN ?>"><?= t('Save') ?></button></div>
    </form>
</section>
<?php endif; ?>
<?php pageEnd(); ?>
