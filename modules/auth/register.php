<?php
/** Request an account as a teacher or organization. The admin approves it. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/../users/user_db.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . appBaseUrl() . '/modules/dashboard/index.php');
    exit;
}
$roles = [ROLE_TEACHER => 'Teacher of a Gita school', ROLE_ORG_HEAD => 'Head of an organization with several schools'];

$whatsapp = '';
[$success, $error] = handlePost(function () use ($roles, &$whatsapp): string {
    if (postText('website') !== '') {
        return 'Request sent. You can sign in after the admin approves it.'; // a robot filled the hidden field
    }
    $name = postText('name', 100);
    $username = postText('username', 100);
    $phone = postText('phone', 30);
    $school = postText('school');
    $village = postText('village', 100);
    $upazilaId = (int) ($_POST['upazila_id'] ?? 0);
    $stmt = getDbConnection()->prepare('SELECT up.name AS upazila, d.name AS district FROM upazilas up JOIN districts d ON d.id = up.district_id WHERE up.id = ?');
    $stmt->execute([$upazilaId]);
    $area = $stmt->fetch();
    $place = $area ? implode(', ', array_filter([$village, $area['upazila'], $area['district']])) : '';
    $roleId = (int) ($_POST['role_id'] ?? 0);
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if ($name === '' || $phone === '' || $school === '' || $place === '' || !isset($roles[$roleId])) {
        throw new RuntimeException('Please fill in every box.');
    }
    if (!preg_match('/^[A-Za-z0-9._-]{3,}$/', $username)) {
        throw new RuntimeException('Username: at least 3 English letters or numbers, no spaces.');
    }
    if (mb_strlen($password) < 8) {
        throw new RuntimeException('The password must have at least 8 characters.');
    }
    if (loginTaken($username)) {
        throw new RuntimeException('That username or email is already in use.');
    }
    $pdo = getDbConnection();
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM activity_log WHERE module = 'register' AND ip_address = ? AND created_at > NOW() - INTERVAL 1 HOUR");
    $stmt->execute([$ip]);
    if ((int) $stmt->fetchColumn() >= 5) {
        throw new RuntimeException('Too many requests. Please try again after an hour.');
    }
    $id = createUser([
        'name' => $name, 'username' => $username, 'email' => '', 'phone' => $phone, 'role_id' => $roleId,
        'is_active' => 0, 'request_note' => $school . "\n" . $place, 'password' => $password, 'must_change_password' => 0,
    ]);
    $pdo->prepare('UPDATE users SET request_data = ? WHERE id = ?')->execute([json_encode([
        'school' => $school, 'place' => $place, 'upazila_id' => $upazilaId, 'village' => $village,
    ], JSON_UNESCAPED_UNICODE), $id]);
    logActivity('Account request: ' . $name, 'register', $id, $name, $roleId);
    $whatsapp = adminWhatsapp(implode("\n", [
        t('Namaskar. I have asked for an account on %s.', appName()), '',
        t('Name') . ': ' . $name,
        t('Role') . ': ' . t($roles[$roleId]),
        t('Name of the school or organization') . ': ' . $school,
        t('Address') . ': ' . $place,
        t('Phone') . ': ' . $phone,
        t('Username') . ': ' . $username, '',
        t('Please look at my request and approve it. Thank you.'),
    ]));
    return 'Request sent. You can sign in after the admin approves it.';
});

$value = fn(string $key): string => $error !== null ? e(postText($key, 200)) : '';
[$division, $district, $upazila] = $error !== null ? [(int) ($_POST['division'] ?? 0), (int) ($_POST['district'] ?? 0), (int) ($_POST['upazila_id'] ?? 0)] : [0, 0, 0];
$pageTitle = 'Add your school';
require_once __DIR__ . '/../../includes/header.php';
?>
<main class="flex flex-1 items-center justify-center px-4 py-10">
    <div class="w-full max-w-lg rounded-2xl border border-emerald-100 bg-white p-6 shadow-sm sm:p-8">
        <h1 class="text-2xl font-extrabold text-slate-900"><?= t('Add your school') ?></h1>
        <p class="mt-2 text-sm text-slate-600"><?= t('Tell us who you are and where you teach. The admin checks the request and opens your account.') ?></p>
        <div class="mt-5"><?php alerts($success, $error); ?></div>
        <?php if ($whatsapp !== ''): ?>
            <p class="mt-4 text-sm text-slate-700"><?= t('To have it approved sooner, tell the admin on WhatsApp. The message is already written; you only press send.') ?></p>
            <a href="<?= e($whatsapp) ?>" target="_blank" rel="noopener" class="mt-3 w-full <?= UI_BTN ?>"><?= whatsappIcon() ?><?= t('Tell the admin on WhatsApp') ?></a>
        <?php endif; ?>
        <?php if ($success === null): ?>
            <form data-place-form class="mt-5 space-y-4" method="post" action="<?= appBaseUrl() ?>/modules/auth/register.php">
                <?= csrfField() ?>
                <div class="hidden" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
                <fieldset>
                    <legend class="text-sm font-semibold text-slate-800"><?= t('I am a') ?></legend>
                    <?php foreach ($roles as $id => $label): ?>
                        <label class="mt-2 flex min-h-[48px] cursor-pointer items-center gap-3 rounded-xl border border-emerald-200 px-4 py-2 text-sm font-semibold has-[:checked]:border-emerald-700 has-[:checked]:bg-emerald-50"><input type="radio" name="role_id" value="<?= $id ?>" required class="h-5 w-5" <?= (int) ($_POST['role_id'] ?? ROLE_TEACHER) === $id ? 'checked' : '' ?>> <span><?= t($label) ?></span></label>
                    <?php endforeach; ?>
                </fieldset>
                <label class="block text-sm font-semibold text-slate-800"><?= t('Your name') ?><input name="name" required maxlength="100" autocomplete="name" value="<?= $value('name') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <label class="block text-sm font-semibold text-slate-800"><?= t('Phone') ?><input name="phone" type="tel" required maxlength="30" autocomplete="tel" value="<?= $value('phone') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <label class="block text-sm font-semibold text-slate-800"><?= t('Name of the school or organization') ?><input name="school" required maxlength="150" value="<?= $value('school') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm font-semibold text-slate-800"><?= t('Division') ?><select name="division" data-place="division" required class="mt-1 <?= UI_INPUT ?>"><?= options(getDivisions(), $division, t('Select')) ?></select></label>
                    <label class="block text-sm font-semibold text-slate-800"><?= t('District') ?><select name="district" data-place="district" required class="mt-1 <?= UI_INPUT ?>"><?= options($division ? getDistricts($division) : [], $district, t('Select')) ?></select></label>
                    <label class="block text-sm font-semibold text-slate-800"><?= t('Upazila') ?><select name="upazila_id" data-place="upazila" required class="mt-1 <?= UI_INPUT ?>"><?= options($district ? getUpazilas($district) : [], $upazila, t('Select')) ?></select></label>
                    <label class="block text-sm font-semibold text-slate-800"><?= t('Village') ?><input name="village" required maxlength="100" value="<?= $value('village') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                </div>
                <label class="block text-sm font-semibold text-slate-800"><?= t('Username (English)') ?><input name="username" required maxlength="100" pattern="[A-Za-z0-9._\-]{3,}" autocapitalize="none" autocomplete="username" value="<?= $value('username') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <label class="block text-sm font-semibold text-slate-800"><?= t('Password (at least 8 characters)') ?><input name="password" type="password" required minlength="8" autocomplete="new-password" data-peek class="mt-1 <?= UI_INPUT ?>"></label>
                <button class="<?= UI_BTN ?> w-full"><?= t('Send request') ?></button>
                <p class="text-center text-xs text-slate-600"><?= t('By sending this you accept the %s and the %s.', '<a class="underline" href="' . appBaseUrl() . '/terms.php">' . t('terms') . '</a>', '<a class="underline" href="' . appBaseUrl() . '/privacy.php">' . t('privacy policy') . '</a>') ?></p>
            </form>
        <?php endif; ?>
        <p class="mt-5 text-center text-sm text-slate-600"><?= t('Students do not apply here. The teacher creates their login.') ?></p>
        <a href="<?= appBaseUrl() ?>/modules/auth/login.php" class="mt-3 w-full <?= UI_BTN_LIGHT ?>"><?= t('Back to sign in') ?></a>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
