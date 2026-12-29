<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../chat/chat_db.php';

requireAuth();

$pdo = getDbConnection();
$userId = (int) currentUser()['id'];

$stmt = $pdo->prepare('SELECT id, name, username, email, phone, role_id, photo FROM users WHERE id = ?');
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    header('Location: ' . appBaseUrl() . '/modules/auth/login.php?logout=1');
    exit;
}

$chatChoice = isTeacher() && currentOrganizationId() === 0; // people in an organization talk only inside it
$chatOpen = (int) (currentUser()['chat_open'] ?? 0) === 1;
$success = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!validateCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request. Please refresh and try again.';
    } elseif ($action === 'profile') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $emailTaken = $pdo->prepare('SELECT 1 FROM users WHERE id <> ? AND (email = ? OR username = ?)');
        $emailTaken->execute([$userId, $email, $email]);
        $phone = trim($_POST['phone'] ?? '');

        if ($name === '') {
            $error = 'Name is required.';
        } elseif ($email !== '' && $emailTaken->fetchColumn() !== false) {
            $error = 'That email is already registered.';
        } else {
            $photo = $user['photo'] ?? null;
            if (isset($_POST['remove_photo'])) {
                $photo = null;
            } elseif (!empty($_FILES['photo']['name'])) {
                try {
                    $photo = handlePhotoUpload($_FILES['photo']);
                } catch (RuntimeException $e) {
                    $error = $e->getMessage();
                }
            }

            if ($error === null) {
                $stmt = $pdo->prepare('UPDATE users SET name = ?, email = ?, phone = ?, photo = ? WHERE id = ?');
                $stmt->execute([$name, $email !== '' ? $email : null, $phone !== '' ? $phone : null, $photo, $userId]);
                $_SESSION['name'] = $name;
                if (isStudent()) {
                    $pdo->prepare('UPDATE students SET photo = ? WHERE user_id = ?')->execute([$photo, $userId]);
                }
                logActivity('Updated own profile', 'account');
                $success = 'Profile updated.';
                $user['name'] = $name;
                $user['email'] = $email;
                $user['phone'] = $phone;
                $user['photo'] = $photo;
            }
        }
    } elseif ($action === 'chat' && $chatChoice) {
        $chatOpen = isset($_POST['chat_open']);
        setChatOpen($chatOpen);
        $success = 'Saved.';
    } elseif ($action === 'password') {
        $current = $_POST['current_password'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $hash = $stmt->fetchColumn();

        if ($current === '' || $newPass === '' || $confirm === '') {
            $error = 'All password fields are required.';
        } elseif (!password_verify($current, $hash)) {
            $error = 'Your current password is incorrect.';
        } elseif (mb_strlen($newPass) < 8) {
            $error = 'New password must be at least 8 characters.';
        } elseif ($newPass === $current) {
            $error = 'Please choose a password you have not used here.';
        } elseif ($newPass !== $confirm) {
            $error = 'New password and confirmation do not match.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET password = ?, must_change_password = 0 WHERE id = ?');
            $stmt->execute([password_hash($newPass, PASSWORD_DEFAULT), $userId]);
            logActivity('Changed own password', 'account');
            $success = 'Password changed successfully.';
        }
    }
}

