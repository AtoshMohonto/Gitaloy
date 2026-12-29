<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole(ROLE_ADMIN);

$pdo = getDbConnection();

$filters = [
    'module' => trim($_GET['module'] ?? ''),
    'user_id' => trim($_GET['user_id'] ?? ''),
];

$sql = 'SELECT * FROM activity_log WHERE 1=1';
$params = [];
if ($filters['module'] !== '') {
    $sql .= ' AND module = ?';
    $params[] = $filters['module'];
}
if ($filters['user_id'] !== '') {
    $sql .= ' AND user_id = ?';
    $params[] = (int) $filters['user_id'];
}
$sql .= ' ORDER BY created_at DESC LIMIT 300';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$modules = $pdo->query('SELECT DISTINCT module FROM activity_log WHERE module IS NOT NULL ORDER BY module')->fetchAll(PDO::FETCH_COLUMN);

$pendingUsers = $pdo->query(
    'SELECT u.*, r.name AS role_name
     FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE u.is_active = 0 ORDER BY u.created_at DESC'
)->fetchAll();

$pageTitle = 'Site activity';
// "Added student: Arnab" -> the part before ":" or "#" is a fixed text, so it can be translated.
$logText = fn(string $text): string => preg_match('/^([A-Za-z ]+?)(?=: | #|$)/', $text, $m) ? t($m[1]) . substr($text, strlen($m[1])) : $text;
require_once __DIR__ . '/../includes/header.php';
?>
<div class="flex-1 flex bg-emerald-50/40">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <main class="min-w-0 flex-1 p-4 sm:p-6 lg:p-10">
        <div class="max-w-7xl mx-auto space-y-6">
            <section>
    <div>
        <h1 class="text-2xl font-extrabold text-slate-900"><?= t('Site activity') ?></h1>
        <p class="mt-1 max-w-2xl text-sm text-slate-600">
                    <?= t('Every login and every create / update / delete across the system, newest first.') ?>

                </p>
    </div>
</section>

            <?php require_once __DIR__ . '/admin_nav.php'; ?>

            <?php if (!empty($pendingUsers)): ?>
                <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-xl font-semibold text-slate-900"><?= t('Inactive accounts') ?> (<?= count($pendingUsers) ?>)</h2>
                        <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700"><?= t('New self-registrations and disabled accounts — approve to enable sign-in') ?></span>
                    </div>
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="text-xs text-slate-500 border-b border-emerald-100">
                                    <th class="px-3 py-3"><?= t('Name') ?></th>
                                    <th class="px-3 py-3"><?= t('Role') ?></th>
                                    <th class="px-3 py-3"><?= t('Contact') ?></th>
                                    <th class="px-3 py-3"><?= t('Registered') ?></th>
                                    <th class="px-3 py-3 text-right"><?= t('Action') ?></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($pendingUsers as $user): ?>
                                    <tr class="bg-white">
                                        <td class="px-3 py-3">
                                            <p class="font-semibold text-slate-800"><?= htmlspecialchars($user['name']) ?></p>
                                            <p class="text-xs text-slate-500">@<?= htmlspecialchars($user['username'] ?: 'n/a') ?></p>
                                        </td>
                                        <td class="px-3 py-3"><span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700"><?= htmlspecialchars(t($user['role_name'])) ?></span></td>
                                        <td class="px-3 py-3 text-slate-600"><?= htmlspecialchars($user['email'] ?: ($user['phone'] ?: '—')) ?></td>
                                        <td class="px-3 py-3 text-slate-500 text-xs"><?= dateText($user['created_at']) ?></td>
                                        <td class="px-3 py-3 text-right">
                                            <a href="<?= appBaseUrl() ?>/modules/users/index.php?edit=<?= (int) $user['id'] ?>#form" class="rounded-full bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white"><?= t('Open') ?></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>

            <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <h2 class="text-xl font-semibold text-slate-900"><?= t('Activity log') ?> (<?= t('latest %s', num(count($logs))) ?>)</h2>
                    <form class="flex flex-wrap items-center gap-2" method="get" action="<?= appBaseUrl() ?>/admin/activity.php">
                        <select aria-label="<?= t('Module') ?>" name="module" class="rounded-xl border border-emerald-200 px-3 py-2 text-sm">
                            <option value=""><?= t('All modules') ?></option>
                            <?php foreach ($modules as $module): ?>
                                <option value="<?= htmlspecialchars($module) ?>" <?= $filters['module'] === $module ? 'selected' : '' ?>><?= htmlspecialchars(t(ucfirst($module))) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="rounded-full bg-slate-900 px-4 py-2 text-sm font-semibold text-white"><?= t('Filter') ?></button>
                        <?php if ($filters['module'] !== '' || $filters['user_id'] !== ''): ?>
                            <a href="<?= appBaseUrl() ?>/admin/activity.php" class="rounded-full border border-emerald-200 px-4 py-2 text-sm font-semibold text-slate-700"><?= t('Clear') ?></a>
                        <?php endif; ?>
                    </form>
                </div>

                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="text-xs text-slate-500 border-b border-emerald-100">
                                <th class="px-3 py-3"><?= t('When') ?></th>
                                <th class="px-3 py-3"><?= t('User') ?></th>
                                <th class="px-3 py-3"><?= t('Role') ?></th>
                                <th class="px-3 py-3"><?= t('Module') ?></th>
                                <th class="px-3 py-3"><?= t('Activity') ?></th>
                                <th class="px-3 py-3"><?= t('IP') ?></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($logs)): ?>
                                <tr><td colspan="6" class="px-3 py-10 text-center text-slate-500"><?= t('No activity recorded yet.') ?></td></tr>
                            <?php endif; ?>
                            <?php foreach ($logs as $log): ?>
                                <tr class="bg-white">
                                    <td class="px-3 py-3 text-xs text-slate-500 whitespace-nowrap"><?= dateText($log['created_at']) ?></td>
                                    <td class="px-3 py-3">
                                        <a href="?user_id=<?= (int) $log['user_id'] ?>" class="font-semibold text-slate-800 hover:underline"><?= htmlspecialchars($log['user_name'] ?: t('Unknown')) ?></a>
                                    </td>
                                    <td class="px-3 py-3 text-slate-600"><?= htmlspecialchars($log['role_id'] !== null ? t(roleName((int) $log['role_id'])) : '—') ?></td>
                                    <td class="px-3 py-3">
                                        <?php if ($log['module']): ?>
                                            <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700"><?= htmlspecialchars(t(ucfirst(strtok($log['module'], ':')))) ?></span>
                                        <?php else: ?>—<?php endif; ?>
                                    </td>
                                    <td class="px-3 py-3 text-slate-700"><?= htmlspecialchars($logText($log['description'])) ?></td>
                                    <td class="px-3 py-3 text-xs text-slate-500"><?= htmlspecialchars($log['ip_address'] ?: '—') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
