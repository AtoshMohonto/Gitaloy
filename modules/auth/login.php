<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/../../includes/site_content.php';

if (isset($_GET['logout'])) {
    logoutUser();
}
if (!empty($_SESSION['user_id'])) {
    header('Location: ' . appBaseUrl() . '/modules/dashboard/index.php');
    exit;
}

const LOGIN_TRIES_PER_NAME = 8;
const LOGIN_TRIES_PER_IP = 40; // a school may share one connection

[, $error] = handlePost(function (): string {
    $pdo = getDbConnection();
    $login = postText('login');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if ($login === '' || $password === '') {
        throw new RuntimeException('Username and password are required.');
    }

    $stmt = $pdo->prepare(
        'SELECT (SELECT COUNT(*) FROM login_attempts WHERE login = ? AND ip_address = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE) AS by_name,
                (SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE) AS by_ip'
    );
    $stmt->execute([$login, $ip, $ip]);
    $tries = $stmt->fetch();
    if ($tries['by_name'] >= LOGIN_TRIES_PER_NAME || $tries['by_ip'] >= LOGIN_TRIES_PER_IP) {
        throw new RuntimeException('Too many wrong attempts. Please try again after 15 minutes.');
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1');
    $stmt->execute([$login, $login]);
    $user = $stmt->fetch();
    // Check a password either way, so the answer time does not reveal which names exist.
    $hash = $user['password'] ?? '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
    if (!password_verify($password, $hash) || !$user) {
        $pdo->prepare('INSERT INTO login_attempts (login, ip_address) VALUES (?, ?)')->execute([$login, $ip]);
        $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
        throw new RuntimeException('Wrong username or password.');
    }
    if ((int) $user['is_active'] !== 1) {
        throw new RuntimeException('This account is waiting for approval or has been disabled. Please contact the admin.');
    }

    $pdo->prepare('DELETE FROM login_attempts WHERE login = ? AND ip_address = ?')->execute([$login, $ip]);
    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    $next = $_SESSION['after_login'] ?? '';
    session_regenerate_id(true);
    unset($_SESSION['after_login'], $_SESSION['csrf_token']);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['name'] = $user['name'];
    $_SESSION['role_id'] = (int) $user['role_id'];
    $_SESSION['role_name'] = roleName((int) $user['role_id']);
    logActivity('Logged in', 'auth');

    $home = appBaseUrl() . '/modules/dashboard/index.php';
    $isOwnPage = is_string($next) && preg_match('~^/(?![/\\\\])[^\r\n]*$~', $next) && !str_contains($next, 'login.php');
    header('Location: ' . ($isOwnPage ? $next : $home));
    exit;
});

$pageTitle = 'Sign in';
require_once __DIR__ . '/../../includes/header.php';
?>
<main class="flex flex-1 items-center justify-center px-4 py-10">
    <div class="w-full max-w-md rounded-2xl border border-emerald-100 bg-white p-6 shadow-sm sm:p-8">
        <div class="text-center">
            <img src="<?= asset('assets/img/logo.svg') ?>" alt="" width="64" height="64" class="mx-auto h-16 w-16 rounded-2xl">
            <h1 class="mt-4 text-2xl font-extrabold text-slate-900"><?= e(siteText('login_title')) ?></h1>
            <p class="mt-2 text-sm text-slate-600"><?= e(siteText('login_subtitle')) ?></p>
        </div>
        <div class="mt-5"><?php alerts(null, $error); ?></div>
        <form class="mt-5 space-y-4" method="post" action="<?= appBaseUrl() ?>/modules/auth/login.php">
            <?= csrfField() ?>
            <label class="block text-sm font-semibold text-slate-800"><?= t('Username or email') ?><input type="text" name="login" required maxlength="150" autocomplete="username" autocapitalize="none" value="<?= e(postText('login')) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
            <label class="block text-sm font-semibold text-slate-800"><?= t('Password') ?><input type="password" name="password" required autocomplete="current-password" data-peek class="mt-1 <?= UI_INPUT ?>"></label>
            <button class="<?= UI_BTN ?> w-full"><?= e(siteText('login_button')) ?></button>
        </form>
        <p class="mt-5 text-center text-sm text-slate-600"><?= t('Students sign in with their student ID.') ?></p>
        <p class="mt-1 text-center text-sm text-slate-600"><?= t('Forgot the password? Ask your teacher or the admin for a new one.') ?></p>
        <?php if (($whatsapp = adminWhatsapp(t('Namaskar. I need help to sign in to %s.', appName()) . (postText('login') !== '' ? "\n" . t('Username') . ': ' . postText('login') : ''))) !== ''): ?>
            <a href="<?= e($whatsapp) ?>" target="_blank" rel="noopener" class="mt-4 w-full <?= UI_BTN_LIGHT ?>"><?= whatsappIcon() ?><?= t('Write to the admin on WhatsApp') ?></a>
        <?php endif; ?>
        <a href="<?= appBaseUrl() ?>/modules/auth/register.php" class="mt-5 w-full <?= UI_BTN_LIGHT ?>"><?= t('Add your school') ?></a>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