$mustChange = (int) $pdo->query('SELECT must_change_password FROM users WHERE id = ' . $userId)->fetchColumn() === 1;
$pageTitle = 'My Account';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex bg-emerald-50/40">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="min-w-0 flex-1 p-4 sm:p-6 lg:p-10">
        <div class="max-w-7xl mx-auto space-y-6">
            <section>
                <div>
                    <h1 class="text-2xl font-extrabold text-slate-900"><?= t('My Account') ?></h1>
                    <p class="mt-1 max-w-2xl text-sm text-slate-600"><?= t('Review your profile details, update your information, and change your password.') ?></p>
                </div>
            </section>

            <?php if ($mustChange): ?>
                <div role="alert" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900"><?= t('Please set your own password first. The rest opens after that.') ?></div>
            <?php endif; ?>
            <?php if ($success !== null): ?>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800"><?= htmlspecialchars(t($success)) ?></div>
            <?php endif; ?>
            <?php if ($error !== null): ?>
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700"><?= htmlspecialchars(t($error)) ?></div>
            <?php endif; ?>

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="lg:col-span-1">
                    <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                        <div class="flex items-center gap-4">
                            <?php if (!empty($user['photo'])): ?>
                                <img src="<?= appBaseUrl() ?>/<?= htmlspecialchars($user['photo']) ?>" alt="" class="h-14 w-14 shrink-0 rounded-2xl border border-emerald-100 object-cover">
                            <?php else: ?>
                                <span class="grid h-14 w-14 shrink-0 place-items-center rounded-2xl bg-emerald-100 text-xl font-extrabold text-emerald-700">
                                    <?= htmlspecialchars(initial($user['name'])) ?>
                                </span>
                            <?php endif; ?>
                            <div class="min-w-0">
                                <p class="truncate text-base font-bold text-slate-900"><?= htmlspecialchars($user['name']) ?></p>
                                <p class="text-sm font-semibold text-emerald-700"><?= htmlspecialchars(t(roleName((int) $user['role_id']))) ?></p>
                            </div>
                        </div>
                        <dl class="mt-5 space-y-3 text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-slate-500"><?= t('Username') ?></dt>
                                <dd class="font-semibold text-slate-700"><?= htmlspecialchars($user['username'] ?: '—') ?></dd>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-slate-500"><?= t('Email') ?></dt>
                                <dd class="font-semibold text-slate-700"><?= htmlspecialchars($user['email'] ?: '—') ?></dd>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-slate-500"><?= t('Phone') ?></dt>
                                <dd class="font-semibold text-slate-700"><?= htmlspecialchars($user['phone'] ?: '—') ?></dd>
                            </div>
                        </dl>
                    </section>
                </div>

                <div class="lg:col-span-2 space-y-6">
                    <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                        <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                            <h2 class="text-base font-bold text-slate-800"><?= t('Profile information') ?></h2>
                        </header>
                        <form method="post" class="p-5 space-y-4" enctype="multipart/form-data">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="profile">
                            <div class="grid gap-4 md:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-slate-500" for="name"><?= t('Full name *') ?></label>
                                    <input id="name" name="name" type="text" value="<?= htmlspecialchars($user['name']) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-slate-500" for="email"><?= t('Email') ?></label>
                                    <input id="email" name="email" type="email" value="<?= htmlspecialchars($user['email'] ?? '') ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-slate-500" for="phone"><?= t('Phone') ?></label>
                                    <input id="phone" name="phone" type="text" value="<?= htmlspecialchars($user['phone'] ?? '') ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-slate-500" for="photo"><?= t('Profile photo (JPG)') ?></label>
                                    <div class="flex flex-wrap items-center gap-3">
                                        <input id="photo" name="photo" type="file" accept="image/jpeg,.jpg,.jpeg" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm text-slate-500">
                                        <?php if (!empty($user['photo'])): ?>
                                            <label class="inline-flex items-center gap-2 text-sm text-slate-600">
                                                <input type="checkbox" name="remove_photo" value="1" class="rounded border-emerald-300 text-emerald-700 focus:ring-emerald-200">
                                                <?= t('Remove photo') ?>

                                            </label>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center justify-end gap-2 border-t border-emerald-100 pt-4">
                                <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-emerald-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-700">
                                    <i data-lucide="user-check" class="h-4 w-4"></i><?= t('Update profile') ?>

                                </button>
                            </div>
                        </form>
                    </section>

                    <?php if ($chatChoice): ?>
                    <section id="chat" class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                        <h2 class="text-base font-bold text-slate-800"><?= t('Messages with others') ?></h2>
                        <p class="mt-1 text-sm text-slate-600"><?= t('When this is on, other independent teachers who also switched it on can write to you, and the admin can add you to a group. When it is off, only the admin can write to you.') ?></p>
                        <form method="post" class="mt-3 flex flex-wrap items-center justify-between gap-3">
                            <?= csrfField() ?><input type="hidden" name="action" value="chat">
                            <label class="flex min-h-[44px] items-center gap-3 text-sm font-semibold text-slate-800"><input type="checkbox" name="chat_open" value="1" class="h-5 w-5" <?= $chatOpen ? 'checked' : '' ?>> <span><?= t('I want to talk with other teachers') ?></span></label>
                            <button class="min-h-[44px] rounded-xl bg-emerald-700 px-5 text-sm font-bold text-white hover:bg-emerald-800"><?= t('Save') ?></button>
                        </form>
                    </section>
                    <?php endif; ?>

                    <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                        <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                            <h2 class="text-base font-bold text-slate-800"><?= t('Change password') ?></h2>
                            <p class="ml-auto text-xs font-medium text-slate-500"><?= t('At least 8 characters') ?></p>
                        </header>
                        <form method="post" class="p-5 space-y-4">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="password">
                            <div class="grid gap-4 md:grid-cols-3">
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-slate-500" for="current_password"><?= t('Current password') ?></label>
                                    <input id="current_password" name="current_password" type="password" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-slate-500" for="new_password"><?= t('New password') ?></label>
                                    <input id="new_password" name="new_password" type="password" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-slate-500" for="confirm_password"><?= t('Confirm password') ?></label>
                                    <input id="confirm_password" name="confirm_password" type="password" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                                </div>
                            </div>
                            <div class="flex items-center justify-end gap-2 border-t border-emerald-100 pt-4">
                                <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-emerald-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-700">
                                    <i data-lucide="lock" class="h-4 w-4"></i><?= t('Change password') ?>

                                </button>
                            </div>
                        </form>
                    </section>
                </div>
            </div>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
